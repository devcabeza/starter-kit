# ADR-0006: Polar Billing Integration and Local Offline Entitlements

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-10-06 *(offline entitlements & sync added on 2026-12-01)*
- **Scope:** Billing, subscriptions & offline feature gating

## Decision

Integrate **Polar (`danestves/laravel-polar`)** as the Merchant of Record and synchronize webhook state into a **local `entitlements` table and syncable entity** with an offline fail-open grace window:

1. `App\Models\User` uses Polar's `Billable` trait, `polar/*` is exempted from CSRF verification in `bootstrap/app.php`, and `PolarEventListener` handles `WebhookHandled` events (`order.created`, `subscription.created|updated|active|canceled|revoked`).
2. `SyncEntitlementFromPolarAction` writes an `Entitlement` record (ULID-keyed) and publishes it to `sync_records` under `SyncCategory::Syncable` with `SyncConflictPolicy::ServerWins` (registered in `AppServiceProvider::configureSyncEntities()`).
3. `CheckUserEntitlementAction` evaluates `Entitlement::isActive($isOnline, $now)`: `Revoked`/`Expired` states deny immediately, while an expired `expiresAt` grants an `OFFLINE_GRACE_DAYS` (`3`-day) grace period only when offline.

## Context

Checking billing access directly against Polar's API on every request adds network latency, couples `Application` use cases to vendor SDK schemas, and fails completely when a NativePHP mobile device is offline. Yet clients must still not modify their own entitlements locally (`ServerWins`).

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **Polar webhooks + local `entitlements` (`ServerWins` sync + 3-day offline grace)** | Decouples feature checks from Polar API; works offline on mobile; server remains authoritative | Webhook lag or stale offline state up to 3 days; requires mapping `PolarEventListener` payloads |
| Live Polar API calls per entitlement check | Always up to date with Polar | Breaks offline mobile access and adds latency/failure risk on every guarded action |
| Pure Polar tables (`polar_subscriptions`) without domain `Entitlement` | Fewer tables/classes | Couples `Application` directly to `laravel-polar` Eloquent models and lacks `ServerWins` mobile sync |

## Consequences

- **Positive:** Billing checks stay pure inside `App\Domain\Billing` and `App\Application\Billing`; mobile clients pull authoritative subscription state via `/api/v1/sync/pull` and gracefully survive short offline periods.
- **Negative / Trade-offs:** Paid features remain accessible for up to 3 days offline past `expires_at` unless explicitly `Revoked` or `Expired`; webhook user resolution relies on `customer.external_id`, `metadata.user_id`, or fallback email lookup.
- **Derived rules:** Never query Polar directly inside `Domain` or `Application`; always gate entitlements through `CheckUserEntitlementAction` and preserve `polar/*` CSRF exemption in `bootstrap/app.php`.

## Evidence in Code

- [`config/polar.php`](../../config/polar.php) and [`bootstrap/app.php`](../../bootstrap/app.php) — Polar configuration and `polar/*` CSRF exemption.
- [`app/Listeners/PolarEventListener.php`](../../app/Listeners/PolarEventListener.php) — maps `WebhookHandled` payloads into `SyncPolarEntitlementDTO`.
- [`app/Application/Billing/Actions/SyncEntitlementFromPolarAction.php`](../../app/Application/Billing/Actions/SyncEntitlementFromPolarAction.php) — persists `entitlements` and `sync_records` atomically.
- [`app/Domain/Billing/Models/Entitlement.php`](../../app/Domain/Billing/Models/Entitlement.php) and [`app/Application/Billing/Actions/CheckUserEntitlementAction.php`](../../app/Application/Billing/Actions/CheckUserEntitlementAction.php) — `OFFLINE_GRACE_DAYS = 3` offline access policy.
- [`app/Providers/AppServiceProvider.php`](../../app/Providers/AppServiceProvider.php) — registers `entitlements` with `SyncConflictPolicy::ServerWins`.
