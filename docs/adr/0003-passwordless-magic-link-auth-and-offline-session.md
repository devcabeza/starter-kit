# ADR-0003: Passwordless Magic-Link Auth and Offline Mobile Session

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-09-18 *(mobile delegation & offline session added on 2026-12-01)*
- **Scope:** Authentication & Session lifecycle

## Decision

Use **passwordless authentication** via hashed 6-digit codes and magic links with per-email/IP rate limiting, combined with **server-delegated verification on mobile** and **offline session continuity**:

1. Users authenticate via `/auth` / `/login` (web) or `/api/v1/auth/magic-link` + `/api/v1/auth/verify` (API), returning a Sanctum bearer token on API verification.
2. On NativePHP mobile (`RuntimeEnvironmentInterface`), login/verification delegates to the remote server via `HttpRemoteAuthClient` rather than issuing tokens or sending mail locally, and stores the remote Sanctum token via `RemoteAuthTokenStoreInterface`.
3. `EnsureOfflineSessionValid` + `OfflineAuthSession` evaluate session access against connectivity: expired tokens **never lock out an offline user**; instead, `reauthRequiredWhenOnline` flags re-authentication once connectivity returns.

## Context

Passwordless magic links eliminate password storage, reset flows, and credential-stuffing surface while fitting both web and mobile ergonomics. However, running the same monolith on mobile creates two special constraints:

- An offline device cannot verify a magic link or mint an authoritative server token (`NetworkRequiredForAuthException`).
- If a Sanctum token expires while a field user is offline, immediately logging them out would destroy access to local SQLite data and block pending sync items.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **Passwordless magic link + 6-digit code + fail-open offline session** | No password management; 6-digit code works cleanly on mobile without deep-link fragility; offline users keep local access | Requires working email delivery (`Sendrix`) and online connectivity for initial login/re-auth |
| Traditional email + password | Familiar; no email dependency for every login | Requires password hashing, reset flows, and credential UI; worse mobile UX |
| Strict token expiry even when offline | Tighter theoretical session window | Locks out mobile users with unsynced local work whenever connectivity drops |

## Consequences

- **Positive:** Single authentication UX across web and mobile; hashed tokens (`MagicLinkTokenHasher`) with rate limiting and honeypot bot protection; mobile users keep working offline until network returns.
- **Negative / Trade-offs:** Initial sign-in on mobile strictly requires network access; offline access continues until connectivity is restored and `EnsureOfflineSessionValid` enforces re-authentication.
- **Derived rules:** Mobile builds must never send magic-link emails locally (see [ADR-0007](0007-sendrix-mail-transport-and-mobile-delegation.md)); protected routes apply `EnsureOfflineSessionValid`.

## Evidence in Code

- [`app/Application/Auth/Actions/SendMagicLinkAction.php`](../../app/Application/Auth/Actions/SendMagicLinkAction.php) and [`app/Application/Auth/Actions/VerifyMagicLinkTokenAction.php`](../../app/Application/Auth/Actions/VerifyMagicLinkTokenAction.php) — magic-link issuance and verification.
- [`app/Domain/Auth/Models/OfflineAuthSession.php`](../../app/Domain/Auth/Models/OfflineAuthSession.php) and [`app/Application/Auth/Actions/CheckOfflineSessionAccessAction.php`](../../app/Application/Auth/Actions/CheckOfflineSessionAccessAction.php) — offline fail-open access rule.
- [`app/Http/Middleware/EnsureOfflineSessionValid.php`](../../app/Http/Middleware/EnsureOfflineSessionValid.php) — enforces online re-auth without locking offline sessions.
- [`app/Infrastructure/Auth/HttpRemoteAuthClient.php`](../../app/Infrastructure/Auth/HttpRemoteAuthClient.php) — delegates mobile auth to `/api/v1/auth/magic-link` and `/api/v1/auth/verify`.
- [`app/Livewire/Auth/MagicLogin.php`](../../app/Livewire/Auth/MagicLogin.php) — honeypot and `RateLimiter` protection (`5` attempts/min).
