# Planet Shoes — Staging Deployment (Coolify / Docker Compose)

Target domain: **https://test.planetshoes.id**
Coolify project: `Test-PlanetShoes` → environment `production`.
Method: **Docker Compose** (`docker-compose.staging.yml`), built by Coolify.

## Services

| Service | Image | Purpose | Public |
|---|---|---|---|
| `app` | build from `deploy/staging/Dockerfile` | nginx + PHP 8.4 FPM, serves `public/` | via Coolify/Traefik only (container port 8080) |
| `mysql` | `mysql:8.4` | database `planet_shoes_staging`, utf8mb4 | internal only (no host port) |
| `worker` | same app image | `php artisan queue:work` | internal |
| `scheduler` | same app image | `php artisan schedule:work` | internal |

Volumes (persisted across redeploys): `mysql-data`, `app-storage`
(`storage/app/public`, `storage/app/private`, `storage/logs`, cached views),
`app-public-build` (Vite manifest), `app-bootstrap-cache` (config/route caches).

## Required Coolify environment variables

Set these in Coolify → resource → Environment Variables (never in Git):

```dotenv
APP_NAME="Planet Shoes QA"
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://test.planetshoes.id
APP_KEY=base64:...                 # generate once: php artisan key:generate --show
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
LOG_CHANNEL=stack
LOG_LEVEL=warning
SEO_INDEXABLE=false
SEO_CANONICAL_URL=https://test.planetshoes.id

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=planet_shoes_staging
DB_USERNAME=planetshoes
DB_PASSWORD=<strong-secret>
MYSQL_ROOT_PASSWORD=<strong-secret>

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
BACKUP_USE_QUEUE=true
BACKUP_QUEUE_NAME=backups
DB_QUEUE_RETRY_AFTER=3720
FILESYSTEM_DISK=local
SESSION_SECURE_COOKIE=true
SESSION_LIFETIME=120
SESSION_ENCRYPT=false

MAIL_MAILER=<smtp-or-log>
MAIL_FROM_ADDRESS=qa@planetshoes.id
MAIL_FROM_NAME="Planet Shoes QA"

ADMIN_EMAIL=<staging-admin@planetshoes.id>
ADMIN_PASSWORD=<strong-random>

# DOIT.id — staging uses the sandbox/test key (DOIT_API_KEY starts with pb_test_).
# Set DOIT_ENABLED=true only while a sandbox key is present; production requires
# live merchant credentials (see BLOCKER-PAYMENT-01).
DOIT_ENABLED=true
DOIT_API_KEY=<pb_test_ sandbox key>
DOIT_BASE_URL=https://pay.doit.id
DOIT_WEBHOOK_SECRET=<random>
PAYMENT_MOCK_ENABLED=false

# Manual transfer (staging test bank)
MANUAL_BANK_NAME="Bank Uji"
MANUAL_ACCOUNT_NUMBER=1234567890
MANUAL_ACCOUNT_HOLDER="Planet Shoes QA"

# Shipping — Biteship sandbox (or disabled).
SHIPPING_PROVIDER=biteship
SHIPPING_ORIGIN_LAT=-7.41687499374953
SHIPPING_ORIGIN_LNG=109.24302335728824
SHIPPING_INSTANT_ENABLED=true
SHIPPING_INSTANT_RADIUS_KM=15
SHIPPING_DEFAULT_ITEM_WEIGHT_GRAMS=1000
BITESHIP_API_KEY=<biteship_test key>
BITESHIP_BASE_URL=https://api.biteship.com
BITESHIP_COURIERS=jnt,jne,jntcargo
BITESHIP_MAX_COURIERS=3
BITESHIP_SHIPPER_NAME="Planet Shoes QA"
BITESHIP_SHIPPER_PHONE=...
BITESHIP_SHIPPER_EMAIL=...
BITESHIP_SHIPPER_ORGANIZATION="Planet Shoes QA"
BITESHIP_SHIPPER_POSTAL_CODE=53114
BITESHIP_WEBHOOK_SIGNATURE_KEY=X-Biteship-Signature
BITESHIP_WEBHOOK_SIGNATURE_SECRET=<random>
```

The Biteship account must have the configured couriers installed. Set
`BITESHIP_COURIERS` in priority order if the account limit is lower than the
number of entries. Refresh Laravel configuration after updating deployment
environment variables. The checkout shows Kargo Standar if Biteship includes
`jntcargo:ft` in the rate response for the package and destination.

## Post-deploy (run once, in the `app` container)

```sh
php artisan migrate --force
php artisan db:seed --force          # AdminUserSeeder + BranchSeeder + CatalogSeeder
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link
php artisan optimize:clear            # if caches are stale
```

The container healthcheck is `GET /up` (Laravel health route). No sensitive
data is exposed there.

## Notes

- No `migrate:fresh` on the server. Migrations run forward only, validated
  against the `planet_shoes_staging` database name first.
- `public/hot` is removed in the Docker build so `@vite` uses the manifest.
- MySQL is not exposed on the host. Connect via `docker exec` or Coolify's
  database tunnel only.
- `APP_KEY` must be set once in Coolify and never regenerated on redeploy.
