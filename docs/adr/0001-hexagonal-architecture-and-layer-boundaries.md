# ADR-0001: Hexagonal Architecture and Enforced Layer Boundaries

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-09-18 *(extended with `make:module` on 2026-12-01)*
- **Scope:** Core application structure

## Decision

Organize business logic using a **Hexagonal (Ports & Adapters) architecture** with strict inward dependency rules enforced automatically by Pest architecture tests (`ArchitectureTest.php`) and scaffolded by `php artisan make:module`:

- `App\Domain` — pure PHP models, enums, and domain exceptions (`declare(strict_types=1)` required; no Eloquent, `Infrastructure`, `Http`, or `Livewire`).
- `App\Application` — use-case actions exposing `execute(...)` and `final readonly` DTOs (`declare(strict_types=1)` required; no `Infrastructure`, `Http`, or `Livewire`).
- `App\Ports` — `In` and `Out` contracts (`declare(strict_types=1)` required).
- `App\Infrastructure` — Eloquent repositories, HTTP clients, mailers, and runtime adapters bound to ports in `AppServiceProvider`.
- `App\Livewire` and `App\Http` — thin presentation and transport layers.

## Context

This starter kit runs the **same Laravel codebase across two radically different runtimes**: a web server (PostgreSQL + Redis + HTTP) and a NativePHP mobile app (embedded PHP + SQLite + intermittent connectivity). Coupling use cases directly to Eloquent, Laravel sessions, or HTTP clients would make offline-first behavior, mobile delegation, and fast unit testing brittle.

At the same time, clean-architecture conventions decay quickly without automated guardrails and low-friction scaffolding for new modules.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **Hexagonal layers + `ArchitectureTest` + `make:module`** | Keeps domain/use cases runtime-agnostic; CI fails on boundary violations; repeatable module creation | More files per feature; requires explicit port bindings in `AppServiceProvider` |
| Standard Laravel MVC / Fat Models | Minimal boilerplate; familiar to any Laravel developer | Ties business logic to Eloquent and server assumptions, breaking clean swaps for mobile/offline adapters |
| Modular Monolith without strict layer tests | Domain grouping without strict `Ports`/`Domain` split | Boundary erosion over time; no automated enforcement in CI |

## Consequences

- **Positive:** Domain logic and application actions can execute identically in web, CLI, API, and mobile runtimes; boundary violations and debug leftovers (`dd`, `dump`, `ray`, `var_dump`) fail `composer test` automatically.
- **Negative / Trade-offs:** Simple CRUD features require touching more files (`Domain`, `Application`, `Ports`, `Infrastructure`, `AppServiceProvider`). Mitigated via `php artisan make:module`.
- **Derived rules:** New features follow the layer order documented in [`AGENTS.md`](../../AGENTS.md) and must pass `tests/Feature/ArchitectureTest.php` and PHPStan level 7 (`phpstan.neon`).

## Evidence in Code

- [`tests/Feature/ArchitectureTest.php`](../../tests/Feature/ArchitectureTest.php) — enforces inward dependency rules, `declare(strict_types=1)`, and banned debug helpers.
- [`app/Providers/AppServiceProvider.php`](../../app/Providers/AppServiceProvider.php) — binds `App\Ports\Out\*` interfaces to `App\Infrastructure\*` implementations.
- [`app/Console/Commands/MakeModuleCommand.php`](../../app/Console/Commands/MakeModuleCommand.php) — scaffolds all hexagonal layers (`--syncable`, `--local`, `--online-only`) for new modules.
- [`phpstan.neon`](../../phpstan.neon) — enforces static analysis level 7 across `app/`, `bootstrap/app.php`, `config/`, `database/`, and `routes/`.
