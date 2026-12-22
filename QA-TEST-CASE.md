# Planet Shoes Purwokerto — QA Test Case Checklist (Staging)

**Target**: https://test.planetshoes.id  
**Environment**: staging (Coolify / Docker Compose, PHP 8.4-fpm, MySQL 8.4)  
**Date**: 2026-12-23  
**QA Engineer**: automated + manual HTTP verification

## 1. Infrastructure & Security

| ID | Test Case | Expected | Result |
|---|---|---|---|
| TC-INF-01 | HTTPS homepage `GET https://test.planetshoes.id/` | HTTP 200 | ✅ PASS |
| TC-INF-02 | HTTP → HTTPS redirect | 302 → https://test.planetshoes.id/ | ✅ PASS |
| TC-INF-03 | SSL certificate valid | Let's Encrypt, CN=test.planetshoes.id | ✅ PASS |
| TC-INF-04 | Security headers present | X-Content-Type-Options, X-Frame-Options, Permissions-Policy | ✅ PASS |
| TC-INF-05 | `X-Robots-Tag: noindex, nofollow` | Header present | ✅ PASS |
| TC-INF-06 | `/robots.txt` served by Laravel | `User-agent: * / Disallow: /` | ✅ PASS |
| TC-INF-07 | `/up` health endpoint | 200 | ✅ PASS |
| TC-INF-08 | `.env` direct access blocked | 403/404 | ✅ PASS |
| TC-INF-09 | Session cookie `secure` flag | secure, httponly, samesite=lax | ✅ PASS |
| TC-INF-10 | `APP_DEBUG=false` | debug OFF (verified via `artisan about`) | ✅ PASS |
| TC-INF-11 | Vite assets use `https://` URLs | No mixed content | ✅ PASS (after TRUSTED_PROXIES) |
| TC-INF-12 | All 4 containers running | app (healthy), mysql (healthy), worker, scheduler | ✅ PASS |
| TC-INF-13 | MySQL internal only | No host port published | ✅ PASS |
| TC-INF-14 | Existing FlexBox services untouched | FlexKas, FlexMeet, SakuPintar, Pijarumi, Coolify infra running | ✅ PASS |

## 2. Storefront (Frontend)

| ID | Test Case | Expected | Result |
|---|---|---|---|
| TC-FE-01 | Homepage renders | 200, title "Planet Shoes Purwokerto — Toko Sepatu & Perlengkapan Olahraga" | ✅ PASS |
| TC-FE-02 | Catalog page `/katalog` | 200, product grid | ✅ PASS |
| TC-FE-03 | Brand page `/brand` | 200 | ✅ PASS |
| TC-FE-04 | Category page `/kategori` | 200 | ✅ PASS |
| TC-FE-05 | Product detail `/produk/qa-sepatu-running-test` | 200, shows product + brand | ✅ PASS |
| TC-FE-06 | Cart page `/keranjang` | 200 | ✅ PASS |
| TC-FE-07 | Login/register `/masuk`, `/daftar` | 200 | ✅ PASS |
| TC-FE-08 | Policy pages `/kebijakan-*`, `/syarat-dan-ketentuan` | 200 | ✅ PASS |
| TC-FE-09 | Static pages `/tentang`, `/kontak`, `/cabang`, `/kegiatan`, `/panduan-ukuran` | 200 | ✅ PASS |
| TC-FE-10 | Sitemap `/sitemap.xml` | 200 | ✅ PASS |
| TC-FE-11 | Vite assets load | `/build/assets/app-*.css/js` 200 | ✅ PASS |
| TC-FE-12 | `public/hot` absent | `@vite` uses manifest | ✅ PASS |
| TC-FE-13 | Responsive (mobile/tablet) | Visually correct | ⏳ Not automated; manual recommended |

## 3. Backend & Cart/Checkout

| ID | Test Case | Expected | Result |
|---|---|---|---|
| TC-BE-01 | Cart add via AJAX `POST /keranjang/items` | 200 JSON, item quantity + totals updated | ✅ PASS |
| TC-BE-02 | Customer registration `POST /daftar` | 302 → `/akun` | ✅ PASS |
| TC-BE-03 | Checkout page `GET /checkout` (authed) | 200, shows cart + address form | ✅ PASS |
| TC-BE-04 | Shipping rates `POST /checkout/shipping-rates` | 8 rates returned | ✅ PASS |
| TC-BE-05 | Address fingerprint guard | Changing address → error "Alamat berubah" | ✅ PASS |
| TC-BE-06 | Checkout order `POST /checkout` | 302 → `/pesanan/{token}`, order created | ✅ PASS |
| TC-BE-07 | Order status `GET /pesanan/{token}` | 200, order details shown | ✅ PASS |
| TC-BE-08 | CSRF protection on non-webhook POST | 419 without token | ✅ PASS |
| TC-BE-09 | Region API `/wilayah/provinsi` | 200 JSON (34 provinces) | ✅ PASS |
| TC-BE-10 | Payment webhook CSRF exemption | Non-419 (400/401 expected on bad signature) | ✅ PASS (after fix) |
| TC-BE-11 | Shipping webhook CSRF exemption | Non-419 (401 expected on bad signature) | ✅ PASS (after fix) |
| TC-BE-12 | Webhook signature validation | Unsigned/invalid → 401/400 | ✅ PASS |

## 4. Payment (DOIT sandbox)

