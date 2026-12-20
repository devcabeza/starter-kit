# Architecture Decision Records (ADRs)

This directory captures the architectural decisions behind **Laravertex (`starter-kit`)** — focusing on **why** key structural choices were made, which alternatives were rejected, and what trade-offs were accepted.

> **Role separation:** ADRs document *decisions and trade-offs*. Operational how-to guides stay in [`docs/OFFLINE_SYNC.md`](../OFFLINE_SYNC.md) and [`docs/MOBILE_BUILD_SETUP.md`](../MOBILE_BUILD_SETUP.md), while day-to-day coding rules live in [`AGENTS.md`](../../AGENTS.md).

## Catalog

| ADR | Title | Status | Decision Date | Scope |
| :--- | :--- | :--- | :--- | :--- |
| [0001](0001-hexagonal-architecture-and-layer-boundaries.md) | Hexagonal Architecture and Enforced Layer Boundaries | Accepted | 2026-09-18 | Core architecture |
| [0002](0002-dual-user-model-separation.md) | Dual `User` Model Separation (Eloquent vs. Domain) | Accepted | 2026-09-18 | Domain & Auth |
| [0003](0003-passwordless-magic-link-auth-and-offline-session.md) | Passwordless Magic-Link Auth and Offline Mobile Session | Accepted | 2026-09-18 | Authentication |
| [0004](0004-nativephp-mobile-shell-and-r2-distribution.md) | NativePHP Mobile Shell and Cloudflare R2 Distribution | Accepted | 2026-12-01 | Mobile runtime & CI |
| [0005](0005-offline-first-sync-with-ulids-and-lww.md) | Offline-First Sync with ULIDs, LWW, and `SyncCategory` | Accepted | 2026-12-01 | Data & Sync |
| [0006](0006-polar-billing-and-local-entitlements.md) | Polar Billing Integration and Local Offline Entitlements | Accepted | 2026-10-06 | Billing |
| [0007](0007-sendrix-mail-transport-and-mobile-delegation.md) | Custom Sendrix Mail Transport and Mobile Server Delegation | Accepted | 2026-09-16 | Messaging |
| [0008](0008-livewire-class-based-tailwind-v4-and-daisyui-wrappers.md) | Class-Based Livewire 4, Tailwind v4 CSS-First, and daisyUI Wrappers | Accepted | 2026-09-18 | Frontend UI |
| [0009](0009-quality-gate-and-testing-pyramid.md) | Automated Quality Gate and Testing Pyramid | Accepted | 2026-09-18 | Testing & QA |
| [0010](0010-single-container-supervisord-and-coolify-deployment.md) | Single-Container `supervisord` Packaging and Coolify Deployment | Accepted | 2026-12-08 | Infrastructure & CD |

*Note: ADRs `0001`–`0010` were retroactively documented on `2026-12-20` using git history and implemented code as the baseline.*

## Governance: Creating or Updating an ADR

1. **When to write a new ADR:** Open an ADR whenever a change introduces or alters a cross-cutting boundary, storage/sync invariant, authentication/security model, external vendor integration, UI system rule, or deployment topology. Skip ADRs for routine CRUD endpoints, copy edits, or isolated bug fixes.
2. **Numbering and naming:** Copy [`0000-template.md`](0000-template.md) to `NNNN-short-kebab-title.md` using the next four-digit sequential number, and add a row to the catalog table above.
3. **Immutability and superseding:** Never rewrite an `Accepted` ADR to erase past decisions. When a decision changes, create a new ADR, set the new ADR's status to `Accepted`, and update the old ADR's status to ``Superseded by [ADR-NNNN](NNNN-slug.md)``.
4. **Language and structure:** Write ADRs in technical English following the compact MADR format (`Decision` first, `Context`, `Alternatives Considered`, `Consequences`, `Evidence in Code`), linking to exact files and tests instead of copying operational instructions.
