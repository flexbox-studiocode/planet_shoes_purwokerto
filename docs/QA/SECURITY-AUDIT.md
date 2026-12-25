# Security Audit — Planet Shoes Purwokerto

**Date:** 2026-12-26
**Scope:** Laravel application, routes, authentication, checkout, payment, uploads, dependencies
**Method:** Source review, PHPUnit security tests, Laravel route inventory, dependency audit

## Status

| Area | Status | Evidence |
|---|---|---|
| Admin authentication | PASSED | `EnsureAdmin`, `AdminAccessTest`, rate-limit tests |
| Customer authentication | PASSED | Customer guard, login/session tests |
| Customer email verification | PASSED | `EnsureVerifiedCustomer`, verification tests |
| Admin authorization | PASSED | Role/ability middleware and `SecurityAuditTest` |
| CSRF | PASSED | Web middleware; webhook route explicitly exempted and signature verified |
| IDOR protection | PASSED | Ownership checks/policies in customer order/address/payment paths |
| Server-side prices | PASSED | `CheckoutService` recomputes cart totals; client totals ignored |
| Inventory locking | PASSED | `InventoryService::deductForPaidOrder` uses `lockForUpdate` |
| Duplicate webhook | PASSED | Provider event id deduplication + paid-state idempotency |
| Webhook signature | PASSED | HMAC SHA-256, timestamp tolerance, replay window |
| Upload authorization | PASSED | Payment proof stored on private disk and served through authorized controller |
| Output escaping | PASSED | Blade escaped output; no unsafe raw output found in audited paths |
| Secret handling | PASSED | `.env` ignored; provider secrets server-side; webhook payload redaction |
| Dependency audit | BLOCKED | `league/commonmark` medium advisory; update required |
| Production configuration | BLOCKED | Live DOIT credentials/docs unavailable; local `APP_DEBUG` enabled by design |

## Findings

### SEC-001 — Medium — Dependency advisory

- Package: `league/commonmark`
- Advisory: `PKSA-pfdn-kcbw-n4m7` / `GHSA-3jp3-hwvj-8g9p`
- Affected: `>=2.6.0,<2.11.1`
- Impact: memory exhaustion from crafted Markdown input under 128M limit
- Current status: **OPEN**
- Fix: run `composer update league/commonmark --with-dependencies`, inspect lockfile, run full test suite, then commit

### SEC-002 — Blocked — DOIT production verification

- Source code has amount matching, signature verification, timestamp tolerance, event idempotency, reference lookup, and stale-status protection.
- Live verification cannot pass without official merchant sandbox credentials and current API/webhook documentation.
- Do not enable `DOIT_ENABLED=true` in production until sandbox test proves payload amount and webhook contract.

### SEC-003 — Blocked — Shipping provider

- Biteship adapter exists; production provider credentials/origin/courier approval not available.
- Current mock provider is test-only and must remain disabled in production.

### SEC-004 — Operational — Production debug/config

- Local `APP_DEBUG=true` is expected for development.
- Production deployment must enforce `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, secure cookies, valid `APP_KEY`, and secret injection outside Git.

## Verified Controls

- Payment amount originates from persisted `Payment.amount`, which originates from persisted `Order.grand_total`.
- DOIT payload converts stored decimal rupiah to whole rupiah using `Money::toCents` and `intdiv(..., 100)`.
- Webhook amount compares integer cents against persisted payment amount before paid transition.
- Paid payment cannot transition back to pending/failed.
- Repeated paid webhook cannot deduct inventory twice.
- Cart selected item IDs are resolved against current cart ownership.
- Checkout uses database transaction and cart row lock.

## Residual Risks

1. No stock reservation at checkout; oversell remains possible before payment succeeds. Business policy required.
2. External payment/shipping integrations remain unverified without credentials.
3. Full browser E2E on DB-backed flows still requires controlled test session and seeded data.

## Required Release Gates

1. Resolve `league/commonmark` advisory.
2. Run full PHPUnit + npm + build + browser E2E.
3. Verify DOIT sandbox with official docs and credentials.
4. Set production hardening values and inspect deployment secrets.
5. Confirm reservation, expiry, refund, branch, and shipping business policies.
