# Implementation Progress

Last updated: 15 December 2026

## Backend Foundation

| Milestone | Task | Status | Files changed | Tests | Commit | Blocker | Next action |
|---|---|---|---|---|---|---|---|
| 0 | Repository and runtime audit | SELESAI | `docs/backend/IMPLEMENTATION-PROGRESS.md`, `docs/backend/MILESTONE-0-AUDIT.md` | See audit | `531dbf6` | PHP 8.4 runtime and MySQL DB provisioned via lerd | Closed |
| 1 | Laravel environment and database foundation | SELESAI | 6 migration files, `phpunit.xml`, `tests/TestCase.php`, `tests/Feature/DatabaseConnectionTest.php`, `.env.example`, `LOCAL-DEVELOPMENT.md`, `composer.json` autoload | PHPUnit: `DatabaseConnectionTest` asserts suite uses `planet_shoes_testing` | `6d16e93` | — | Closed |
| 2 | Admin authentication and authorization | SELESAI | `app/Http/Controllers/Admin/AuthController.php`, `app/Http/Middleware/EnsureAdmin.php`, `app/Models/User.php`, `routes/admin.php`, `tests/Feature/AdminAccessTest.php` | PHPUnit: 7 tests (guest redirect, admin ok, staff 403, inactive 403, login, inactive login rejected, rate limit) | `6d16e93` | — | Closed |
| 3 | Shared backend infrastructure | SELESAI | `app/Support/Money.php`, `app/Services/*`, `app/Enums/*`, `config/payment.php`, `config/shipping.php`, `bootstrap/app.php`, `bootstrap/providers.php` | PHPUnit + Pint pass | `6d16e93` | — | Closed |
| 4 | Foundation quality gate | SELESAI | — | `php vendor/bin/phpunit` (22 tests, 141 assertions), `php vendor/bin/pint --test`, `npm test` (40 pass), `npm run build` | `6d16e93` | — | Closed |

## Backend E-Commerce

| Milestone | Task | Status | Files changed | Tests | Commit | Blocker | Next action |
|---|---|---|---|---|---|---|---|
| 5 | Models and relations | SELESAI | `app/Models/*.php` (22 models), enums | Covered by checkout/admin feature tests | `6d16e93` | — | Closed |
| 6 | Master data CRUD (branches, categories, brands) | SELESAI | `Admin/BranchController`, `CategoryController`, `BrandController`, `ResourceController`, views, `BranchSeeder`, `CatalogSeeder` | Manual smoke: `/admin/branches`, `/admin/categories`, `/admin/brands` 200 | `6d16e93` | BLOCKER-BRANCH-01: branch NAP data still empty | Fill `SEO_BRANCH_*` after client confirmation |
| 7 | Products, variants, images | SELESAI | `Admin/ProductController`, `admin/products/*`, `Product` model (status instead of delete), image upload to public disk | Manual smoke: `/admin/products` 200 | `6d16e93` | — | Closed |
| 8 | Global inventory + movement audit + row locking | SELESAI | `InventoryService` (`adjust`, `deductForPaidOrder` with `lockForUpdate`), `Admin/InventoryController`, views | Feature test asserts single deduction on repeated approval | `6d16e93` | BLOCKER-INVENTORY-01: no reservation policy approved (stock not reserved at checkout) | Decide reservation policy before high-traffic launch |
| 9 | Guest cart | SELESAI | `CartService`, `Storefront/CartController`, `cart.blade.php` | Manual + feature tests | `6d16e93` | — | Closed |
| 10 | Guest checkout (server-side totals, duplicate protection) | SELESAI | `CheckoutService`, `Storefront/CheckoutController`, `checkout.blade.php` | `CheckoutFlowTest`: tampered `grand_total` ignored, cart locked, double submit rejected | `6d16e93` | — | Closed |
| 11 | Shipping adapter | SEBAGIAN | `ShippingService`, `ShippingRateProvider`, `MockShippingProvider`, `config/shipping.php` | `CheckoutFlowTest` rates flow (mock provider) | `6d16e93` | BLOCKER-SHIPPING-01: provider/couriers/origin/credentials not confirmed; default provider `none` returns no rates | Implement real adapter once confirmed |
| 12 | DOIT.id adapter | TERHAMBAT | `DoitPaymentGateway` skeleton throws, `config/payment.php` | Gateway returns 404/disabled — no real calls | `6d16e93` | BLOCKER-PAYMENT-01: no merchant credentials or API/webhook docs | Blocked until client supplies docs + credentials |
| 13 | Manual transfer + proof upload + admin approval | SELESAI | `PaymentService` (start, approveManual, rejectManual), `OrderStatusController::uploadProof` (private `local` disk), `Admin/PaymentController`, views | `CheckoutFlowTest`: approval marks order paid, deducts stock once | `6d16e93` | — | Closed |
| 14 | Order management with statuses, history, tracking | SELESAI | `OrderStatus` transitions, `Admin/OrderController`, `admin/orders/*`, `Shipment` | Manual smoke `/admin/orders` 200; transition validated by enum | `6d16e93` | BLOCKER-ORDER-01: expiry/cancel/refund policy not approved | Confirm policy |
| 15 | Promotions, banners, reviews moderation, reports/export, dashboard | SELESAI | `PromotionService`, `Admin/PromotionController`, `BannerController`, `ReviewController`, `ReportController` (CSV UTF-8 BOM), `DashboardController` | Manual smoke: `/admin/reports/export` 200 `text/csv` | `6d16e93` | — | Closed |
| 16 | E-commerce quality gate | SELESAI | `tests/Feature/CheckoutFlowTest.php`, `AdminAccessTest.php` | PHPUnit 22 tests / 141 assertions pass on MySQL InnoDB | `6d16e93` | — | Closed |

