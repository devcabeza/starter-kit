#!/bin/bash
set -e

ENV_LABEL="${APP_ENV_LABEL:-${APP_ENV:-production}}"
echo "Starting Laravel (${ENV_LABEL})..."

# Ensure storage and cache directories exist with correct permissions
mkdir -p storage/framework/{sessions,views,cache} storage/logs storage/app/public bootstrap/cache
chown -R app:app storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# Ensure php-fpm run directory exists with correct ownership
mkdir -p /var/run/php
chown app:app /var/run/php

# Coolify auto-generates APP_URL with http:// behind a TLS reverse proxy
if [ -n "${APP_URL:-}" ] && [[ "$APP_URL" == http://* ]]; then
    export APP_URL="${APP_URL/http:\/\//https://}"
    echo "Corrected APP_URL scheme to HTTPS: $APP_URL"
fi

# Discover packages (skipped during composer install --no-scripts)
php artisan package:discover --no-interaction
chown -R app:app /var/www/html/bootstrap/cache

# Optional single-role or custom-command overrides
if [ "${CONTAINER_ROLE:-}" = "worker" ] || [ "${CONTAINER_ROLE:-}" = "horizon" ]; then
    echo "Starting Horizon worker only..."
    exec su -s /bin/bash app -c "exec php /var/www/html/artisan horizon"
fi

if [ "${CONTAINER_ROLE:-}" = "scheduler" ]; then
    echo "Starting scheduler only..."
    exec su -s /bin/bash app -c "exec php /var/www/html/artisan schedule:work"
fi

if [ -n "${CUSTOM_COMMAND:-}" ]; then
    echo "Starting custom command: $CUSTOM_COMMAND"
    exec sh -c "$CUSTOM_COMMAND"
fi

if [ $# -gt 0 ] && [ "$1" != "/usr/bin/supervisord" ] && [ "$1" != "supervisord" ]; then
    echo "Executing command: $*"
    exec "$@"
fi

# Run database migrations before starting web, Horizon, and scheduler
php artisan migrate --force

# Cache Laravel configuration and compiled artifacts
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction
php artisan event:cache --no-interaction

# Ensure public storage symlink and Livewire static assets exist
php artisan storage:link --force 2>/dev/null || true
php artisan livewire:publish --assets --no-interaction 2>/dev/null || true

# Re-apply ownership so php-fpm, Horizon, and scheduler (running as app) can write logs/cache
chown -R app:app /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

echo "Laravel (${ENV_LABEL}) ready. Starting supervisord (php-fpm + nginx + horizon + scheduler)..."

exec "$@"
