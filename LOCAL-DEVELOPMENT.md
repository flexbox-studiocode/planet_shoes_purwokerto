# Local Development

## Requirements

- PHP 8.4
- Composer
- Node.js with npm
- MySQL 8.4

Lerd project uses PHP 8.4 and MySQL service. Never use SQLite for checkout or inventory tests.

## Setup

```bash
cp .env.example .env
composer install
npm ci
php artisan key:generate
```

Create databases using MySQL account with create-database permission:

```sql
CREATE DATABASE planet_shoes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE planet_shoes_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Run local schema plus explicit local-only sample rows:

```bash
php artisan migrate:fresh --seed
php artisan storage:link
npm run build
```

`migrate:fresh` drops every table in chosen database. Use only fresh local DB. Never run on production or database with valuable data.

Local admin account after seed:

```text
Email: admin@planet-shoes.test
Password: password
```

Override with `ADMIN_EMAIL` and `ADMIN_PASSWORD` before seeding. Non-local environments never receive fallback account.

## Payments and shipping

- `DOIT_ENABLED=false`: DOIT.id blocked pending real merchant credentials and API/webhook docs.
- `SHIPPING_PROVIDER=none`: no shipping rate is invented. Local/testing may explicitly select mock provider.
- `PAYMENT_MOCK_ENABLED=true`: mock method local/testing only.

## Local HTTPS (Geolocation API & GPS)

Browser Geolocation API (`navigator.geolocation`) requires a secure context (`https://` or `localhost`). On `.test` domains served over plain `http://`, browsers will reject GPS requests with a secure-context error; manual pin placement on the Map Picker remains available at all times.

To enable trusted local HTTPS with Lerd (uses `mkcert` CA — never disable browser security):

```bash
lerd secure
```

Then update `APP_URL` in `.env` to `https://planet_shoes_purwokerto.test` and clear config cache:

```bash
php artisan config:clear
```

To revert back to HTTP locally:

```bash
lerd unsecure
```

## Checks

```bash
php vendor/bin/phpunit
php vendor/bin/pint --test
npm test
npm run build
```

PHP tests use `planet_shoes_testing` from `phpunit.xml`, migrated transactionally by `RefreshDatabase`.
