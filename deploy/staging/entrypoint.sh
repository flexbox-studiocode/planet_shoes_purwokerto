#!/bin/sh
# Planet Shoes staging entrypoint.
#
# Only prepares paths/permissions + linked storage. Migrations, config cache
# and seeders run explicitly as a one-off step (see DEPLOYMENT notes) — the
# public container never migrates on boot.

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

exec "$@"