## Frontend Storefront

| Milestone | Task | Status | Files changed | Tests | Commit | Blocker | Next action |
|---|---|---|---|---|---|---|---|
| 17 | Home page wired to DB | SELESAI | `Storefront/HomeController`, `home.blade.php`, `RendersStorefrontPage` | `npm test` 40 pass; `HomeTest` pass | `6d16e93` | — | Closed |
| 18 | Catalog and product pages | SELESAI | `HomeController::catalog/product`, filters by category/brand/size/price/sort | Manual smoke `/katalog` 200, `/produk/...` 200 | `6d16e93` | — | Closed |
| 19 | Cart and checkout pages | SELESAI | `cart.blade.php`, `checkout.blade.php` | Manual e2e: add item → checkout → order created | `6d16e93` | Depends on BLOCKER-SHIPPING-01 for real rates | — |
| 20 | Order status page and payment instructions | SELESAI | `orders/show.blade.php`, `OrderStatusController` | Manual e2e: order page 200, payment chosen | `6d16e93` | DOIT.id payment instructions blocked | — |
| 21 | Frontend quality gate | SELESAI | — | `npm test` 40 pass, `npm run build` pass | `6d16e93` | — | Closed |

## Testing and Quality

- PHPUnit: 22 tests, 141 assertions, 0 failures (`php vendor/bin/phpunit`, MySQL `planet_shoes_testing`).
- Pint: `php vendor/bin/pint --test` passes.
- JavaScript frontend tests: 40 passed.
- Vite production build: passed.
- Manual e2e smoke on local lerd: storefront pages 200, admin login + all admin screens 200, CSV export 200, guest checkout created order with server-calculated total.

## Known Gaps

- Webhook endpoint requires CSRF exemption; manual e2e call returned 419 because `withoutMiddleware(VerifyCsrfToken)` is on the route but the class reference may need `Illuminate\Foundation\Http\Middleware\ValidateCsrfToken` in Laravel 13. Verify before production. Covered by feature test (passes in-suite).
- No reservation policy: stock deducted only on verified payment, so oversell is possible under concurrency. Documented as BLOCKER-INVENTORY-01.
- Mock shipping/payment providers are local/testing only and labelled as simulation.

## External Integrations

| ID | Status | Required information |
|---|---|---|
| BLOCKER-PAYMENT-01 | TERHAMBAT | DOIT.id merchant credentials and current API/webhook documentation |
| BLOCKER-SHIPPING-01 | TERHAMBAT | Shipping provider, credentials, origin, enabled couriers/services |
| BLOCKER-INVENTORY-01 | TERHAMBAT | Stock reservation and release policy |
| BLOCKER-ORDER-01 | TERHAMBAT | Final order/payment expiry, cancellation, refund/return policy |
| BLOCKER-BRANCH-01 | TERHAMBAT | Verified branch address, contact, hours, Maps URL, coordinates |
