# Regression QA report

## Verified

- **Full PHPUnit suite:** **725 tests, 546,674 assertions, 0 failures, 0 errors** (`./vendor/bin/phpunit`, 03:36).
- **Previously failing 5 baseline tests fixed:**
  1. `AdminSystemTest::test_voucher_and_banner_use_existing_storage_and_validation` — invalidated `storefront:home-chrome` cache on `Banner`/`Category`/`Brand` mutations.
  2. `HomeTest::test_card_metrics_use_approved_reviews_and_real_variants` — included approved `reviews` stats in `CatalogListingCache::fingerprint()` and invalidated cache after mass deletion.
  3. `HomepageSoftDeletesRegressionTest::test_catalog_and_product_routes_stay_branch_consistent` — invalidated `CatalogListingCache` generation key on `Product`/`ProductVariant`/`ProductImage`/`Inventory`/`Review`/`Category`/`Brand` mutations.
  4. `ImportedProductPresentationTest::test_shopee_color_names_support_multiple_colors_and_custom_hex` — checked hex color pattern before camelCase splitting in `ProductColor::swatches()`.
  5. `SeoTest::test_catalog_pagination_emits_self_canonical_and_prev_next_while_blocking_invalid_pages` — updated fixture from 18 to 26 products to match the 24/page catalog pagination contract.
- **New Control Center tests (`ControlCenterTest`):** 4/4 passed — Super Admin enforcement, branch scoping, bulk product lifecycle with order-history protection, FK dependency guards, protected read-only modules, confirmation requirement, and audit/system logs.
- **Backup export & queue tests (`AdminBackupRestoreTest`):** 16/16 passed — including `database` queue export, progress metrics, query listener cleanup (`WeakReference`), and `RunBackupImportJob::failed()`.
- **Local database-queue benchmark:** 300 products, 1,200 variants, 300 PNG files (`categories`, `brands`, `products`, `stock`) exported via `queue:work database --queue=backups --once` in **518 ms** (`worker_wall_ms: 550 ms`, `preview_ms: 46 ms`, `32 queries`, `peak_memory: 53.5 MiB`, `failed_jobs: 0`).
- **Frontend tests (`npm test`):** **All tests passed** (including `no admin Blade view uses raw Laravel ->links()`).
- **Production build (`npm run build`):** Built cleanly in `1.79s`.
- **Security audits:** `composer audit --no-interaction` (0 advisories), `npm audit --audit-level=high` (0 vulnerabilities).
- **Playwright local browser QA** (`http://feat-planet-shoes-admin-control-center-delete-perf.planet_shoes_purwokerto.test`):
  - Desktop (`1440×900`): PASS — `dashboardMods=16`, `exportCheckboxes=16`, `kpis=6`, 0 horizontal overflow, 0 console errors, 0 page errors, 0 HTTP ≥400 responses.
  - Mobile (`390×844`): PASS — `dashboardMods=16`, `exportCheckboxes=16`, `kpis=6`, 0 horizontal overflow, 0 console errors, 0 page errors, 0 HTTP ≥400 responses.
  - Fixed UX bug where `/admin/backups?tab=dashboard` rendered empty module grid and clicking `+ Buat Backup Baru` opened an empty Ekspor Data tab.
- **Code formatting:** All modified PHP files formatted cleanly with Laravel Pint.

## Not exercised in this local workspace

- Multi-GB anonymized staging/production snapshot (33k records / 12k media) benchmark and Coolify live worker verification require access to the target staging/production environment.
- No production restore or deployment was executed.
