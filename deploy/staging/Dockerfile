# Planet Shoes Purwokerto — staging runtime image (PHP 8.4 FPM + nginx).
#
# Multi-stage:
#  1. node    – builds Vite 7 assets (resources/css, resources/js → public/build).
#  2. composer – installs production dependencies from composer.lock.
#  3. runtime – PHP 8.4 FPM with nginx; serves public/ and proxies *.php to FPM.
#
# The app is NOT baked with .env. Coolify injects environment variables at
# runtime. Storage and public/build are mounted as persistent volumes by
# docker-compose.yml so redeploys never wipe uploads or the Vite manifest.

# ---------------------------------------------------------------------------
# 1. Frontend (Vite 7, Node >= 22.12)
# ---------------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
# public/hot is a local-dev leftover; remove it so @vite uses the built manifest.
RUN rm -f public/hot && npm run build

# ---------------------------------------------------------------------------
# 2. Composer dependencies (no dev)
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader

# ---------------------------------------------------------------------------
# 3. Runtime
# ---------------------------------------------------------------------------
FROM php:8.4-fpm-bookworm

# System deps + PHP extensions required by Laravel 13 / MySQL 8.4 / image handling.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        nginx supervisor curl ca-certificates \
        libzip-dev libonig-dev libxml2-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring bcmath zip gd exif intl opcache pcntl \
    && apt-get purge -y --auto-remove \
    && rm -rf /var/lib/apt/lists/*

# PHP production INI.
RUN { \
      echo 'opcache.enable=1'; \
      echo 'opcache.memory_consumption=128'; \
      echo 'opcache.interned_strings_buffer=16'; \
      echo 'opcache.max_accelerated_files=20000'; \
      echo 'opcache.validate_timestamps=0'; \
      echo 'opcache.save_comments=1'; \
      echo 'memory_limit=512M'; \
      echo 'upload_max_filesize=100M'; \
      echo 'post_max_size=112M'; \
      echo 'max_input_time=300'; \
      echo 'max_execution_time=300'; \
      echo 'expose_php=Off'; \
      echo 'date.timezone=Asia/Jakarta'; \
    } > /usr/local/etc/php/conf.d/99-planetshoes.ini

WORKDIR /var/www/html

# Application source.
COPY --chown=www-data:www-data . .

# Composer vendor + built assets from earlier stages.
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
# Also keep a copy of this release's Vite build outside the volume mount
# point. The `app-public-build` named volume masks ./public/build on every
# boot; the entrypoint syncs this fresh copy into the volume so redeploys
# never serve a stale manifest/assets from a previous release.
COPY --from=assets --chown=www-data:www-data /app/public/build /opt/planetshoes-build

# Runtime configuration files.
COPY deploy/staging/nginx.conf /etc/nginx/nginx.conf
COPY deploy/staging/php-fpm.conf /usr/local/etc/php-fpm.d/zz-planetshoes.conf
COPY deploy/staging/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY deploy/staging/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && rm -f public/hot public/index.php.bak \
    && mkdir -p storage/app/public storage/app/private storage/framework/{cache,sessions,views} storage/logs bootstrap/cache public/storage \
    && chown -R www-data:www-data storage bootstrap/cache public \
    && chown -R www-data:www-data /var/www/html

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
