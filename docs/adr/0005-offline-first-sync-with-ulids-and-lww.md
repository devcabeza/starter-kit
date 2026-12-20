# ADR-0005: Offline-First Sync with ULIDs, LWW, and `SyncCategory`

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-12-01
- **Scope:** Data modeling & mobile/server synchronization

## Decision

Implement bidirectional offline-first synchronization between mobile SQLite and server PostgreSQL with the following invariants:

1. **Explicit sync classification (`SyncCategory`):** Every new module must be explicitly classified as `Syncable` (default for business data), `Local` (device-only), or `OnlineOnly` (network-required).
2. **Distributed identity & versioning:** `Syncable` models extend `SyncableModel` (`HasUlids` + `Syncable`), using ULID primary keys, monotonic server-assigned `sync_version`, and soft-delete tombstones (`deleted_at`).
3. **Outbox & loop prevention:** Local mobile writes record entries in `sync_outbox`; `pull` hydration wraps writes in `Syncable::withoutSyncing(...)` to prevent echo loops back into the outbox.
4. **Conflict resolution:** Use **Last-Write-Wins (LWW)** per record (`SyncConflictPolicy::Lww`) as the default policy (with `ServerWins` for server-authoritative entities like `entitlements`), logging overwrites to an immutable `sync_conflict_logs` table.
5. **Headless auto-sync:** Sync runs via `/api/v1/sync/{push,pull,conflicts}` (`auth:sanctum`) and `RunDeviceSyncAction`, triggered by `AutoSyncController` without requiring UI intervention.

## Context

Auto-incrementing integer IDs collide across offline devices, and hard deletes cannot propagate to disconnected clients. Similarly, syncing every table blindly wastes bandwidth on device-local state or breaks invariants on operations that require live server authority (e.g., billing webhooks, auth, outbound mail).

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **ULIDs + Outbox + LWW (`ServerWins` option) + `sync_conflict_logs`** | Simple, deterministic convergence across SQLite and Postgres; auditable conflicts; supports per-entity policy | Concurrent offline edits on the same record overwrite older values (no field-level auto-merge) |
| CRDTs / Operational Transformation | Automatic fine-grained conflict-free merges | High implementation and storage complexity for relational Eloquent/SQLite/Postgres schemas |
| Online-only API calls from mobile | Zero sync state | App becomes unusable offline, defeating NativePHP's primary advantage |

## Consequences

- **Positive:** Modules generated with `php artisan make:module` are mobile-ready from day one; conflicts are visible and auditable via `/api/v1/sync/conflicts` rather than silently disappearing.
- **Negative / Trade-offs:** Migrations for syncable entities must stay compatible with both SQLite and PostgreSQL (`ulid('id')->primary()`, `sync_version`, `deleted_at`) and entities must be registered in `AppServiceProvider::configureSyncEntities()`.
- **Derived rules:** Follow the mandatory offline/sync check in [`AGENTS.md`](../../AGENTS.md) and the implementation checklist in [`docs/OFFLINE_SYNC.md`](../OFFLINE_SYNC.md).

## Evidence in Code

- [`app/Domain/Sync/Enums/SyncCategory.php`](../../app/Domain/Sync/Enums/SyncCategory.php) and [`app/Domain/Sync/Enums/SyncConflictPolicy.php`](../../app/Domain/Sync/Enums/SyncConflictPolicy.php) — `Local`/`Syncable`/`OnlineOnly` and `Lww`/`ServerWins`.
- [`app/Infrastructure/Persistence/Eloquent/Models/SyncableModel.php`](../../app/Infrastructure/Persistence/Eloquent/Models/SyncableModel.php) and [`app/Infrastructure/Persistence/Eloquent/Concerns/Syncable.php`](../../app/Infrastructure/Persistence/Eloquent/Concerns/Syncable.php) — ULIDs, outbox hooks, and `withoutSyncing(...)`.
- [`app/Application/Sync/Actions/PushSyncChangesAction.php`](../../app/Application/Sync/Actions/PushSyncChangesAction.php), [`PullSyncChangesAction.php`](../../app/Application/Sync/Actions/PullSyncChangesAction.php), [`RunDeviceSyncAction.php`](../../app/Application/Sync/Actions/RunDeviceSyncAction.php) — push/pull/device sync use cases.
- [`routes/api/v1/index.php`](../../routes/api/v1/index.php) and [`app/Http/Controllers/Sync/AutoSyncController.php`](../../app/Http/Controllers/Sync/AutoSyncController.php) — sync endpoints and headless trigger.
- [`docs/OFFLINE_SYNC.md`](../OFFLINE_SYNC.md) — step-by-step developer guide.
