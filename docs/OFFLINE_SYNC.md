# Guía de Sincronización Offline-First (NativePHP + SQLite)

Este starter kit ejecuta el mismo monolito Laravel en **web (PostgreSQL)** y **móvil (NativePHP con PHP embebido + SQLite)**. La sincronización usa **Last-Write-Wins (LWW) por registro** con `version` incremental monotónica asignada por el servidor y una tabla `sync_conflict_logs` inmutable para auditar sobrescrituras.

---

## Ruta rápida: cómo hacer sincronizable un módulo nuevo

1. **Crea la migración** usando `ulid('id')->primary()`, `user_id`, `sync_version` (entero, default `0`) y `deleted_at` (*tombstone*):

```php
Schema::create('notes', function (Blueprint $table): void {
    $table->ulid('id')->primary();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('title');
    $table->unsignedBigInteger('sync_version')->default(0);
    $table->timestamp('deleted_at')->nullable();
    $table->timestamps();
});
```

2. **Extiende `SyncableModel`** (o usa el *trait* `Syncable` + `HasUlids`) en tu modelo Eloquent:

```php
<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

final class EloquentNote extends SyncableModel
{
    protected $table = 'notes';

    protected $fillable = [
        'user_id',
        'title',
        'sync_version',
    ];
}
```

3. **Registra la entidad** en `App\Providers\AppServiceProvider::configureSyncEntities()`:

```php
$registry->register(new SyncEntityDefinition(
    entityType: 'notes',
    category: SyncCategory::Syncable,
    conflictPolicy: SyncConflictPolicy::Lww,
));
```

4. **Ejecuta la sincronización** desde un botón, evento de red o *job* en el dispositivo usando `RunDeviceSyncAction`:

```php
$result = app(RunDeviceSyncAction::class)->execute(new DeviceSyncRequestDTO(
    userId: $userId,
    deviceId: $deviceId,
    bearerToken: $sanctumToken,
));
```

---

## Arquitectura y políticas

| Componente | Responsabilidad | Detalle clave |
|---|---|---|
| `SyncCategory` | Clasificar el módulo | `syncable` (por defecto), `local` (solo dispositivo), `online_only` (requiere red) |
| `SyncConflictPolicy` | Resolver colisiones | `lww` (cliente gana por orden de llegada y guarda historial) o `server_wins` (solo lectura en móvil) |
| `sync_records` | Estado canónico por usuario y entidad | `version` monotónica por `(user_id, entity_type)` para cursor delta seguro |
| `sync_conflict_logs` | Auditoría de conflictos | Guarda `winning_payload`, `losing_payload`, `base_version`, `server_version` y `device_id` |
| `sync_outbox` | Cola local de mutaciones offline | El *trait* `Syncable` encola `upsert`/`delete` cuando `NATIVEPHP_RUNNING=true` |
| `sync_cursors` | Última `version` descargada | Avanza tras cada `pull` exitoso por `(user_id, entity_type)` |

### Aplicación de cambios entrantes sin bucles

Cuando apliques registros descargados desde el servidor a tus modelos locales, envuelve la escritura en `Syncable::withoutSyncing(...)` para no volver a encolarlos en `sync_outbox`:

```php
EloquentNote::withoutSyncing(function () use ($record): void {
    EloquentNote::query()->updateOrCreate(
        ['id' => $record->entityId],
        [
            ...$record->payload,
            'sync_version' => $record->version,
        ],
    );
});
```

---

## Endpoints API v1 (Sanctum)

Todos requieren `auth:sanctum` (`Authorization: Bearer <token>`):

| Método y ruta | Uso | Parámetros principales |
|---|---|---|
| `POST /api/v1/sync/push` | Enviar cambios desde `sync_outbox` | `device_id`, `changes[]` (`entity_type`, `entity_id`, `operation`, `base_version`, `payload`) |
| `GET /api/v1/sync/pull` | Descargar cambios incrementales | `entity_type`, `since_version` (default `0`), `limit` (1–500) |
| `GET /api/v1/sync/conflicts` | Consultar historial de conflictos del usuario | `limit` (1–200) |

Configura la URL del servidor remoto en el dispositivo mediante `services.sync.base_url` (por defecto usa `APP_URL`).

---

## Auth offline y Entitlements (Polar)

- **Auth (`online_only`):** `SendMagicLinkAction` verifica `ConnectivityCheckerInterface::isOnline()` antes de crear usuarios o encolar correos SMTP; si no hay red, lanza `NetworkRequiredForAuthException` y Livewire muestra el aviso al usuario.
- **Sesión offline:** `EnsureOfflineSessionValid` permite el acceso local si el token expiró mientras el dispositivo está sin red (`offline_mode`), y exige reautenticación en cuanto vuelve la conectividad.
- **Entitlements (`server_wins`):** Las suscripciones se gestionan exclusivamente en web vía Polar (`PolarEventListener` → `SyncEntitlementFromPolarAction` → tabla `entitlements` + `sync_records`). Cualquier `push` del dispositivo sobre `entitlements` se rechaza con `rejected_server_wins`.
- **Gracia offline de 3 días:** `CheckUserEntitlementAction` y `Entitlement::isActive()` aplican *fail-open* durante **3 días** (`Entitlement::OFFLINE_GRACE_DAYS`) si `expires_at` venció estando offline; una revocación (`revoked`) bloquea de inmediato.

---

## Checklist de verificación

- [ ] Tu modelo usa `ULID` como clave primaria y declara `sync_version` + `deleted_at`.
- [ ] La entidad está registrada en `AppServiceProvider::configureSyncEntities()`.
- [ ] Las escrituras originadas por `pull` usan `Syncable::withoutSyncing(...)`.
- [ ] Ejecutaste `composer test` (Pint, PHPStan nivel 7 y Pest) antes de hacer commit.
