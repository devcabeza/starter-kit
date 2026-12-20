# ADR-0007: Custom Sendrix Mail Transport and Mobile Server Delegation

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-09-16 *(mobile server-delegation rule formalized on 2026-10-04 and 2026-12-01)*
- **Scope:** Transactional email & mobile security boundary

## Decision

1. Route transactional emails through a custom Symfony/Laravel mail transport (`App\Mail\SendrixTransport`, registered as `sendrix` in `AppServiceProvider::configureMailTransport()`), with `Mailables` implementing `ShouldQueue` (`MagicLinkMail` dispatched to the `emails` queue processed by Horizon).
2. **Enforce mobile server delegation:** Mobile devices (`NATIVEPHP_RUNNING=true`) must never ship mail API keys or send emails directly via SMTP/Sendrix; any feature that sends email must expose a REST endpoint under `routes/api/v1/` (or trigger `Mailable` server-side during `/api/v1/sync/push`) and delegate from mobile via an HTTP client port.

## Context

Shipping `SENDRIX_KEY` or SMTP credentials inside an Android/iOS NativePHP bundle exposes secrets via reverse engineering and fails whenever mobile networks block outbound SMTP ports. At the same time, web and API backends benefit from a lightweight HTTP transactional gateway (`Sendrix`) with a clean Laravel `Mail` abstraction and Redis/Horizon queuing.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **Custom `SendrixTransport` (server-side, queued) + REST delegation from mobile** | Keeps `SENDRIX_KEY` strictly on server; standard Laravel `Mail` / `ShouldQueue` ergonomics; mobile uses `/api/v1/*` | Requires server connectivity for email-triggering flows on mobile; custom transport class to maintain |
| Direct SMTP/Sendrix calls from NativePHP mobile runtime | Fewer API endpoints | Leaks mail credentials inside mobile APK/IPA and bypasses server rate limiting and Horizon queues |
| Hardcoding Sendrix HTTP calls inside use cases (bypassing Laravel `Mail`) | One fewer transport adapter | Loses Laravel `Mailable`, `Mail::fake()` in Pest tests, and standard `ShouldQueue` retry semantics |

## Consequences

- **Positive:** Pest tests use standard `Mail::fake()`, `SENDRIX_KEY` stays server-only, and email delivery retries run asynchronously in Horizon without blocking HTTP responses.
- **Negative / Trade-offs:** Mobile features that trigger email cannot complete offline and must delegate to a v1 API endpoint (e.g., `/api/v1/auth/magic-link`).
- **Derived rules:** Keep `Mailables` queued (`ShouldQueue`), preserve the mobile email rule in [`AGENTS.md`](../../AGENTS.md), and run Horizon in production ([ADR-0010](0010-single-container-supervisord-and-coolify-deployment.md)).

## Evidence in Code

- [`app/Mail/SendrixTransport.php`](../../app/Mail/SendrixTransport.php) — HTTP transport posting JSON payloads to `/api/v1/send` with bearer token auth.
- [`app/Providers/AppServiceProvider.php`](../../app/Providers/AppServiceProvider.php) — registers the `sendrix` mail driver (`configureMailTransport()`).
- [`app/Infrastructure/Mail/MagicLinkMail.php`](../../app/Infrastructure/Mail/MagicLinkMail.php) and [`app/Infrastructure/Messaging/MagicLinkNotifier.php`](../../app/Infrastructure/Messaging/MagicLinkNotifier.php) — queued `Mailable` on the `emails` queue.
- [`app/Infrastructure/Auth/HttpRemoteAuthClient.php`](../../app/Infrastructure/Auth/HttpRemoteAuthClient.php) and [`routes/api/v1/index.php`](../../routes/api/v1/index.php) — mobile delegation pattern over `/api/v1/auth/magic-link`.
