# ADR-0004: NativePHP Mobile Shell and Cloudflare R2 Distribution

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-12-01 *(R2 distribution adopted on 2026-11-25)*
- **Scope:** Mobile runtime & binary distribution

## Decision

1. Package the mobile client with **NativePHP (`nativephp/mobile`, `nativephp/mobile-ui`)** running embedded PHP 8.4 + SQLite inside the mobile app, replacing the earlier Capacitor setup.
2. Explicitly allowlist compiled native plugins inside `NativeServiceProvider::plugins()`.
3. Publish Android binaries (`.apk`, `.aab`) from `.github/workflows/build-mobile.yml` to **Cloudflare R2** (via S3-compatible path-style upload) instead of GitHub Releases, separating `staging` (`com.laravertex.app.canary`) from `production` (`com.laravertex.app`) and skipping builds when `STAGING_URL`/`PRODUCTION_URL` is unset.

## Context

The initial mobile setup (`2026-09-17`) used **Capacitor** as a thin WebView wrapper and published APKs to **GitHub Releases** (`2026-09-18`). That model required maintaining a separate JS/TS bridge for native device state and made true offline Laravel/SQLite execution impossible without duplicating business logic on the client. Furthermore, hosting APKs on GitHub Releases ties binary availability to repository visibility on private repos.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **NativePHP Mobile + Cloudflare R2** | Runs the same Laravel/Livewire/SQLite monolith offline on device; public R2 download URLs even for private repos | Larger binary footprint (embedded PHP); requires `npm run build` before `native:run`/`native:package` |
| Capacitor WebView shell *(previous)* | Lighter binary; standard web tooling | Cannot run Laravel/Livewire offline; forces duplicating domain/sync logic in TypeScript |
| GitHub Releases for APKs *(previous)* | Zero extra storage service | Private repositories hide release assets from unauthenticated users |

## Consequences

- **Positive:** One PHP/Laravel/Livewire codebase powers web and mobile; `NativeServiceProvider::plugins()` acts as an explicit security allowlist against transitive native plugins; canary (`staging`) builds never accidentally target production URLs.
- **Negative / Trade-offs:** `nativephp/` is generated and gitignored, requiring `npm run build` before local `native:run` / `native:package`; iOS IPA builds require `macos-latest` runners on `v*.*.*` tags and are uploaded as workflow artifacts.
- **Derived rules:** Never reintroduce Capacitor assets; follow [`docs/MOBILE_BUILD_SETUP.md`](../MOBILE_BUILD_SETUP.md) for CI secrets (`STAGING_URL`, `PRODUCTION_URL`, R2 credentials) and keystore handling.

## Evidence in Code

- [`composer.json`](../../composer.json) — requires `nativephp/mobile` and `nativephp/mobile-ui`.
- [`app/Providers/NativeServiceProvider.php`](../../app/Providers/NativeServiceProvider.php) — explicit `plugins()` allowlist (`NativeUIServiceProvider`).
- [`app/Infrastructure/Runtime/NativeRuntimeEnvironment.php`](../../app/Infrastructure/Runtime/NativeRuntimeEnvironment.php), [`NativeConnectivityChecker.php`](../../app/Infrastructure/Runtime/NativeConnectivityChecker.php), [`NativeDeviceIdentity.php`](../../app/Infrastructure/Runtime/NativeDeviceIdentity.php) — runtime adapters behind `App\Ports\Out\Runtime\*`.
- [`.github/workflows/build-mobile.yml`](../../.github/workflows/build-mobile.yml) — staging/production separation, `npm run build` pre-step, Cloudflare R2 upload, and `v*.*.*` iOS build.
- [`docs/MOBILE_BUILD_SETUP.md`](../MOBILE_BUILD_SETUP.md) — operational setup guide.
