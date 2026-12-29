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

# Sync this release's Vite assets into the persistent public/build volume.
# The volume masks the image's ./public/build, so without this a redeploy
# would keep serving the previous release's manifest/assets (stale hashed
# filenames -> "Unable to locate file in Vite manifest" 500 errors).
if [ -d /opt/planetshoes-build ]; then
  mkdir -p public/build
  if ! cmp -s /opt/planetshoes-build/manifest.json public/build/manifest.json 2>/dev/null; then
    # Remove stale files from previous releases before copying the new build.
    find public/build -mindepth 1 -maxdepth 1 -exec rm -rf {} + 2>/dev/null || true
    cp -a /opt/planetshoes-build/. public/build/ 2>/dev/null || true
  fi
  chown -R www-data:www-data public/build 2>/dev/null || true
fi

# Public storage symlink (idempotent). Some images/deploys leave
# public/storage as a plain directory; `storage:link --force` cannot replace
# it, so clear any non-smlink leftover first. User uploads live under
# storage/app/public, never in public/storage itself, so this is always safe.
if [ ! -L public/storage ] && [ -d storage/app/public ]; then
  rm -rf public/storage
  php artisan storage:link --force >/dev/null 2>&1 || true
  # Fall back to a manual symlink if artisan is unavailable (e.g. no .env).
  [ -L public/storage ] || ln -sfn storage/app/public public/storage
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
