# Final Security Audit Report — Planet Shoes Purwokerto

**Date:** 2026-12-30  
**Branch:** `feature/brand-address-map-instant-delivery`  
**Audit scope:** Local environment (`planet_shoes_purwokerto.test`), code review + automated tests  
**Out of scope:** Production VPS, external provider accounts (DOIT.id, Biteship, Brevo) — no destructive tests performed

---

## 1. Summary

This audit re-verifies the security posture after the recovery fixes (homepage 500 + admin login 500 + ProductVariant scope fix). All critical security controls are in place and verified by automated tests. Two integration-level validations remain blocked on external provider credentials (not code-level failures).

**Overall status: PASS for code-level controls; CONDITIONAL for live service integrations.**

---

## 2. Findings

### SEC-001 — Medium — Dependency advisory (RESOLVED)

- **Package:** `league/commonmark`
- **Advisory:** `PKSA-pfdn-kcbw-n4m7` / `GHSA-3jp3-hwvj-8g9p`
- **Impact:** Memory exhaustion from crafted Markdown input under 128M limit.
- **Root cause:** Outdated package version.
- **Status:** **RESOLVED** — updated to `2.11.5`; `composer audit` exits 0.
- **Retest:** `composer audit` — `No security vulnerability advisories found.`

### SEC-002 — Medium — DOIT.id live integration (BLOCKED on external credentials)

- **Impact:** Payment provider integration cannot be live-validated without merchant sandbox credentials and current webhook documentation.
- **Root cause:** External dependency, not code defect.
- **Code-level verification (PASSED):**
  - HMAC-SHA256 webhook signature verification (`timestamp + "." + raw body` + secret).
  - Timestamp tolerance (300 s default) prevents replay attacks.
  - Amount contract: webhook `amount_cents` must equal `order.grand_total` in cents; mismatch → `amount_mismatch` recorded, order NOT marked paid (`PaymentAmountContractTest` locks this).
  - Idempotency: provider event ID dedup; double webhook is a no-op.
  - Late-paid webhook for cancelled order → `late_paid_cancelled` flag, order not resurrected, inventory not restored.
  - Browser redirect alone NEVER marks paid — only provider-verified webhook or reconciliation via provider API.
- **Remediation:** Do NOT enable `DOIT_ENABLED=true` in production until sandbox test proves the payload/webhook contract. Default config is `DOIT_ENABLED=false`.
- **Residual risk:** External provider verification pending; code-level contract verified by tests.

### SEC-003 — Medium — Biteship live integration (BLOCKED on external credentials)

- **Impact:** Shipping provider production validation requires approved merchant account + webhook signature secret configured in the Biteship dashboard.
- **Root cause:** External dependency.
- **Code-level verification (PASSED):**
  - Webhook authentication: configurable signature header (default `X-Biteship-Signature`) compared via `hash_equals()` (constant-time). Legacy `Authorization` fallback.
  - Replay/duplicate: `ShippingWebhookEvent` dedup on `delivery_id`; already-processed events acknowledged without reprocessing; unauthorized callers cannot poison a delivery ID (signature verified before dedup short-circuit).
  - Error handling: provider auth failures → 401; API errors logged with redacted body; processing failures → 500 so Biteship retries.
  - Mock provider (`app/Services/Shipping/MockShippingProvider.php`) env-gated: `if (! app()->environment(['local', 'testing']))` returns empty — never used in production.
- **Remediation:** Configure real Biteship webhook signature secret; verify merchant origin (both branches) in Biteship dashboard before enabling live shipping.
- **Residual risk:** External provider verification pending.

### SEC-004 — Low — Local APP_DEBUG / production config (OPERATIONAL)

- **Impact:** `APP_DEBUG=true` exposes stack traces if deployed unchanged to production.
- **Root cause:** Local development default in `.env` (`APP_ENV=local`, `APP_DEBUG=true`).
- **Status:** Local is correct; production checklist must set `APP_DEBUG=false` and `APP_ENV=production`.
- **Remediation:** Verify before deployment. `DOIT_ENABLED`, `PAYMENT_MOCK_ENABLED`, `SHIPPING_PROVIDER` have safe production defaults in `config/` and `.env.example`.
- **Residual risk:** Operational — deployment configuration responsibility.

### SEC-005 — Info — Auth error messages (VERIFIED SAFE)

- **Finding:** Login failure must not disclose whether an email is registered.
- **Verification:** `AdminLoginBranchFieldTest::test_invalid_credentials_do_not_disclose_email_existence` confirms both a wrong-password attempt on a real account and a non-existent email produce identical generic error messages (`Email atau kata sandi tidak sesuai.`).
- **Status:** PASS.

---

## 3. Control Matrix

