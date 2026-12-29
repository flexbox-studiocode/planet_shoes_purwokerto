# DOIT.id SANDBOX INTEGRATION REPORT — Milestone 4

**Date:** 2026-12-29
**Environment:** production container (planetshoes.id), API key prefix `pb_test_` (sandbox)
**API base:** `https://api.doit.id`

---

## 1. Connection Health (live from production)

```
GET /v1/status  → ok=true, environment=test
GET /v1/methods → 9 methods, 1 QRIS rail + 8 Virtual Account rails
```

Health check result (as surfaced in the CMS):
`state=connected_sandbox`, `environment=test`, `rails_ok=true`.

| Method code | Label | fee_flat | fee_pct | fee_payer |
|---|---|---|---|---|
| `qris` | QRIS | 0 | 0.7% | merchant |
| `va_bmri` | Mandiri Virtual Account | 4.000 | 0 | customer |
| `va_bnia` | BNI Virtual Account | 3.000 | 0 | customer |
| `va_brin` | BRI Virtual Account (BRIVA) | 3.000 | 0 | customer |
| `va_cimb` | CIMB Niaga Virtual Account | 3.000 | 0 | customer |
| `va_permata` | Permata Virtual Account | 3.000 | 0 | customer |
| `va_maybank` | Maybank Virtual Account | 3.000 | 0 | customer |
| `va_danamon` | Danamon Virtual Account | 3.000 | 0 | customer |
| `va_bsyi` | BSI Virtual Account | 4.000 | 0 | customer |

`PaymentService::availableMethods()` guarantees the app method key is
`doit_va_<bank>` (e.g. `doit_va_bnia`) — matches the `bank` field exactly.

## 2. End-to-End Sandbox Payment (success)

Created a throwaway QRIS payment via `DoitPaymentGateway::create()` in the
production container (no DB row persisted, sandbox only):

```
POST /v1/payments  rail=qris  amount=150000  Idempotency-Key=payment-999999
→ provider_reference: PS-SANDBOX-08D04DC6-999999
→ doit_payment_id:    pay_tRq7RGZPvFdIYSAM
→ hosted_url:         https://pay.doit.id/p/pay_tRq7RGZPvFdIYSAM
→ qr_content:         MOCKPAYBRIDGE QR (sandbox)
→ total_amount:       150000
→ expires_at:         2026-12-29T09:52:37Z

GET /v1/payments/pay_tRq7RGZPvFdIYSAM
→ status=pending, amount=150000 (Rp, → 15000000 cents)
```

VA rail also verified (`doit_va_bnia`):

```
POST /v1/payments  rail=va  va_bank=bnia  amount=75000
→ id=pay_pm_yLMv5QeP7kTVx
→ va_number=88881148093744   va_bank=bnia   total_amount=75000
GET  → status=pending
```

**Amount contract:** DOIT takes integer rupiah (`intdiv(cents,100)`); the
app stores cents (×100). Round-trip verified for both rails.

## 3. Invoice Cancellation (new `cancelInvoice`)

`POST /v1/payments/{id}/cancel` — verified against sandbox:

```
cancel status=200  → {"id":"pay_Y5vc2sBUyMxPPUsY","status":"expired", ...}
repeat cancel status=200 (idempotent, same body)
```

DOIT maps its cancel endpoint to **`status: expired`** (not `cancelled`). This
is why the new M2 cancellation flow must guard against the subsequent
`payment.expired` webhook (see §5).

## 4. Webhook Contract Verified (code review + tests)

| Property | Behaviour |
|---|---|
| Header | `PayBridge-Signature: t=<unix>,v1=<hex>` |
| Signature | `HMAC-SHA256(secret, "<t>.<raw body>")` |
| Replay window | `DOIT_WEBHOOK_TOLERANCE` (300s default) |
| Unsigned request to `/webhooks/payment/doit` | **400** (verified live) |
| event types handled | `payment.paid/expired/failed/refunded`, `webhook.test`, `payment.proof_uploaded`, `refund.*` (acked, no state) |
| `flags` propagated | `bayar_telat` (late paid), `bayar_ganda` (double paid) |
| late `paid` for cancelled order | records payment as Paid + `late_paid=true`, never resurrects order |

## 5. Bug Found & Fixed — `payment.expired` after local cancel (M2/M4 boundary)

**Before:** admin/customer cancels an order → payment locally `cancelled`.
DOIT's cancel endpoint triggers a `payment.expired` webhook (`status=expired`).
`PaymentService::handleWebhook` then downgraded the payment to `expired` and
emailed the customer "Pembayaran kedaluwarsa" — confusing, since they chose
the cancellation.

**Fix** (`app/Services/Payment/PaymentService.php`): a payment already in a
terminal state (`Cancelled` / `Expired` / `Failed` / `Refunded`) that receives
a non-`paid` webhook is recorded as `processing_status = stale` and returns
early. A late `paid` still goes through the late-paid path.

**Regression test:** `tests/Feature/OrderCancellationAfterWebhookTest.php`.

## 6. Findings / Account Status

| ID | Severity | Finding |
|---|---|---|
| DOIT-01 | **HIGH** | Production still uses the **sandbox** key (`pb_test_…`) with `DOIT_ENABLED=true`. Real customer payments CANNOT be collected until the owner completes DOIT onboarding and provides a `pb_live_` key. Until then production payment is sandbox/simulated only. This is an owner/account action — no code change can fix it. |
| DOIT-02 | MEDIUM | VA rails add a customer-paid fee (Rp3.000–4.000). `total_amount` returned by DOIT = amount + fee. The webhook compares against `amount` (not `total_amount`) so payment detection is correct, but the storefront should show the customer the fee-inclusive total before confirming. Tracked for the UI follow-up. |
| DOIT-03 | INFO | `cancelInvoice` verified idempotent; DOIT maps cancel → `expired`. Handled by the new terminal-state guard. |
| DOIT-04 | LOW | No live-mode smoke test possible without a `pb_live_` key (blocked by DOIT-01). |

## 7. Acceptance Criteria

| Criterion | Status |
|---|---|
| Sandbox credentials valid | ✅ `connected_sandbox` |
| Create QRIS payment (sandbox) | ✅ end-to-end |
| Create VA payment (sandbox) | ✅ end-to-end |
| Retrieve payment status | ✅ pending → (paid simulated in portal) |
| Cancel invoice | ✅ idempotent, returns expired |
| Webhook signature verifies | ✅ unit tests (valid/invalid/expired t) |
| Unsigned webhook rejected | ✅ 400 live |
| Amount unit correct (integer rupiah) | ✅ round-trip verified |
| Late paid for cancelled order safe | ✅ test + guard |
| **Live key available (DOIT-01)** | ❌ **blocked — owner action** |
