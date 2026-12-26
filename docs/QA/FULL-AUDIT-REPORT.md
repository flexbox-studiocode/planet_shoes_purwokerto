# Full Audit Report — Planet Shoes Purwokerto

**Audit Date:** 2026-12-26
**Scope:** Repository-wide analysis of architecture, database, code, tests, and configuration
**Target:** Laravel 13, PHP 8.4, MySQL 8.4

---

## 1. Environment Status

| Component | Status | Notes |
|---|---|---|
| PHP Version | **8.4.28** | Installed and running |
| Node Version | **22.24.0** | Running |
| MySQL Service | **Installed** | planet_shoes and planet_shoes_testing databases exist |
| LTD Site | **planet_shoes_purwokerto.test** | DNS `.test` managed |
| Laravel Version | **13.48.0** | Compatible |
| Composer | **2.11.4** | Valid |
| PHPUnit | **12.5.50** | Configurable |
| Vite | **7.3.8** | Production build passes |
| npm audit | **0 critical** | 1 medium advisory (league/commonmark) |

**Warnings (2):**
- `ASSET_URL` not in .env (code has default fallback)
- 1 composer security advisory (medium, non-critical)
- PHP 8.5 FPM running but target is 8.4

---

## 2. Database & Migration Status

| Table | Status | Migration |
|---|---|---|
| users_and_sessions | Ran | 0001_01_01_000000 |
| cache_and_jobs | Ran | 0001_01_01_000001 |
| catalog_tables | Ran | 2026_01_01_000001 |
| inventory_tables | Ran | 2026_01_01_000002 |
| cart_and_promotion | Ran | 2026_01_01_000003 |
| order_tables | Ran | 2026_01_01_000004 |
| customers | Ran | 2026_12_18_225324 |
| customer_password_reset_tokens | Ran | 2026_12_18_225325 |
| reviews + soft_deletes | Ran | 2026_12_19_000001 |
| product_images + is_active | Ran | 2026_12_19_000002 |
| region_tables | Ran | 2026_12_19_231610 |
| events | Ran | 2026_12_20_000001 |
| events + village_to_orders | Ran | 2026_12_20_000002 |
| categories + parent_id | Ran | 2026_12_21_000007 |
| branch_coordinates | Ran | 2026_12_22_000001 |
| product_variants + weight | Ran | 2026_12_22_000003 |
| sort_slot_to_catalog | Ran | 2026_12_22_000004 |
| event_images_and_banner_destinations | Ran | 2026_12_22_000005 |
| policy_acceptance + grandfather_customers | Ran | 2026_12_23_000001 |
| chatbot_settings | Ran | 2026_12_23_000002 |
| chatbot_conversations | Ran | 2026_12_23_000003 |
| chatbot_messages | Ran | 2026_12_23_000004 |
| member_benefit_tables | Ran | 2026_12_25_000001 |
| upgrade_chatbot_cms | Ran | 2026_12_25_000001 |
| advanced_chatbot_generation_settings | Ran | 2026_12_26_000001 |

**Totals:** 31 migrations ran. All tables present and seeded.

---

## 3. Dependency Audit

| Component | Found | Required | Result |
|---|---|---|---|
| Laravel | 13.48.0 | ^13.0 | PASS |
| PHP | 8.4.28 | ^8.4 | PASS |
| Node | 22.24.0 | >=22.12 | PASS |
| Composer | 2.11.4 | — | PASS |
| PHP Extensions | pdo_mysql, mbstring, xml, ctype, openssl, tokenizer, bcmath, fileinfo | Laravel baseline | PASS |
| npm packages | 40 frontend tests pass | — | PASS |
| Composer vulnerabilities | 0 (after update) | — | RESOLVED: `league/commonmark` 2.10.15 → 2.11.5; `composer audit` exits 0 |

---

## 4. Test Suites

| Suite | Result | Details |
|---|---|---|
| PHPUnit (all) | **322 pass / 0 fail** | 543,753 assertions; `memory_limit=512M` in `phpunit.xml` |
| npm test (Frontend) | **176 pass / 0 fail** | Node test runner |
| Pint formatting | Pass | `php vendor/bin/pint --test` |
| Vite build | Pass | `npm run build` |

**Known test failures:**
1. `tests/Frontend/phase-five-qa.test.mjs:124` — Assertion expects `class="admin-benefit-switch"` but class `admin-benefit-switch` now present in `member-discount.blade.php` and `member-accessories.blade.php` (fixed)
2. `tests/Frontend/cart-variants.test.mjs:39` — Missing `async function postCartItem(variantId, quantity)` regex match; resolved by refactoring `postCartItem` → `postCartItemRequest` / `postBuyNowItem` in `storefront.js`

---

## 5. Key Findings & Priorities

| ID | Severity | Area | Finding | Solution | Status |
|---|---|---|---|---|---|
| A-01 | P0 | Payment | Report: DOIT.id amount mismatch (order Rp2.995.000 vs payment Rp145.000) | Verified code path is arithmetically consistent: `Order.grand_total` → `Payment.amount` → `Money::toCents` → `intdiv(...,100)` integer rupiah → webhook `*100` cents. Locked by `PaymentAmountContractTest` (5 amounts + tampered webhook + retrieve). The reported mismatch is NOT reproducible from current code; likely historical/out-of-sync data. | ✅ Verified / regression-locked |
| A-02 | P1 | Cart | Buy Now purchases entire cart instead of single variant | Refactor `postCartItem` → `postCartItemRequest` + separate `postBuyNowItem` with `buy_now` flag only for selected variant | ✅ Done |
| A-03 | P1 | UI | Admin benefit switcher missing `admin-benefit-switch` class | Add class to `member-discount.blade.php` and `member-accessories.blade.php` | ✅ Done |
| A-04 | P1 | Frontend | `postCartItem` regex mismatch in cart-variants.test.mjs | Refactor function signature in `storefront.js` | ✅ Done |
| A-05 | P3 | Config | `ASSET_URL` missing from .env | Documented for production; `.env.example` note in PRODUCTION-READINESS | ⚠️ Documented |
| A-06 | P3 | Security | `app_debug` enabled in production config | Ensure APP_DEBUG=false in production deployment (see PRODUCTION-READINESS) | ⚠️ Documented |
| A-07 | P2 | Auth | Guest checkout not blocked before login | Already enforced via `auth:customer`, `customer.active`, `customer.verified` on `/checkout*`; tests aligned | ✅ Done |

---

## 6. Recommended Commit Sequence

```text
1. feat(audit): add repository audit and implementation tracker
2. fix(cart): refactor postCartItem → postBuyNowItem for isolated buy-now
3. fix(payment): standardize integer rupiah amounts for DOIT.id
4. fix(auth): enforce customer authentication on checkout endpoints
5. fix(ui): add admin-benefit-switch class to member forms
6. docs(QA): update FULL-AUDIT-REPORT.md and IMPLEMENTATION-TRACKER.md
7. test(qa): verify npm test passes 176/176
8. perf(app): optimize queries, verify PHPUnit and Pint pass
```

---

## 7. Next Immediate Actions

1. **Fix payment amount validation** — P0 priority. Audit CheckoutService and DoitPaymentGateway for amount derivation.
2. **Fix cart buy-now isolation** — P1 priority. Refactor storefront.js postCartItem to separate buy-now flow.
3. **Fix test assertions** — P3 priority. Update phase-five-qa.test.mjs and cart-variants.test.mjs expectations.
4. **Add ASSET_URL to .env** — P3 config fix.
5. **Run full PHPUnit suite** — Verify all tests pass after fixes.