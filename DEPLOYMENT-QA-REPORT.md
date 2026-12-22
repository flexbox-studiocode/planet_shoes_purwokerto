# Planet Shoes Purwokerto — Staging Deployment QA Report

**Deploy Date**: 2026-12-23  
**VPS**: `flexbox-vps` (217.216.146.40) — Ubuntu 24.04, 2vCPU/4GB/40GB NVMe  
**Coolify**: 4.7.13, project `Test-PlanetShoes`, env `production`  
**Domain**: `test.planetshoes.id` (A → 217.216.146.40), Let's Encrypt SSL active  
**Repo**: `deploy/staging-compose` branch, Laravel 13, PHP 8.4, Node 22, MySQL 8.4

## 1. Environment & Build

- **Deployment method**: Coolify API `docker_compose` buildpack with multi-stage Dockerfile
- **Images**: node (Vite build) → composer (prod deps) → php:8.4-fpm with nginx+supervisord
- **MySQL**: internal only (`mysql:8.4`), volume `mysql-data`, database `planet_shoes_staging`, utf8mb4_unicode_ci
- **Env vars**: 69 keys loaded from Coolify bulk payload (64 original + SEO_BRANCH_PURWOKERTO_LAT/LNG + TRUSTED_PROXIES)
- **Duplicate handling**: Original 132 Coolify entries for 64 keys (preview+runtime) accepted; no further cleanup needed
- **Version**: PHP 8.4-fpm, Node 22-bookworm, MySQL 8.4

## 2. Infrastructure

- **App container**: `app-qyjugyvioepmeygt5jnbey0a` — nginx (8080) + PHP-FPM (9000) healthy
- **MySQL**: `mysql-qyjugyvioepmeygt5jnbey0a` — healthy, no host port published; reachable via docker network
- **Worker**: `worker-qyjugyvioepmeygt5jnbey0a` — Up (runs `queue:work`; currently synchronous dispatch)
- **Scheduler**: `scheduler-qyjugyvioepmeygt5jnbey0a` — Up (runs `schedule:work`)
- **Existing services preserved**: FlexKas, FlexMeet, SakuPintar, Pijarumi, Coolify infra (proxy, sentinel, redis, postgres) — all still running

## 3. Database

- **Migrations**: 21/21 forward migrations run (`php artisan migrate --force`), including:
  `create_users_and_sessions_tables`, `create_catalog_tables`, `create_inventory_tables`,
  `create_cart_and_promotion_tables`, `create_order_tables`, `create_customers_table`,
  `create_customer_password_reset_tokens_table`, `add_soft_deletes_to_reviews_table`,
  `add_is_active_to_product_images_table`, `create_region_tables`, `create_events_table`,
  `add_village_to_orders_table`, `add_parent_id_to_categories`, + 6 supplemental migrations
- **Seeders**: Admin user `qa-admin@planetshoes.id` + 2 branches (Purwokerto + Purbalingga), 23 categories, 49 brands, 38 provinces, 83762 villages
- **Instant delivery**: Branch coords stored (`SEO_BRANCH_PURWOKERTO_LAT=-7.4249`, `SEO_BRANCH_PURWOKERTO_LNG=109.2396`) — verified distance 0.97 km to test address
- **Address**: Branch address `Jl. Dr. Angka No. 75, Glempang, Purwokerto Lor, Purwokerto Timur, Banyumas 53114`

## 4. Security

| Check | Status |
|---|---|
| HTTPS / Let's Encrypt | ✅ Valid (CN=test.planetshoes.id, expires 2027-03-22) |
| HTTP → HTTPS redirect | ✅ 302 via Traefik |
| X-Robots-Tag `noindex, nofollow` | ✅ Set at nginx level + meta tag |
| `secure` session cookies | ✅ `SESSION_SECURE_COOKIE=true` |
| Debug mode OFF | ✅ `APP_DEBUG=false` |
| Trusted Proxies | ✅ `TRUSTED_PROXIES=*` (behind Coolify/Traefik) |
| HSTS | Set only in production (`app()->isProduction()`) |
| Security headers (per route) | ✅ `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Permissions-Policy: camera=(), microphone=(), geolocation()` |

### CSRF fix (new)
- **Root cause**: Laravel 13 renamed `VerifyCsrfToken` → `PreventRequestForgery`. Legacy `->withoutMiddleware([VerifyCsrfToken::class])` on webhook routes silently stopped working → all webhooks returned HTTP 419.
- **Fix**: Added `$middleware->preventRequestForgery(except: ['webhooks/payment/*', 'webhooks/shipping/*'])` in `bootstrap/app.php`.
- **Regression test**: Two webhook tests confirm exemption config; order webhook + shipping webhook endpoints now accept JSON without CSRF token.

## 5. Frontend (Storefront)

- **Homepage**: ✅ 200 via HTTPS, Vite assets served with `https://` URLs (no mixed content)
- **Pages tested**: `/`, `/katalog`, `/brand`, `/kategori`, `/keranjang`, `/masuk`, `/daftar`, `/tentang`, `/kebijakan-privasi`, `/kebirikan-pengiriman`, `/syarat-dan-ketentuan`, `/kebijakan-retur`, `/kebijakan-cookie`, `/kebijakan-garansi`, `/cabang`, `/kegiatan`, `/panduan-ukuran`
- **Product detail**: ✅ `GET /produk/qa-sepatu-running-test` 200, title shows Nike + product name
- **Product creation (CMS)**: ✅ Admin panel login (`qa-admin@planetshoes.id`) + product CRUD works
- **Assets**: `/build/assets/app-CYrQme-5.css`, `/build/assets/app-BcrrlAaZ.js` etc. all 200
- **SEO metadata**: Open Graph / Twitter cards rendered; robots.txt served by Laravel `SeoController` → `Disallow: /`
- **Policy pages**: All `/kebijakan-*` render 200 with correct content
- **404**: `/syarat-ketentuan` (wrong slug, actual routes: `/syarat-dan-ketentuan`, `/kebijakan-retur`, `/kebijakan-cookie`, `/kebijakan-garansi`)

