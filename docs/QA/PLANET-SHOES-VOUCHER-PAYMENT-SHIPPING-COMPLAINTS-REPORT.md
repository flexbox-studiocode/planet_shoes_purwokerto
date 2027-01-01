# Planet Shoes Voucher, Payment, Shipping & Complaints QA Report

## Git

- Branch: `fix/planet-shoes-voucher-payment-shipping-complaints-ui`
- Base commit: `1fa7702e60a4cb955ea0b32f4be94ef2e689e410`
- Last implementation commit before this report: `2f308bb`
- The feature commits are on this branch; no production deployment or real payment was performed.
- Branch URL: https://github.com/flexbox-studiocode/planet_shoes_purwokerto/tree/fix/planet-shoes-voucher-payment-shipping-complaints-ui

## Implemented

- Promo CMS rupiah fields use a reusable formatter/parser; displayed grouping uses dots and backend values are normalized to numeric amounts.
- Promotion validity inputs use a date-only `dd/mm/yyyy` picker, validate range order, and normalize date boundaries in `Asia/Jakarta`. End dates remain valid through 23:59:59. Existing datetime rows are preserved; no destructive timestamp migration was introduced.
- Checkout voucher quotes are computed server-side and return structured success details and reason-specific failures. Quoting does not consume quota.
- Manual payment proof submission collects a normalized payer WhatsApp number, retains each proof snapshot/history, and provides admin click-to-chat information.
- Private payment proof previews only serve allow-listed raster content whose detected bytes are valid. Tampered/non-image bytes are not rendered inline; downloads use a safe MIME type and `nosniff`.
- Shipment history and complaint CMS received status/priority badge presentation and responsive UI updates.
- Added focused regression coverage for vouchers, payment proofs, WhatsApp normalization, branch access, and status badge mappings.

## Database

- Added nullable `payer_whatsapp` to `payment_proofs`; this is additive and preserves existing proof records.
- No duplicate tables or destructive migrations were added.
- Migration: `database/migrations/2027_01_02_000001_add_payer_whatsapp_to_payment_proofs.php`

## QA results

| Check | Result |
|---|---|
| `vendor/bin/phpunit` | PASS — 700 tests, 546,437 assertions |
| Focused revision and related feature tests | PASS — 41 tests, 506 assertions |
| `npm test` | PASS — 241 tests, 0 failures |
| `npm run build` | PASS — build completed; Vite reported two unresolved-at-build-time image references that remain runtime-resolved |
| `composer audit --no-interaction` | PASS — no advisories |
| `npm audit` | PASS — 0 vulnerabilities |
| Pint on changed revision files | PASS |
| Full `vendor/bin/pint --test` | BLOCKED by formatting in unchanged baseline files listed below |
| `php artisan test` | BLOCKED — this app does not register Laravel's `test` command; equivalent configured `vendor/bin/phpunit` suite passed |

Full Pint reports only these unchanged files: `app/Http/Controllers/Admin/ProductController.php`, `app/Models/CustomerNotification.php`, `app/Models/ProductVariant.php`, `tests/Feature/AdminAccessTest.php`, `tests/Feature/BiteshipIntegrationTest.php`, `tests/Feature/BiteshipOriginRecoveryTest.php`, `tests/Feature/InstantBranchGateTest.php`, and `tests/Feature/InstantDeliveryTest.php`. They were left untouched as unrelated baseline formatting.

## Local browser QA

- The local storefront loaded and the Purwokerto branch selector worked.
- Opening `/checkout` without a customer session redirected to `/masuk`. No local customer/admin credentials were provided, so authenticated browser walkthroughs of checkout submission, admin screens, and their mobile layouts could not be completed without using or creating local account data.
- Screenshot evidence of that guest checkout redirect: [planet-shoes-checkout-login-redirect.png](./planet-shoes-checkout-login-redirect.png).
- No payment was submitted and no production data was accessed or changed.

## Security checks and limits

- Regression tests verify invalid proof bytes are rejected for inline preview, downloads do not claim image MIME for non-image bytes, and a different-branch admin is denied access.
- Voucher quote tests verify the server-calculated total, minimum spend, expiry boundaries, branch restrictions, inactive/future/expired vouchers, exhausted quota, and that quoting does not consume usage.
- SQL injection, race-condition stress, and real browser-based CSRF/IDOR/payment-tampering exercises were not independently run in this continuation. No claim is made that those manual security exercises passed; the automated repository suite and focused cases above are the evidence gathered.

## Changed files

- Controllers and services: `app/Http/Controllers/Admin/ComplaintController.php`, `PaymentController.php`, `PromotionController.php`, `ShipmentController.php`; `app/Http/Controllers/Storefront/CheckoutController.php`, `OrderStatusController.php`; `app/Services/Payment/PaymentService.php`, `app/Services/Promotion/PromotionService.php`.
- Models/support: `app/Models/PaymentProof.php`, `Shipment.php`; `app/Support/StatusPresentation.php`, `WhatsAppNumber.php`.
- Migration: `database/migrations/2027_01_02_000001_add_payer_whatsapp_to_payment_proofs.php`.
- Assets: `resources/css/admin-refresh.css`, `admin.css`, `pages.css`; `resources/js/admin-date-picker.js`, `admin.js`, `rupiah-input.js`.
- Views/routes: `resources/views/admin/operations/complaints.blade.php`, `ticket-editor.blade.php`; `resources/views/admin/partials/payment-proof-lightbox.blade.php`, `rupiah-field.blade.php`; `resources/views/admin/payments/index.blade.php`, `show.blade.php`; `resources/views/admin/resource/form.blade.php`; `resources/views/admin/shipments/history-show.blade.php`, `history.blade.php`; `resources/views/checkout.blade.php`, `orders/show.blade.php`; `routes/admin.php`.
- Tests: `tests/Feature/AdminShipmentListingTest.php`, `ComplaintTicketTest.php`, `ManualPaymentWorkflowTest.php`, `MasterPromptHardeningTest.php`, and `PlanetShoesRevisionTest.php`.
- QA evidence/report: `docs/QA/planet-shoes-checkout-login-redirect.png` and this report.

## Remaining limitations

- Authenticated local browser walkthroughs and manual security exercises need authorized local QA accounts and data.
- Full-repository Pint still fails on the unrelated baseline files listed above.
- The production build completes despite the two runtime-resolved image-reference warnings.