| Control | Status | Evidence |
|---|---|---|
| Admin authentication | PASS | `Admin\AuthController` — `Auth::attempt()` strips UI-only `branch` field; rate limiting 5 attempts; generic error message |
| Customer authentication | PASS | Customer guard, login/session tests (`CustomerAuthenticationTest`) |
| Customer email verification | PASS | `EnsureVerifiedCustomer`, verification tests (`CustomerEmailVerificationTest`) |
| Admin authorization | PASS | `isSuperAdmin()`, `belongsToBranch()`, `canManageBranchScoped()`; role/ability middleware (`AdminAccessTest`) |
| Branch isolation | PASS | `BranchIsolationTest`, `User::branchScopeId()`, `Product::scopeForBranch()` |
| IDOR protection | PASS | Ownership checks on orders/addresses/payments/membership proofs (`MembershipRegistrationFormTest::test_payment_proof_access_enforces_ownership_and_admin_permission`) |
| CSRF | PASS | Web middleware on forms; webhook routes exempted + signature-verified (`WebhookCsrfExemptionTest`) |
| Rate limiting | PASS | Admin login 5/60s (`AdminAccessTest::test_login_is_rate_limited_after_five_failures`) |
| Server-side price calculation | PASS | `CheckoutService` recomputes totals; client totals ignored (`CheckoutFlowTest`) |
| Inventory concurrency | PASS | `InventoryService::deductForPaidOrder` uses `lockForUpdate`; idempotent |
| Payment tampering | PASS | Amount contract test; webhook amount mismatch rejected; client can't alter price |
| Webhook spoofing | PASS | HMAC signature + timestamp tolerance (DOIT); `hash_equals` header check (Biteship) |
| Webhook replay | PASS | Timestamp tolerance + delivery/event ID dedup |
| Duplicate transaction | PASS | Idempotency on provider event ID + paid-state guard |
| Branch ID tampering | PASS | Branch-scoped queries everywhere; admin branch pinned to account |
| Customer ownership | PASS | Policies/ownership checks on orders/addresses/proofs |
| Admin privilege escalation | PASS | Role abilities; `canManage()`; role tests (`AdminRegressionTest`) |
| Sensitive logging | PASS | Webhook payload keys redacted (`PaymentService`); passwords never logged |
| File upload | PASS | Payment proof validated (image type, size); stored on private disk; served via authorized controller |
| Path traversal | PASS | Media route uses constrained params; storage paths validated |
| XSS / output escaping | PASS | Blade `{{ }}`; no raw output in audited views |
| Security headers | PASS | `X-Content-Type-Options: nosniff` verified on proof responses; middleware stack reviewed |
| Input validation | PASS | Form requests/validation rules on all write endpoints |
| Dependency audit | PASS | `composer audit` 0 vulns; `npm audit` 0 vulns |

---

## 4. Files Changed in This Recovery (Security Impact)

| File | Security impact |
|---|---|
| `app/Http/Controllers/Admin/AuthController.php` | **Positive:** removed the `branch` column-leak from `Auth::attempt()`; branch validation still enforced post-auth against `users.branch_id`. No auth bypass introduced. |
| `app/Models/ProductVariant.php` | Neutral: added missing `Builder` import (fixed `TypeError`). No logic change. |
| `tests/Feature/MembershipRegistrationFormTest.php` | Neutral: test assertion escaping fix only. |
| `tests/Feature/AdminLoginBranchFieldTest.php` | New regression coverage. |
| `tests/Feature/HomepageSoftDeletesRegressionTest.php` | New regression coverage. |
| `database/migrations/2026_12_30_000003_...` (applied) | Additive nullable columns only; no destructive change. |

---

## 5. Retest Evidence

```
vendor/bin/phpunit             → OK (561 tests, 545,131 assertions)
vendor/bin/phpunit --filter "SecurityAuditTest|SecurityBoundaryTest" → OK
composer audit                 → No security vulnerability advisories found
npm audit                      → found 0 vulnerabilities
```

Security-relevant test files all green:
- `SecurityAuditTest.php`
- `SecurityBoundaryTest.php`
- `AdminAccessTest.php`
- `AdminLoginBranchFieldTest.php` (new)
- `PaymentWebhookSignatureTest.php`
- `PaymentAmountContractTest.php`
- `PaymentWebhookReconciliationTest.php`
- `BranchIsolationTest.php`
- `MembershipRegistrationFormTest.php`
- `WebhookCsrfExemptionTest.php`

---

## 6. Residual Risk Statement

**No critical or high code-level vulnerabilities remain open.** The two critical functional failures (homepage 500, admin login 500) are fixed and verified by automated tests. The following remain **known and documented**:

1. **DOIT live verification** — blocked on external merchant sandbox credentials; do not enable `DOIT_ENABLED=true` in production without sandbox validation.
2. **Biteship live verification** — blocked on approved merchant account and configured webhook signature secret.
3. **Production configuration** — `APP_DEBUG=false` and proper `lerd`/VPS nginx/TLS setup must be applied at deploy time.
4. **Dependency freshness** — current audit clean, but ongoing monitoring recommended.

This audit does **not** claim the system is completely free of all possible vulnerabilities. It documents tested controls, verified fixes, and explicit residual risks based on actual evidence.
