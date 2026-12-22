# Implementation Status

Last updated: 23 December 2026 · Staging deployed at https://test.planetshoes.id (branch `deploy/staging-compose`)

| Area | Status | Notes |
|---|---|---|
| Laravel 13 + PHP 8.4 + MySQL 8.4 foundation | SELESAI | 21 migrations, InnoDB, utf8mb4_unicode_ci |
| Models, enums, services | SELESAI | 22 models, 4 enums, money as integer cents |
| Admin auth (session) + authorization | SELESAI | `admin`/`staff` roles, admin-only write access, login rate limit |
| Master data CRUD | SELESAI | Branches (Purwokerto, Purbalingga), categories, brands |
| Products / variants / images | SELESAI | Archive via `status`, no hard delete |
| Global inventory + movement audit | SELESAI | `lockForUpdate()`, mutation audit rows |
| Guest cart | SELESAI | Session token, 30-day expiry |
| Guest checkout | SELESAI | Server-recalculated totals, duplicate submit protection |
| Shipping adapter | SELESAI (sandbox) | Biteship sandbox live rates + Instant Planet Shoes (15 km radius); production key pending |
| DOIT.id payment | SELESAI (sandbox) | QRIS + VA banks via sandbox key (`pb_test_*`); live merchant key pending |
| Manual transfer + proof + approval | SELESAI | Private disk, admin approve/reject |
| Order management | SELESAI | Separate order/payment status, transitions, history, tracking |
| Promotions, banners, reviews, reports, dashboard | SELESAI | CSV export with UTF-8 BOM |
| Storefront DB integration | SELESAI | Home, catalog, product, cart, checkout, order status |
| Staging deployment (Coolify) | SELESAI | Docker Compose, app+mysql+worker+scheduler, HTTPS/SSL, webhook CSRF fix |
| Tests | LULUS | PHPUnit 177/177 (542.997 assertions), JS 107, Pint `--test` fails 18 files (style debt) |

See `DEPLOYMENT-QA-REPORT.md` and `QA-TEST-CASE.md` for the full staging QA record.

## Blockers

- **BLOCKER-PAYMENT-01** — DOIT.id live merchant credentials missing (staging uses sandbox key).
- **BLOCKER-SHIPPING-01** — Biteship production API key pending (sandbox verified: jnt/jne/grab).
- **BLOCKER-INVENTORY-01** — stock reservation policy not approved (deduction only on verified payment).
- **BLOCKER-ORDER-01** — order/payment expiry, cancellation, refund policy not approved.
- **BLOCKER-BRANCH-01** — verified branch NAP data not fully confirmed; coordinates differ ~0.97 km between SEO_BRANCH_PURWOKERTO and SHIPPING_ORIGIN values.

## Recommended next steps

1. Collect the blocker inputs above from the client (live DOIT + Biteship keys, real catalog data, branch NAP).
2. Merge `deploy/staging-compose` → `main` after staging QA sign-off.
3. Populate real products/stock (QA test product `qa-sepatu-running-test` is temporary).
4. Fix Pint style debt in a separate commit (`vendor/bin/pint`).
5. Run `php vendor/bin/phpunit`, `npm test`, `npm run build` before every release.

