#!/bin/sh
# Planet Shoes staging entrypoint.
#
# Prepares paths/permissions, links public storage, and rebuilds Laravel's
# config/route/view caches so Coolify environment changes apply on redeploy.
# It NEVER runs migrations or seeders — those are explicit one-off steps.
# Set SKIP_ARTISAN_CACHE=1 to skip the cache build.

set -e

cd /var/www/html

mkdir -p \
  storage/app/public \
  storage/app/private \
  storage/framework/cache \
  storage/framework/sessions \
  storage/framework/views \
  storage/logs \
  bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Public storage symlink (idempotent).
if [ ! -L public/storage ] && [ -d storage/app/public ]; then
  php artisan storage:link --force >/dev/null 2>&1 || true
fi

# Rebuild caches with the current environment. Runs as www-data so the cache
# files keep the right owner, then the ownership is re-asserted below.
if [ "${SKIP_ARTISAN_CACHE:-0}" != "1" ] && [ -f artisan ] && id www-data >/dev/null 2>&1; then
  su -s /bin/sh www-data -c 'php artisan config:cache >/dev/null 2>&1 || true' 2>/dev/null || true
  su -s /bin/sh www-data -c 'php artisan route:cache >/dev/null 2>&1 || true' 2>/dev/null || true
  su -s /bin/sh www-data -c 'php artisan view:cache >/dev/null 2>&1 || true' 2>/dev/null || true
fi

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

exec "$@"
