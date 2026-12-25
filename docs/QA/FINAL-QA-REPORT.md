# Final QA Report — Planet Shoes Purwokerto

**Date:** 2026-12-26
**Branch:** `main`
**Baseline commit:** `d6232e1` → latest `3433dd0`
**Scope:** Automated tests, database integrity, security, performance, logging, and release gates.

---

## 1. Test Execution Summary

| Suite | Command | Result |
|---|---|---|
| PHPUnit (full) | `php vendor/bin/phpunit` | ✅ **322 tests, 543,753 assertions, 0 failures** |
| Frontend (node) | `npm test` | ✅ **176 tests, 0 failures** |
| Production build | `npm run build` | ✅ Vite build succeeds |
| Code style | `php vendor/bin/pint --test` | ✅ Passed |
| Composer audit | `composer audit` | ✅ No advisories |
| npm audit | `npm audit` | ✅ 0 critical, 1 medium (dev-only, no fix available) |

**PHPUnit memory:** `phpunit.xml` now sets `<ini name="memory_limit" value="512M"/>`, resolving the previous `RegionDataTest` memory exhaustion at 128M.

---

## 2. Coverage by Domain

### Payment & DOIT.id
- `PaymentAmountContractTest` (7 tests, 24 assertions):
  - Payload amount is exact integer rupiah for `Rp1`, `Rp145.000`, `Rp800.000`, `Rp2.995.000`, `Rp10.000.000`.
  - Stored `Payment.amount` equals `Order.grand_total`.
  - Tampered webhook (`Rp145.000` vs order `Rp2.995.000`) is rejected → payment stays pending, notification logged `amount_mismatch`.
  - Correct webhook amount transitions to paid.
  - `DoitPaymentGateway::retrieve` converts rupiah to cents consistently.
- Amount derivation verified end-to-end: `CheckoutService` (cents → decimal) → `PaymentService` (`amount = grand_total`) → `DoitPaymentGateway` (`intdiv(Money::toCents(amount), 100)` whole rupiah) → webhook (`*100` cents).
- **P0 A-01 conclusion:** the reported Rp2.995.000 vs Rp145.000 mismatch is **not reproducible** in current code; contract is now locked by tests.

### Checkout & Authentication
- All `/checkout*` routes gated by `auth:customer`, `customer.active`, `customer.verified`.
- `test_guest_checkout_redirected_to_login_when_unauthenticated` and `OrderNotificationEmailTest::test_guest_checkout_queues_no_email` assert unauthenticated checkout returns 401 (JSON) and creates no order/email.
- `data-customer-authenticated` exposed on `home`, `catalog`, `product`, `cart` for client-side auth gating.

### Cart
- Buy-now isolated from add-to-cart via `postCartItemRequest` / `postBuyNowItem`.
- Cart selection (`selectedItemIds`, `cart_selection` session) respected in totals, shipping, and checkout.

### Inventory
- `InventoryService` deducts on paid transition with `lockForUpdate`.
- Duplicate webhook cannot double-deduct (idempotent).
- Storefront `sold_out` computed from `inventories.quantity_on_hand` via `Product::scopeSoldOut` / `total_stock`; no stale cache on inventory/price.
- `ShippingService` cache keyed by cart fingerprint (variant ids + quantities) so inventory/price change invalidates rates.

### Admin & Master Data
- Category/brand master data integrates into product form without duplicates (`MasterCatalogTest`).
- Member management: index (search/filter/paginate), membership update, benefit program CRUD, gift allocation.
- `admin-benefit-switch` class present on member-discount and member-accessories forms.

---

## 3. Database Integrity

- 31 migrations ran; `planet_shoes_purwokerto` and `planet_shoes_testing` provisioned.
- Foreign keys, unique constraints (SKU, slug, order_number) verified through migrations and tests.
- Order totals are integer cents (`Money`), no float arithmetic in money paths.
- Inventory movements recorded via `InventoryMovement` audit trail.

---

## 4. Security

See `SECURITY-AUDIT.md` for the full control matrix. Summary:
- Authz on admin routes via `admin:<permission>` middleware; customer account scoping by `customer_id`.
- CSRF enforced except webhook routes (signature-verified).
- Payment webhook: HMAC signature + timestamp tolerance + event id dedup + amount match.
- Payment proof on private disk served through authorized controller.
- No secrets committed; `.env` ignored.
- Dependency advisory resolved (`league/commonmark` 2.11.5).

---

## 5. Performance

- `HomeController::catalogQuery` eager-loads `category`, `brand`, `variants.inventory`, `images` and uses `withAvg` for ratings → no N+1 on listing/product pages.
- `sold_units` computed in a single subquery.
- No caching layer on inventory/price → admin changes visible immediately.
- Vite production build optimized (hashed assets, gzip).

---

## 6. Logging & Monitoring

- 24 `Log::` calls across services; payment webhook failures (`reference` unknown, amount mismatch, paid on cancelled order), DOIT reconcile failures, shipment creation failures all logged with context.
- `config/logging.php` supports stack/single/daily; `.env.example` documents `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL`.
- Webhook payloads redacted before logging.

---

## 7. Known Blockers (external credentials)

| ID | Area | Status |
|---|---|---|
| BLOCKER-PAYMENT-01 | DOIT.id live/sandbox | ❌ BLOCKED — no merchant sandbox credentials / official API docs |
| BLOCKER-SHIPPING-01 | Biteship live rates/shipments | ❌ BLOCKED — no production provider credentials / courier approval |
| BLOCKER-BRANCH-01 | Branch data | ⚠️ Seeded; production branch coordinates to be confirmed |
| BLOCKER-ORDER-01 | Order business policies | ⚠️ Reservation/expiry/refund policy to be confirmed |

Mock tests cover the integration contracts; live verification is documented as pending in `PRODUCTION-READINESS.md`.

---

## 8. Release Recommendation

- **Code readiness:** ✅ Green (tests, build, style, audit all pass).
- **Production readiness:** ⚠️ Conditional — requires production env hardening and external credential verification. See `PRODUCTION-READINESS.md`.
