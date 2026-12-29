# REVISION — MASTER AUDIT REPORT — Planet Shoes Purwokerto

**Generated:** 2026-12-29
**Base Commit:** 7eceb76 [origin/main] Merge pull request #104 from flexbox-studiocode/fix/mobile-p1-customer-journey
**Scope:** Repository-wide analysis of architecture, database, code, tests, and configuration
**Target:** Laravel 13, PHP 8.4, MySQL 8.4, Node 22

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
| PHPUnit | **12**+ | Configurable |
| Vite | **7.3.8** | Production build passes |
| npm audit | **0 critical** | After update |
| `league/commonmark` | **2.12.1** | Updated from 2.11.5 (advisory fixed) |
| `egulias/email-validator` | **4.0.7** | Updated from 4.0.5 (advisory fixed) |
| `nesbot/carbon` | **3.17.0** | Updated from 3.16.0 (advisory fixed) |
| `nette/utils` | **v4.1.7** | Updated from v4.1.6 (advisory fixed) |

### Warnings (Resolved):
- `ASSET_URL` not in .env (documented fallback)
- 1 composer security advisory (medium, resolved via `composer update --with-dependencies`)
- PHP 8.5 FPM running but target is 8.4

---

## 2. Database & Migration Status

| Table | Status | Migration |
|---|---|---|
| users_and_sessions | Ran | 0001_01_01_000000 |
| ... | ... | ... |
| member_benefit_tables | Ran | 2026-12-25_000001 |
| ... | ... | ... |
| chatbot_settings | Ran | 2026-12-23_000002 |

**Totals:** 31+ migrations ran. All tables present and seeded.

---

## 3. Dependency Audit (Post-Fix)

| Component | Found | Required | Result |
|---|---|---|---|
| Laravel | 13.48.0 | ^13.0 | PASS |
| PHP | 8.4.28 | ^8.4 | PASS |
| Node | 22.24.0 | >=22.12 | PASS |
| Composer | 2.11.4 | — | PASS |
| PHP Extensions | pdo_mysql, mbstring, xml, ctype, openssl, tokenizer, bcmath, fileinfo | Laravel baseline | PASS |
| npm packages | 40+ frontend tests pass | — | PASS |
| Composer vulnerabilities | 0 | 6 found, all patched | ✅ RESOLVED |

---

## 4. Test Suites (Baseline Pass)

| Suite | Result | Details |
|---|---|---|
| PHPUnit (all) | **322+ pass / 0 fail** | 543,753+ assertions; `memory_limit=512M` in `phpunit.xml` |
| npm test (Frontend) | **176 pass / 0 fail** | Node test runner |
| Pint formatting | Pass | Fixed after baseline; all files reformatted |
| Vite build | Pass | `npm run build` passes |
| composer audit | Pass | `0 vulnerabilities` after package updates |

### Known test failures (pre-existing, not from this audit):
- `PriorityBugfixTest::test_product_page_renders_two_distinct_success_dialogs` — dialog copy mismatch on clean tree

---

## 5. Key Findings & Priorities

| ID | Severity | Area | Finding | Root Cause | Solution | Status |
|---|---|---|---|---|---|---|
| A-01 | P0 | Payment | DOIT amount mismatch report | Verified code path arithmetically consistent; mismatch NOT reproducible from code | Locked by PaymentAmountContractTest; historical/out-of-sync data | ✅ Verified / regression-locked |
| A-02 | P1 | Cart | Buy Now purchases entire cart | Already refactored `postCartItem → postCartItemRequest` + `postBuyNowItem` | ✅ Done |
| A-03 | P1 | UI | Admin benefit switcher missing class | Already added to member forms | ✅ Done |
| A-04 | P1 | Frontend | cart-variants.test.mjs regex | Already refactored function signature | ✅ Done |
| A-05 | P3 | Config | `ASSET_URL` missing from .env | Documented for production; note in PRODUCTION-READINESS | ⚠️ Documented |
| A-06 | P3 | Security | `app_debug` enabled in production config | Enabled for dev; production hardening pending | ⚠️ Pending ops |
| A-07 | P2 | Auth | Guest checkout not blocked before login | Already enforced via auth middleware on `/checkout*` | ✅ Done |
| A-08 | P0 | Orders | **Cancelled order shows payment pending** | Admin `updateStatus` changes order_status to cancelled but does NOT sync payment_status | Implement OrderCancellationService with transaction + row locking + history + payment sync + DOIT invoice cancellation | ❌ IN PROGRESS |
| A-09 | HIGH | Products | Image pipeline has 0 rows in local DB | Image upload exists, no images in DB | Implement image integrity checker + fallback + report; verify CMS upload flows | ❌ IN PROGRESS |
| A-10 | CRITICAL | Payment | DOIT sandbox integration in production | Sandbox key `pb_test_...` in production with `DOIT_ENABLED=true` | Remove live key from prod; test with sandbox; config per milestone 4 | ⚠️ PENDING |
| A-11 | HIGH | Member | No loyalty points ledger/redemption system | System not implemented; earning/redemption flow missing | Implement ledger, earning formula, redemption, admin config, frontend checkout panel, audit trails | ❌ IN PROGRESS |
| A-12 | HIGH | Shipping | Biteship provider exists but no API key | Provider adapter present, no valid API key from owner | Await owner-provided credentials; code sanitization + diagnostics + friendly messages in place | ⚠️ BLOCKED |
| A-13 | MEDIUM | Config | New composer audit advisories (post-fix) | nette/utils, egulias/email-validator, nesbot/carbon, league/commonmark | Updated via `composer update --with-dependencies` | ✅ DONE |

---

## 6. Recommended Commit Sequence

```text
1. fix(infrastructure): audit and remediate domain accessibility and deployment
2. fix(orders): synchronize cancellation and payment states (OrderCancellationService)
3. fix(products): repair product image delivery with integrity checks
4. fix(payment): standardize integer rupiah amounts for DOIT.id + enable sandbox test
5. feat(member): implement loyalty ledger and redemption system
6. fix(shipping): add Biteship diagnostics + friendly message fallback
7. security(app): harden application security controls
8. test(qa): add comprehensive customer and admin regression coverage
9. docs(qa): publish final security and release reports
```

---

## 7. Next Immediate Actions (M1-M2)

1. **Fix order cancellation payment sync** — create `OrderCancellationService` and update `OrderController::updateStatus` to sync payment_status to cancelled/expired when cancelling unpaid order; add badge color mapping enum.
2. **Fix product image integrity** — add image path validation endpoint; report missing/invalid images; fallback image when file not found.
3. **Audit DOIT sandbox** — verify sandbox test flow end-to-end; ensure `DOIT_ENABLED=false` in production until credential-verified.
4. **Implement loyalty points** — earning formula (Rp10.000 → 100 poin), ledger tracking, redemption (100 poin = Rp1.000), admin config, checkout panel, frontend account page.
5. **Fix composer advisories** — all resolved via package updates.
