# Laravertex (`starter-kit`)

Starter kit **Laravel 13 + Livewire 4** con arquitectura limpia/hexagonal, autenticación *passwordless* por magic link, pagos con **Polar**, correo transaccional vía **Sendrix**, shell móvil con **NativePHP** (offline-first sobre SQLite) y despliegue automatizado hacia **Coolify** mediante imágenes Docker publicadas en **GitHub Container Registry (GHCR)**.

---

## Stack principal

| Capa | Tecnología |
| :--- | :--- |
| Backend | PHP 8.4, Laravel 13, Livewire 4 (componentes basados en clase), Sanctum |
| Frontend | Tailwind CSS v4 (CSS-first), daisyUI 5 (wrappers en `resources/views/components/`), Vite (`vite-plus`) |
| Datos y colas | PostgreSQL 17 (producción/CI), SQLite (tests / app móvil), Redis (`phpredis`), Laravel Horizon |
| Pagos y correo | `danestves/laravel-polar`, transporte personalizado `sendrix` (`MAIL_MAILER=sendrix`) |
| Móvil | NativePHP (`nativephp/mobile`) con sincronización offline-first |
| Calidad | Pest 5 + Playwright (browser tests), Laravel Pint, PHPStan (nivel 7), Telescope (dev) |

---

## Arranque rápido (local)

### Opción A: Con Docker Compose (recomendado)

```bash
# 1. Copiar variables de entorno
cp .env.example .env

# 2. Levantar app, worker (Horizon), scheduler, PostgreSQL, Redis y Mailpit
make up
```

Servicios locales expuestos por [`docker-compose.yml`](docker-compose.yml):

| Servicio | Puerto local |
| :--- | :--- |
| Aplicación web (Laravel + Vite HMR) | `http://localhost:8000` (Vite `:5173`) |
| PostgreSQL 17 | `localhost:5433` |
| Redis | `localhost:6380` |
| Mailpit UI | `http://localhost:8026` |

### Opción B: Sin Docker (PHP 8.4 + Node 22 + PostgreSQL/Redis accesibles)

```bash
composer setup
composer dev
```

`composer setup` instala dependencias PHP y Node, genera `.env` y `APP_KEY`, ejecuta migraciones, compila assets (`npm run build`) y configura los hooks de Git en `.githooks/`.

---

## Arquitectura del proyecto

Las dependencias entre capas están verificadas automáticamente por [`tests/Feature/ArchitectureTest.php`](tests/Feature/ArchitectureTest.php) (`declare(strict_types=1)` obligatorio en `Domain`, `Application` y `Ports`):

| Directorio | Responsabilidad | Restricciones |
| :--- | :--- | :--- |
| `app/Domain/` | Modelos de dominio puros, enums y excepciones | Sin Eloquent, `Infrastructure`, `Http` ni `Livewire` |
| `app/Application/` | Casos de uso (`execute(...)`) y DTOs `final readonly` | Sin `Infrastructure`, `Http` ni `Livewire` |
| `app/Ports/` | Interfaces `In/` y `Out/` | Contratos desacoplados |
| `app/Infrastructure/` | Adaptadores Eloquent, Auth remoto, Mail, Runtime y Sync | Implementaciones enlazadas en `AppServiceProvider` |
| `app/Livewire/` y `resources/views/livewire/` | Presentación web y móvil | Componentes class-based con validación inline (`#[Validate]`) |
| `app/Http/` | Controladores HTTP/API, middleware y respuestas | Entrada REST y webhooks |

> **Nota sobre usuarios:** `App\Models\User` es el modelo Eloquent de autenticación y `App\Domain\User\Models\User` es el objeto inmutable de dominio; no deben intercambiarse ni fusionarse.

---

## Módulos y funcionalidades incluidas

