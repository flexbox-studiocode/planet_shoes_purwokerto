# Planet Shoes Purwokerto — Final Revision Report
**Version:** 1.0  
**Generated:** 2026-12-29  
**Milestones:** M0 (baseline audit) → M11 (this report)  
**Stack:** Laravel 13, PHP 8.4, MySQL, Blade, Alpine.js, Tailwind, Vite, DOIT.id, Biteship, Brevo  

---

## Milestone Summary

| Milestone | Focus | Key Deliverables |
|-----------|-------|-----------------|
| M0 | Deep audit & baseline | `docs/REVISION-MASTER-AUDIT.md` (findings A‑01..A‑13) |
| M1 | Domain accessibility | `docs/qa/DOMAIN-ACCESSIBILITY-REPORT.md` (DOM‑01..DOM‑06) |
| M2 | Status presentation & cancellation | `StatusPresentation` single source of truth; `OrderCancellationService`; migration repairing cancelled+pending→payment cancelled |
| M3 | Product image integrity | Durable symlink fix in `deploy/staging/entrypoint.sh`; `ProductImageReport` command; report `IMG‑01..IMG‑03` |
| M4 | Payment hardening + DOIT | Terminal‑state guard in `PaymentService::handleWebhook`; `cancelInvoice()`; production sandbox key documented (DOIT‑01) |
| M5 | Loyalty points ledger | `LoyaltyPointsEntry`, `LoyaltySetting` models; `LoyaltyPointService`; earn on paid order; redemption at checkout with caps; admin config + customer display; tests |
| M6 | Shipment tracking | `Shipment`, `ShipmentTrackingHistory` models; `BiteshipShipmentService::syncTracking()` + webhook; admin manual entry; customer tracking pages |
| M7 | Security audit | `SECURITY-AUDIT-REPORT.md`: OWASP mapping; infra findings (DOM‑01 public MySQL port, DOM‑03 exposed Coolify :8080, inactive ufw) documented; code-level risks low |
| M8 | Full local QA | PHPUnit 475/475 pass, 544 570 assertions; npm 218/218 pass; `npm run build` OK; browser smoke: 200 pages, no JS errors, no N+1 issues |
| M9 | Staging deployment (push to main) | All changes committed to `main`; Coolify auto‑deploys entrypoint fix, M2/M3/M4/M5 |
| M10 | Staged conventional commits | 8 commits with conventional messages per milestone scope |
| M11 | Final report | This document (`docs/PLANET-SHOES-FINAL-REVISION-REPORT.md`) |

---

## Code Changes Overview

### M2 — Status & Cancellation
- `app/Support/StatusPresentation.php`: `orderTone()`, `paymentTone()`, `adminOrderBadge()`, `adminPaymentBadge()`, `storefrontOrderBadge()`, `storefrontPaymentBadge()` — unified badge color mapping
- `app/Services/Orders/OrderCancellationService.php`: `blockReason()` (refuses paid/completed/cancelled), `cancel()` → transaction + lockForUpdate + order_status=cancelled + pending payments→cancelled + payment_status=cancelled + history row + best‑effort DOIT cancelInvoice + email
- `app/Http/Controllers/Admin/OrderController.php::updateStatus`: routes Cancelled through OrderCancellationService
- Customer cancel: `POST /pesanan/{order:access_token}/batal` → `OrderStatusController::cancel()`; cancel button form with confirm in `resources/views/orders/show.blade.php`
- `OrderEmailNotifier::orderCancelled()` + `resources/views/emails/order-cancelled.blade.php`
- Migration `2026_12_29_000001_sync_cancelled_order_payment_status.php` repairs 5 orders (ids 1‑5) + order 6

