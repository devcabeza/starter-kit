# ADR-0002: Dual `User` Model Separation (Eloquent vs. Domain)

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-09-18
- **Scope:** Domain & Authentication persistence

## Decision

Maintain **two distinct `User` classes** with clear boundaries and never merge or interchange them:

1. `App\Models\User` — the Eloquent `Authenticatable` model configured in `config/auth.php`, carrying Laravel/package traits (`Billable`, `HasApiTokens`, `HasFactory`, `Notifiable`).
2. `App\Domain\User\Models\User` — a `final readonly` immutable domain value/entity object (`declare(strict_types=1)`) free of Eloquent and framework coupling.

`EloquentUserRepository` maps persistence records to and from the domain `User`.

## Context

Under [ADR-0001](0001-hexagonal-architecture-and-layer-boundaries.md), `App\Domain` cannot import `Illuminate\Database\Eloquent\Model`. However, Laravel authentication (`Auth::login`, Sanctum `HasApiTokens`), Polar billing (`Danestves\LaravelPolar\Billable`), and notifications expect an `Authenticatable` Eloquent model at `App\Models\User`.

Collapsing both into one class would either leak Eloquent/Polar/Sanctum into `Domain` and `Application` or fight Laravel's auth and billing conventions.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **Separate `App\Models\User` and `App\Domain\User\Models\User`** | Preserves pure domain layer while keeping native Laravel Auth, Sanctum, and Polar traits | Requires explicit mapping in `EloquentUserRepository`; two classes named `User` can confuse newcomers |
| Use Eloquent `App\Models\User` everywhere | Zero mapping code | Violates `ArchitectureTest.php`; couples `Application` and `Domain` to Eloquent, Polar, and Sanctum |
| Replace Laravel's `Authenticatable` with a custom `UserProvider` backed by domain `User` | Single `User` concept in app code | Breaks seamless compatibility with Sanctum (`HasApiTokens`) and `laravel-polar` (`Billable`) |

## Consequences

- **Positive:** `Application` actions (`UpdateProfileInformationAction`, `DeleteAccountAction`, `VerifyMagicLinkTokenAction`) operate on an immutable `User` with `DateTimeImmutable` timestamps, while framework integrations (`Auth`, Sanctum, Polar) work out of the box.
- **Negative / Trade-offs:** Developers must watch imports carefully when referencing `User` and keep `EloquentUserRepository` mapping in sync with user schema changes.
- **Derived rules:** `App\Models\User` stays strictly in auth/framework boundaries (`config/auth.php`, `Http`, `Infrastructure`); `App\Domain\User\Models\User` is used across `Domain`, `Ports`, and `Application`.

## Evidence in Code

- [`app/Models/User.php`](../../app/Models/User.php) — Eloquent `Authenticatable` using `Billable`, `HasApiTokens`, `HasFactory`, and `Notifiable`.
- [`app/Domain/User/Models/User.php`](../../app/Domain/User/Models/User.php) — `final readonly` domain `User` with `isEmailVerified()`.
- [`app/Infrastructure/Persistence/Eloquent/Repositories/EloquentUserRepository.php`](../../app/Infrastructure/Persistence/Eloquent/Repositories/EloquentUserRepository.php) — maps between `App\Models\User` and `App\Domain\User\Models\User`.
- [`tests/Feature/ArchitectureTest.php`](../../tests/Feature/ArchitectureTest.php) — forbids Eloquent imports inside `App\Domain`.