- **Autenticación passwordless (`Auth`):** login por enlace mágico y código de 6 dígitos con *rate limiting* (`/auth`, `/login`, `/auth/verify` en web; `/api/v1/auth/magic-link` y `/api/v1/auth/verify` en API).
- **Dashboard, perfil y ajustes:** rutas protegidas con `auth` y `EnsureOfflineSessionValid` (`/dashboard`, `/profile`, `/settings`).
- **Pagos con Polar (`Billing`):** integración mediante `danestves/laravel-polar`, webhooks exentos de CSRF (`polar/*` en `bootstrap/app.php`) y listener `app/Listeners/PolarEventListener.php`.
- **Sincronización offline-first (`Sync`):** mismo monolito en web (PostgreSQL) y móvil (SQLite vía NativePHP) con política Last-Write-Wins (LWW), `sync_version`, *tombstones* (`deleted_at`), bitácora `sync_conflict_logs` y endpoints `/api/v1/sync/{push,pull,conflicts}`. Ver [docs/OFFLINE_SYNC.md](docs/OFFLINE_SYNC.md).
- **Healthcheck profundo (`Health`):** `/health` (web) y `/api/v1/health` (API v1) validan PostgreSQL/BD, Redis y escritura en `storage/framework/cache`.
- **Componentes UI reutilizables:** wrappers sobre daisyUI 5 en `resources/views/components/` (`<x-button>`, `<x-input>`, `<x-card>`, `<x-modal>`, etc.) con área táctil mínima de 44px validada por `DaisyUiWrappersTest`.

---

## Rutas principales

- **Web:** [`routes/web/index.php`](routes/web/index.php) agrupa [`auth.php`](routes/web/auth.php), [`dashboard.php`](routes/web/dashboard.php), [`settings.php`](routes/web/settings.php) y [`sync.php`](routes/web/sync.php).
- **API v1:** [`routes/api/v1/index.php`](routes/api/v1/index.php) expone los endpoints bajo el prefijo `/api/v1` con `throttle:api` y `auth:sanctum`.
- **Scheduler:** [`routes/console.php`](routes/console.php) programa `horizon:snapshot` cada 5 minutos y `telescope:prune` diario (cuando Telescope está instalado).

---

## Comandos frecuentes y calidad

```bash
# Gate completo de CI (config:clear -> Pint -> PHPStan nivel 7 -> Pest)
composer test

# Formateo y análisis estático por separado
composer lint           # Aplica formato con Pint
composer lint:check     # Verifica formato sin modificar
composer types:check    # PHPStan nivel 7

# Ejecutar un test específico
php artisan test --filter="nombre del test"

# Compilar assets frontend (genera dist/ y sincroniza public/build/)
npm run build
```

Consulta `make help` para ver todos los atajos de Docker, migraciones, Horizon, scheduler y Telescope.

---

## Despliegue en Coolify (GHCR + `supervisord`)

El workflow [`.github/workflows/docker-publish.yml`](.github/workflows/docker-publish.yml) construye la imagen Docker en GitHub Actions y la publica en `ghcr.io/devcabeza/starter-kit`, de modo que Coolify solo descarga e inicia el contenedor sin compilar en el VPS.

Cada imagen ejecuta un **contenedor único** gestionado por [`docker/supervisor/supervisord.conf`](docker/supervisor/supervisord.conf) con 4 procesos:

1. `php-fpm`
2. `nginx` (puerto `8000`)
3. `php artisan horizon` (worker de colas)
4. `php artisan schedule:work` (scheduler)

| Rama | Entorno | Dockerfile | Tags en GHCR | Secret opcional de webhook |
| :--- | :--- | :--- | :--- | :--- |
| `main` | Producción | [`docker/prod/Dockerfile.prod`](docker/prod/Dockerfile.prod) | `:latest`, `:production`, `:prod-<sha>` | `COOLIFY_WEBHOOK_PRODUCTION` |
| `staging` | Pruebas | [`docker/staging/Dockerfile.staging`](docker/staging/Dockerfile.staging) | `:staging`, `:staging-<sha>` | `COOLIFY_WEBHOOK_STAGING` |

> Si usas los webhooks de despliegue de Coolify en GitHub Secrets, añade también `COOLIFY_API_TOKEN` cuando tu instancia requiera autenticación Bearer en `/api/v1/deploy`.

---

## Documentación adicional

- [Registros de Decisiones de Arquitectura (ADRs)](docs/adr/README.md)
- [Guía de sincronización Offline-First](docs/OFFLINE_SYNC.md)
- [Guía de build móvil con GitHub Actions](docs/MOBILE_BUILD_SETUP.md)
- [Variables de entorno de producción](.env.example.prod)