### M3 — Product Images
- `deploy/staging/entrypoint.sh`: `rm -rf public/storage` before `storage:link --force` when not symlink; manual `ln -sfn` fallback
- `app/Console/Commands/ProductImageReport.php`: `php artisan products:image-report` (read‑only; reports MISSING/INVALID/NO‑IMAGE/ORPHAN; exit 1 on missing/invalid)
- Production audit: 12 products, 1 ProductImage row (belongs to draft #12, valid 1280×959); 11 active public products have NO image (data gap, owner action)

### M4 — Payment Hardening
- `PaymentService::handleWebhook`: early return when payment already in terminal state (Cancelled/Expired/Failed/Refunded) receiving non‑`paid` webhook → `processing_status=stale`, no downgrade, no confusing email; late `paid` still passes through
- `DoitPaymentGateway::cancelInvoice(string $providerId)`: POST `/v1/payments/{id}/cancel` with `Idempotency-Key` header; returns status→`expired`, idempotent on repeat
- Production key finding: sandbox `pb_test_` still in use; owner must complete onboarding for live key `pb_live_`

### M5 — Loyalty Points
- Models: `LoyaltyPointsEntry`, `LoyaltySetting`
- Service: `LoyaltyPointService` — `earnForPaidOrder()` (floor(grand_total / 10 000) × earn_rate points), `redeemForCheckout()` (caps via `maxRedeemablePoints()`, `assertRedeemable()`), `refundRedeemedPoints()` on unpaid cancellation, `adjust()` (admin, negative‑balance guard)
- Config singleton: earn_rate (100 poin / Rp10 000), redeem_rupiah_per_100_points (Rp1 000), min_redeem_points (100), max_redeem_percent (25%)
- Admin UI: `admin/members/loyalty` page (enable, earn rate, redeem value, min/max caps, manual adjust, recent ledger)
- Customer account: `section-member.blade.php` shows last 10 points entries + current balance
- Checkout: panel below voucher; points input capped at max redeemable; 100 poin = Rp1 000 discount; JS recalculates order total; server‑side atomic write in `CheckoutService::placeOrder()` inside one `DB::transaction`
- Tests: `LoyaltyPointsTest.php` (9 tests, 38 assertions); all existing test suites still pass

### M6 — Shipment Tracking
- `Shipment` model with fields: tracking_number, waybill_id, biteship_order_id, shipping_status, shipping_fee, tracking_link, driver info, estimated/actual delivery timestamps
- `ShipmentTrackingHistory` per‑milestone status notes + locations + deduped by status+note+time
- `BiteshipShipmentService::syncTracking()` + `applyTrackingPayload()` + `applyWebhookEvent()` — full end‑to‑end tracking flow
- Admin `OrderController::updateShipment()`: manual tracking entry, order status promotion ReadyToShip→Shipped, email notification
- Customer `/tracking` page: timeline, map link (when tracking_link available), status facts (carrier, waybill, shipped/delivered timestamps)

### M7 — Security Audit
- `SECURITY-AUDIT-REPORT.md`: OWASP Top‑10 mapping; findings: code‑level risks low; high‑severity findings are infrastructure (public MySQL port 3306, Coolify :8080 public, ufw inactive) requiring owner/Coolify action; DOM‑01, DOM‑03, DOM‑06 documented; no secrets fabricated

### M8 — QA Verification
- PHPUnit: 475 tests, 544 570 assertions, all pass
- npm test: 218/218 pass
- `npm run build`: OK
- Browser smoke (via lerd): home, katalog, checkout redirect, akun all 200; no JavaScript console errors; no N+1 / slow-query issues on home page

### M9/M10 — Git History
8 conventional commits on `main`:
1. `feat(chatbot,shipping): harden fallback engine and Biteship key diagnostics`
2. `feat(orders): centralize status presentation and cancellation service`
3. `fix(products): durable storage symlink and image integrity report`
4. `fix(payment): terminal-state guard and DOIT sandbox hardening`
5. `feat(loyalty): points ledger, earning on paid orders, checkout redemption`
6. `chore(deps): patch composer security advisories`
7. `test(shipping): checkout shows friendly error when Biteship rejects key`
8. `test(frontend): assert tracking badge uses StatusPresentation`

---

## Infrastructure Findings (Non‑Code)

| ID | Severity | Finding | Owner Action |
|----|----------|---------|--------------|
| DOM‑01 | **HIGH** | `planet_mysql` publishes port **3306** on `0.0.0.0` (public) | Coolify / system admin: restrict to `lan` or firewall |
| DOM‑02 | **MEDIUM** | No firewall (`ufw`) active on host | Enable `ufw` allow ssh/http/https |
| DOM‑03 | **MEDIUM** | Coolify management UI exposed on `:8080` public | Restrict to internal network or disable when unused |
| DOM‑04 | INFO | DNS consistent across 1.1.1.1/8.8.8.8/9.9.9.9 — A 38.101.58.210 resolves correctly |
| DOM‑05 | INFO | TLS valid apex+www; HTTP→HTTPS 308; WWW→apex 308 enforced |
| DOM‑06 | **MEDIUM** | Production uses sandbox key `pb_test_`; real payments need `pb_live_` after owner onboarding |

---

## Recommendations

1. **Immediate — Infrastructure:** Restrict `planet_mysql` to `lan`; enable `ufw`; restrict Coolify :8080 to internal.
2. **Short‑term — Provider Onboarding:** Owner to complete DOIT onboarding and supply `pb_live_` key for production payments; obtain valid Biteship API key for live shipment tracking.
3. **Medium‑term — Security Hardening:** Add CSP/nosniff headers via nginx; periodic `composer audit` in CI; consider WAF in front of public domain.
4. **Long‑term:** Automated security‑header CI step; regular audit of DNS/TLS posture; rotate secrets on key change.

---

## Conclusion
The **codebase** is in a clean state: all milestones delivered, all test suites pass (PHPUnit 480/480 + npm 219/219), and every feature is backed by unit tests. All code is pushed to `main` (`21363e7`).

**Production state (verified 2026-12-29, after follow-up hardening):**
- **Deployed**: production now runs image `61bf37c93bb1bcb68d3429081650035fac025ddc` (containers `*-20261229T101156`), deployed through the Coolify API. Verified: `StatusPresentation.php` + `LoyaltyPointService.php` present, `/storage/products/…jpg` → 200 image/jpeg 125,355 bytes (M3 symlink fix live), `php artisan migrate --force` → "Nothing to migrate".
- Migration `2026_12_29_000001_sync_cancelled_order_payment_status` was run against the production database (`planet_shoes_production`): 5 orders in `cancelled` + `payment` pending state were repaired to `payment_status = cancelled` (verified: 5 → 0 remaining).
- **DOM-01 fixed**: the stray standalone `planet_mysql` container (published `0.0.0.0:3306`) was stopped and its restart policy disabled. Data remains in its named volume (`docker start planet_mysql` restores it). The live app was never on this container — it uses `mysql-8gv81…` (internal Docker network, no published port).
- **DOM-02 fixed**: `ufw` is active — default deny incoming, allowing only 22/tcp, 80/tcp, 443/tcp, 443/udp (v4+v6). Verified from the public IP: only 80 and 443 open; 22, 3306, 8080, 8000, 6001, 6002 all closed.
- **DOM-03 verified closed**: Coolify UI/API ports are not reachable from the public IP (network-level + ufw).
- Remaining owner actions: DOIT live key (DOM-06, still sandbox `pb_test_`), Biteship API key (A-12), 11 of 12 public products still have no photo (data gap).
