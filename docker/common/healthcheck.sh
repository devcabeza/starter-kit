#!/bin/bash
set -euo pipefail

if [ "${CONTAINER_ROLE:-}" = "worker" ] || [ "${CONTAINER_ROLE:-}" = "horizon" ]; then
    tr '\0' ' ' < <(cat /proc/[0-9]*/cmdline 2>/dev/null) | grep -F "artisan horizon" > /dev/null
    exit $?
fi

if [ "${CONTAINER_ROLE:-}" = "scheduler" ]; then
    tr '\0' ' ' < <(cat /proc/[0-9]*/cmdline 2>/dev/null) | grep -F "artisan schedule:work" > /dev/null
    exit $?
fi

# Verify HTTP health endpoint (nginx + php-fpm + DB + Redis + storage)
curl -fsS http://localhost:8000/health > /dev/null

# Verify all 4 supervisor-managed processes are RUNNING
running_count=$(supervisorctl -c /etc/supervisor/supervisord.conf status php-fpm nginx horizon scheduler \
    | grep -c "RUNNING" || true)

[ "$running_count" -eq 4 ]