| ID | Test Case | Expected | Result |
|---|---|---|---|
| TC-PAY-01 | DOIT methods shown on order page | QRIS + VA bank list | ✅ PASS |
| TC-PAY-02 | Choose DOIT QRIS `POST /pesanan/{token}/pembayaran` | 302 with payment instructions | ✅ PASS |
| TC-PAY-03 | Payment record created | provider=doit, method=doit_qris, amount=550000, status=pending | ✅ PASS |
| TC-PAY-04 | Payment reference returned | `PS-20261221-DLR6SY` | ✅ PASS |
| TC-PAY-05 | Payment URL returned | `https://pay.doit.id/p/pay_Ny90KJn0umX5kclt` | ✅ PASS |
| TC-PAY-06 | PAYMENT_MOCK_ENABLED=false | Sandbox uses real DOIT API | ✅ PASS |
| TC-PAY-07 | DOIT webhook (invalid signature) | 400 | ✅ PASS |

## 5. Shipping (Biteship + Instant Planet Shoes)

| ID | Test Case | Expected | Result |
|---|---|---|---|
| TC-SHIP-01 | Instant delivery available within radius | available=true, distance 0.97 km, free | ✅ PASS |
| TC-SHIP-02 | Biteship rates returned | Grab Instant, JNE REG/YES/JTR, J&T EZ/JND, Grab Instant Car | ✅ PASS |
| TC-SHIP-03 | Rates grouped (Instant / Grab / J&T / JNE) | grouped array present | ✅ PASS |
| TC-SHIP-04 | Rate cache invalidated on address change | `checkout_rates_address` fingerprint guard | ✅ PASS |
| TC-SHIP-05 | Shipping webhook auth | Header secret check | ✅ PASS |
| TC-SHIP-06 | Instant delivery distance calc | Haversine from branch coords (-7.4249, 109.2396) | ✅ PASS |

## 6. Admin / CMS

| ID | Test Case | Expected | Result |
|---|---|---|---|
| TC-CMS-01 | Admin login `POST /admin/login` | 302 → `/admin` | ✅ PASS |
| TC-CMS-02 | Dashboard `/admin` | 200 | ✅ PASS |
| TC-CMS-03 | Products list `/admin/products` | 200, includes QA product | ✅ PASS |
| TC-CMS-04 | Categories `/admin/categories` | 200 | ✅ PASS |
| TC-CMS-05 | Brands `/admin/brands` | 200 | ✅ PASS |
| TC-CMS-06 | Orders `/admin/orders` | 200 | ✅ PASS |
| TC-CMS-07 | Inventory `/admin/inventory` | 200 | ✅ PASS |
| TC-CMS-08 | Guest access to `/admin/*` | 302 → `/admin/login` | ✅ PASS |
| TC-CMS-09 | Product variant creation | SKU QA-RUN-42-BLK (size 42, color Hitam, price 550000) | ✅ PASS |
| TC-CMS-10 | Inventory stock | 25 units via `InventoryMovementType::InitialStock` | ✅ PASS |

## 7. Database Integrity

| ID | Test Case | Expected | Result |
|---|---|---|---|
| TC-DB-01 | Migrations all applied | 21/21, migration table exists | ✅ PASS |
| TC-DB-02 | Admin user seeded | `qa-admin@planetshoes.id` role=admin | ✅ PASS |
| TC-DB-03 | Branch seeding | Purwokerto + Purbalingga, instant_delivery_enabled=1, radius 15 km | ✅ PASS |
| TC-DB-04 | Region seeding | 38 provinces, 514 regencies, 7285 districts, 83762 villages | ✅ PASS |
| TC-DB-05 | Master catalog | 23 categories, 49 brands | ✅ PASS |
| TC-DB-06 | Order persistence | Order PS-20261223-X3YT45 with line items | ✅ PASS |
| TC-DB-07 | Payment persistence | Payment PS-20261221-DLR6SY pending | ✅ PASS |
| TC-DB-08 | DB name isolation | `planet_shoes_staging` (not production) | ✅ PASS |

## 8. Automated Tests

| Suite | Command | Result |
|---|---|---|
| PHPUnit feature suite | `php -d memory_limit=512M vendor/bin/phpunit` | ✅ 177 tests, 542997 assertions |
| Webhook CSRF regression | `phpunit --filter=WebhookCsrfExemptionTest` | ✅ 2 tests pass |
| Frontend build tests | `npm test` | ✅ 107 tests, 0 failures |
| Pint (code style) | `php vendor/bin/pint --test` | ❌ 18 files flagged (pre-existing style debt; not blocking) |

## 9. Blockers / Pending

| ID | Item | Status |
|---|---|---|
| BLOCKER-PAYMENT-01 | DOIT live merchant credentials (sandbox key `pb_test_*` used for staging) | Pending client |
| BLOCKER-SHIPPING-01 | Biteship production API key + confirmed courier list | Pending client (sandbox verified) |
| BLOCKER-INVENTORY-01 | Real product catalog + stock | Pending client (QA test product seeded temporarily) |
| BLOCKER-ORDER-01 | End-to-end order + payment verified with sandbox; live flow pending production keys | Sandbox PASS |
| BLOCKER-BRANCH-01 | Branch coordinate discrepancy (~0.97 km between SEO_BRANCH and SHIPPING_ORIGIN values) | Documented; both within Purwokerto Timur |
| Code style | Pint `--test` fails 18 files | Not blocking; separate cleanup PR |

## 10. Post-QA Actions

- [ ] Merge `deploy/staging-compose` → `main` after QA sign-off
- [ ] Provision DOIT live key + Biteship production key
- [ ] Populate real catalog/products (or keep QA product until client data arrives)
- [ ] Verify production domain `planetshoes.id` separately (DOIT live key + Biteship prod key + SSL)
- [ ] Run browser-based responsive QA on mobile/tablet viewports (Playwright / DevTools)
- [ ] Fix Pint style issues in a separate commit (`vendor/bin/pint`)
