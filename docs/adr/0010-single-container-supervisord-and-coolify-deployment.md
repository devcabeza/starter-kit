# ADR-0010: Single-Container `supervisord` Packaging and Coolify Deployment

- **Status:** Accepted *(retroactively documented on 2026-12-20)*
- **Date:** 2026-12-08 *(supersedes the `CONTAINER_ROLE` multi-container approach from 2026-09-18)*
- **Scope:** Production packaging, background workers & CD

## Decision

Build environment-specific multi-stage Docker images in GitHub Actions (`.github/workflows/docker-publish.yml`), publish them to **GitHub Container Registry (`ghcr.io`)**, and run **all server processes inside a single container** managed by `supervisord` (`docker/supervisor/supervisord.conf`) for **Coolify** deployment:

1. `php-fpm` (Unix socket, `app` user)
2. `nginx` (port `8000`)
3. `php artisan horizon` (Redis-backed queue worker)
4. `php artisan schedule:work` (runs `horizon:snapshot` every 5 min and `telescope:prune` daily when installed)

GitHub Actions builds `docker/prod/Dockerfile.prod` on `main` (`:latest`, `:production`, `:prod-<sha>`) and `docker/staging/Dockerfile.staging` on `staging` (`:staging`, `:staging-<sha>`), then optionally triggers Coolify deploy webhooks.

## Context

Earlier iterations experimented with NGINX Unit (replaced on `2026-09-16` by `nginx` + `php-fpm`) and a `CONTAINER_ROLE` split (`2026-09-18`) requiring separate web, Horizon, and scheduler containers, as well as building images directly on the Coolify VPS. Building on a small VPS caused resource spikes, and managing three separate container services per environment added Coolify operational overhead.

## Alternatives Considered

| Option | Pros | Cons / Why Rejected |
| :--- | :--- | :--- |
| **Prebuilt GHCR images + single-container `supervisord` on Coolify** | Zero build load on VPS; atomic deploys of web + Horizon + scheduler together; trivial staging/prod promotion | Scales web and Horizon together in one container unless split later; requires external PostgreSQL and Redis |
| Multi-container `CONTAINER_ROLE` split *(previous)* | Independent scaling of web vs. worker | Extra Coolify service wiring, duplicate env/volume setup, and risk of version skew between web and workers |
| Building Docker images directly on Coolify VPS | No GHCR dependency | Compiles Composer/Vite/PHP extensions on production host, competing with live traffic for CPU/RAM |

## Consequences

- **Positive:** Coolify pulls pre-built `linux/amd64` images directly from GHCR with fast rollbacks via SHA tags; `horizon` and `schedule:work` are always alive alongside `php-fpm` and `nginx` with stdout/stderr logging.
- **Negative / Trade-offs:** Horizontal scaling of the app container would run duplicate `schedule:work` instances unless leader/single-server scheduling or role splitting is reintroduced; Horizon remains mandatory over Redis (`timeout` < supervisor `timeout` < `retry_after`).
- **Derived rules:** Keep heavy work queued (Mailables, exports, third-party APIs) rather than inline HTTP execution, and configure `COOLIFY_WEBHOOK_PRODUCTION` / `COOLIFY_WEBHOOK_STAGING` (plus optional `COOLIFY_API_TOKEN`) in GitHub Secrets.

## Evidence in Code

- [`.github/workflows/docker-publish.yml`](../../.github/workflows/docker-publish.yml) — GHCR build-and-push pipeline and Coolify webhook trigger.
- [`docker/prod/Dockerfile.prod`](../../docker/prod/Dockerfile.prod) and [`docker/staging/Dockerfile.staging`](../../docker/staging/Dockerfile.staging) — 3-stage builds (Composer -> Node/Vite -> PHP 8.4-FPM + Nginx + Supervisor).
- [`docker/supervisor/supervisord.conf`](../../docker/supervisor/supervisord.conf) — process supervision for `php-fpm`, `nginx`, `horizon`, and `schedule:work`.
- [`routes/console.php`](../../routes/console.php) and [`app/Providers/HorizonServiceProvider.php`](../../app/Providers/HorizonServiceProvider.php) — scheduled tasks and Horizon access gate.
- [`README.md`](../../README.md) — Coolify/GHCR deployment summary.