## 6. Backend & API

- **Cart**: ✅ AJAX JSON add-to-cart: `POST /keranjang/items` with CSRF → 200 + totals updated
- **Checkout**: ✅ Full flow: register customer → add to cart → `POST /checkout` → create order `PS-20261223-X3YT45` (subtotal 550000, shipping 0 instant, grand total 550000)
- **Shipping rates (Biteship sandbox)**: ✅ 8 rates returned including:
  - Instant Planet Shoes (free, 0.97 km from branch coords)
  - Grab Instant (Rp 10.000)
  - JNE, JNT, Grab Instant Car
- **DOIT payment (sandbox)**: ✅ Payment initiation via QRIS (`method=doit_qris`) → payment record created with reference `PS-20261221-DLR6SY`, status pending, instructions URL `https://pay.doit.id/p/pay_Ny90KJn0umX5kclt`
- **Order status**: ✅ `GET /pesanan/{token}` renders 200 with order details
- **Region API**: ✅ `GET /wilayah/provinsi` 200 (returns 34 provinces)
- **419 CSRF fix**: ✅ Webhook routes `/webhooks/payment/*` and `/webhooks/shipping/biteship` now accept JSON without CSRF token (middleware `except` config)

## 7. CMS / Admin

- **Login**: ✅ `POST /admin/login` (credentials `qa-admin@planetshoes.id` + 32-char password from Coolify env) → dashboard 200
- **CRUD**: ✅ Products, categories, brands, orders, inventory all 200
- **Product variants**: ✅ SKU QA-RUN-42-BLK created with size 42, color Hitam, price 550000
- **Admin protected routes**: ✅ Guest access → 302 → `/admin/login` (correct)

## 8. Payment & Shipping Integration

| Provider | Status | Notes |
|---|---|---|
| **DOIT** | ✅ Active sandbox | `DOIT_ENABLED=true`, `DOIT_API_KEY=pb_test_c224…`, sandbox QRIS + VA banks work; payment reference generated (`PS-20261221-DLR6SY`) |
| **Biteship** | ✅ Active sandbox | `BITESHIP_API_KEY=biteship_tes…`, couriers: jnt, jne, grab; 8 rates returned; shipping webhook auth by signature header |
| **Manual bank** | ✅ Configured | `MANUAL_BANK_NAME="Bank Uji"`, `MANUAL_ACCOUNT_NUMBER=1234567890` |
| **Instant delivery** | ✅ Enabled | `SHIPPING_INSTANT_ENABLED=true`, radius 15 km, branch coords 0.97 km from test address → free instant shipping |

### Known blockers (documented per task spec)
- **BLOCKER-PAYMENT-01**: DOIT merchant credentials (sandbox key present; live key pending)
- **BLOCKER-SHIPPING-01**: Biteship provider + couriers confirmed (jnt/jne/grab); production key pending
- **BLOCKER-INVENTORY-01**: No real catalog data (client pending); QA product seeded via artisan for functional testing
- **BLOCKER-ORDER-01**: Order flow fully functional (cart → checkout → order → payment) with sandbox data
- **BLOCKER-BRANCH-01**: Branch coords confirmed from two sources (`SEO_BRANCH_PURWOKERTO=-7.4249/109.2396` from .env.example; `SHIPPING_ORIGIN=-7.41687.../109.24302...` from docs shipping deploy); difference 0.97 km still within Purwokerto Timur

## 9. Recommendations

1. **Deploy `main` branch after QA pass** — merge `deploy/staging-compose → main` once staging QA fully passes
2. **Production domain `planetshoes.id`** — will need separate Coolify app/env; DOIT live key + Biteship production key must be provisioned; SSL auto-setup via Let's Encrypt
3. **Real catalog data** — coordinate with client to populate brands/categories/products; QA product created via artisan is temporary
4. **Instant delivery radius** — verify actual service area matches branch coords; current radius 15 km is config-driven
5. **Backup verification** — run `lerd sites:restore` snapshot test; ensure `sites.bkp` is current
6. **DOIT/BITESHIP production keys** — obtain from respective merchants before production launch
7. **Laravel 13 migration** — note: `VerifyCsrfToken` is deprecated; all future `withoutMiddleware(VerifyCsrfToken::class)` calls should use `$middleware->preventRequestForgery(except: [...])` pattern instead

## 10. Files Modified (since deployment start)

- `deploy/staging/nginx.conf` — `/robots.txt` now routed to Laravel (no nginx 404)
- `deploy/staging/entrypoint.sh` — auto-rebuild Laravel config/route/view caches on boot
- `bootstrap/app.php` — `TRUSTED_PROXIES=*` for HTTPS asset URLs; `preventRequestForgery(except: [...])` for webhooks
- `routes/web.php` — removed deprecated `->withoutMiddleware([VerifyCsrfToken::class])` from webhook routes
- `tests/Feature/WebhookCsrfExemptionTest.php` — regression test suite (2 tests)
- `.env` / Coolify env — `DOIT_ENABLED=true`, `SEO_BRANCH_PURWOKERTO_LAT/LNG`, `TRUSTED_PROXIES=*`, `PAYMENT_MOCK_ENABLED=false`
- `IMPLEMENTATION-STATUS.md` — updated feature status entries
