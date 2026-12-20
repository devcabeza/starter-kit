# ADR-0009: Automated Quality Gate and Testing Pyramid

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-09-18 *(Pest browser tests added on 2026-12-08)*
- **Scope:** Testing, static analysis & CI quality gate

## Decision

Enforce a single unified CI gate (`composer test` / `composer ci:check`) and a multi-layer testing pyramid:

1. **Gate sequence:** `php artisan config:clear` -> Laravel Pint (`pint --parallel --test`) -> PHPStan level 7 via Larastan (`phpstan analyse`) -> full Pest 5 suite (`Unit`, `Feature`, `Browser`), supplemented in CI by `composer audit` and `npm audit --audit-level=high`.
2. **Test database strategy:** Local/fast runs use SQLite `:memory:` (`phpunit.xml`), while `.github/workflows/tests.yml` runs against **PostgreSQL 17** on PHP 8.4; `tests/Pest.php` applies `RefreshDatabase` automatically to `Feature` and `Browser` suites.
3. **Browser coverage rule:** Every new page or routable Livewire view requires a Playwright-backed Pest browser test in `tests/Browser/` verifying rendering, key interactions, and `assertNoJavascriptErrors()`.
4. **Local pre-commit hook:** `.githooks/pre-commit` (activated by `composer setup`) runs `pint --test --dirty` and `phpstan analyse` before commits.

## Context

Because the app targets **both SQLite (mobile/local tests) and PostgreSQL 17 (production)** and relies heavily on Livewire/Alpine DOM interactions, unit tests alone miss SQL dialect incompatibilities, broken Livewire bindings, JavaScript console errors, and architectural boundary drift.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **SQLite local + Postgres 17 CI + Pest Browser (Playwright) + Pint + PHPStan L7** | Fast local iteration without Docker Postgres; catches Postgres SQL issues and real JS/Livewire errors in CI | Requires Playwright Chromium installation for browser tests |
| PHPUnit / Feature tests only (no browser tests) | Faster CI without headless browser | Misses JS runtime errors, Alpine/Livewire wiring bugs, and built-asset issues |
| Requiring local Postgres for every test run | Exact DB parity locally | Adds setup friction for contributors and mobile-first workflows |

## Consequences

- **Positive:** Regressions in code style, static types, hexagonal boundaries (`ArchitectureTest`), UI wrappers (`DaisyUiWrappersTest`), and rendered JS behavior are all blocked by one command (`composer test`).
- **Negative / Trade-offs:** Browser tests require `npm run build` after CSS/JS changes and Playwright Chromium (`npx playwright install chromium`); SQLite vs. Postgres differences must be kept compatible in migrations.
- **Derived rules:** Feature tests go first for request-reachable behavior, Browser tests are mandatory for new routable views (`tests/Browser/`), and Telescope is preferred for local debugging (`php artisan telescope:list`).

## Evidence in Code

- [`composer.json`](../../composer.json) — defines `setup`, `lint:check`, `types:check`, `test`, and `ci:check` scripts.
- [`phpunit.xml`](../../phpunit.xml) and [`tests/Pest.php`](../../tests/Pest.php) — `Unit`/`Feature`/`Browser` suites, SQLite `:memory:` config, and `RefreshDatabase` binding.
- [`.github/workflows/tests.yml`](../../.github/workflows/tests.yml) — Postgres 17 service, Playwright Chromium setup, `composer ci:check`, and security audits.
- [`.githooks/pre-commit`](../../.githooks/pre-commit) — dirty Pint check and PHPStan gate.
- [`tests/Browser/AuthBrowserTest.php`](../../tests/Browser/AuthBrowserTest.php), [`DashboardBrowserTest.php`](../../tests/Browser/DashboardBrowserTest.php), [`ProfileBrowserTest.php`](../../tests/Browser/ProfileBrowserTest.php), [`SettingsBrowserTest.php`](../../tests/Browser/SettingsBrowserTest.php), [`WelcomeTest.php`](../../tests/Browser/WelcomeTest.php) — Playwright browser suite.
