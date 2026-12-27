# Planet Shoes Payment, Complaint & Chatbot Fix

## 1. Payment Gateway Configuration

- **Removed `DOIT_MERCHANT_ID`** from `config/payment.php`: DOIT.id does not use merchant_id concept; presence of this field was causing CMS to always show "Belum terhubung".
- Gateway now checks only: `enabled`, `api_key`, `base_url` for configuration status.
- Webhook secret is validated via `hasWebhookSecret()` method.

## 2. DoitPaymentGateway — Health Probe & Status Endpoint

- Added `environmentFromKey()` static method: maps `pb_test_` → sandbox, `pb_live_` → live.
- `isConfigured()`: requires only `enabled`, `api_key`, `base_url`.
- `hasWebhookSecret()`: checks webhook secret presence.
- `healthCheck()`: runs safe probe `GET /v1/status` + `GET /v1/methods`; never creates a payment; returns 7-state status for CMS: `not_configured`, `config_incomplete`, `connection_failed`, `ready_to_test`, `connected_sandbox`, `connected_live`, plus safe errors.
- Environment info stored, last-check timestamp cached 10 minutes.

## 3. Webhook Event Handling

- `webhook.test` → acknowledged 2xx, recorded, ignored (no payment state change).
- `payment.proof_uploaded` → acknowledged 2xx, recorded only, status unchanged.
- `refund.succeeded` / other refund events → ignored.
- Payment status events (`payment.paid`, `payment.expired`, `payment.failed`) → mapped to PaymentStatus enum; cancelled order late-paid records truth but never resurrects order.
- Idempotency key `payment-{payment_id}` prevents duplicate processing.

## 4. PaymentService — Stale Pending Management

- `start()` method: stale pending attempts (expires_at in past) are marked expired on retry; only fresh pending attempts are reused.
- Expired → Paid late path: webhook `paid` for a `cancelled` order records `late_paid` flag on payment metadata but never auto-fulfils or resurrects the order.
- Reconcile marks `expires_at` from provider data and mirrors webhook behaviour for terminal states (failed/expired) while respecting other active pending attempts.

## 5. Payment Reconciliation

- `retrieve()`: GET `/v1/payments/{id}` → returns provider status, amount, hosted_url (allowlisted hosts only: `pay.doit.id`, `doit.id`).
- `reconcile()`: calls gateway retrieve; updates payment status + `expires_at`; marks order paid only if provider confirms paid and order not cancelled; if another live pending attempt exists, order stays in its previous state.
- Amount mismatch never marks paid — logs warning, returns `updated: false`.
- Late-paid cancellations logged with `late_paid_flags` metadata.

## 6. CMS Integrations Page — 7 Status States

- CMS now shows **7 accurate integration states**:
  1. `not_configured` — kredensial belum lengkap.
  2. `config_incomplete` — prefix API key tidak dikenali.
  3. `ready_to_test` — kredensial lengkap, belum menjalankan Tes Koneksi.
  4. `connected_sandbox` — terkoneksi sandbox, method aktif.
  5. `connected_live` — terkoneksi production.
  6. `connection_failed` — tidak bisa terhubung ke API; message detail.
  7. (fallback) `Belum dikonfigurasi` — jika configured tapi health check gagal.
- CMS fields: provider name, lingkungan, konfigurasi kredensial, webhook secret availability, last-check time (ISO format).
- "Tes Koneksi" button → `POST /settings/integrations/doit/test` → runs healthCheck with refresh=true → shows success/error banner.
- "Verifikasi Konfigurasi Webhook" button → `POST /settings/integrations/doit/webhook` → confirms webhook secret present, shows URL that should be set in DOIT portal: `{{ route('webhooks.payment', ['provider' => 'doit'] ) }}`.
- Kredensial tidak pernah ditampilkan di UI; diambil dari environment server (Coolify).

## 7. Order Status Page — Expired Payment Detection

- Orders with expired pending payment attempts show "Kedaluwarsa" badge.
- "Buat pembayaran baru" link visible when no valid active payment.
- `chooseMethod` condition updated: allows retry when status is Failed or expired and order not cancelled.

## 8. Payment Display — Hosted URL Safety

- Only `HTTPS hosted_url` on approved hosts (`pay.doit.id`, `doit.id`) is shown to customers; any other value is silently rejected and logged.
- QRIS/qr_content shown if present; otherwise generic "Lanjutkan pembayaran" instruction.

## 9. Customer Complaint System — Database-Backed

- Three new tables: `complaints`, `complaint_messages`, `complaint_attachments`.
- Ticket number format: `PS-CS-YYYYMMDD-XXXXX` (generated via `Complaint::generateTicketNumber()`).
- Customer auth required; order ownership validated when referencing an order.
- Attachments stored privately on `local` disk (`storage/app/private`), never public.
- MIME validation: only `image/jpeg`, `image/png`, `image/webp`, `application/pdf` accepted; max 5 MB; max 3 attachments per ticket.
- Admin full management: search, filters (status, priority, category, assigned), pagination (15/page), reply, internal notes, status/priority/assignee changes.
- Internal notes (`is_internal_note=true`) hidden from customers; never trigger customer email.
- Notifications via existing `BrevoMailService::queue` (run after commit, non-blocking).
- Email templates: `complaint-update.blade.php` for customer receipt + admin reply.

## 10. Customer Complaint Endpoints

- `GET /pengaduan` (customer profile section) → renders server‑backed ticket list + create form.
- `POST /pengaduan` → creates ticket, generates ticket number, stores attachments, sends email notification.
- `GET /pengaduan/{complaint}` → returns ticket detail with message thread and attachments.
- `POST /pengaduan/{complaint}/balas` → customer reply; ticket reopened if status `waiting_customer`; attachment support.
- `GET /pengaduan/{complaint}/lampiran/{attachment}` → authenticated download of private attachment; other customers get 404.
- Rate limiting: `throttle:10,1` on create; `throttle:20,1` on reply.

## 11. Admin Complaint Management

- `GET admin/complaints` → list with search (`q`), filters (status, priority, category, assigned), pagination 20/page.
- `GET admin/complaints/{complaint}` → editor view: full conversation thread, internal notes styled distinctly, reply form (internal / public toggle), status/priority/assignee form, attachments list with download.
- `POST admin/complaints/{complaint}/reply` → admin reply or internal note; status update optional; attachments support; non‑internal replies trigger customer email via Brevo.
- `POST admin/complaints/{complaint}/update` → bulk update status, priority, assignee.
- `GET admin/complaints/{complaint}/lampiran/{attachment}` → admin/download attachment.
- Admin ability: `admin:manage-support` required.

## 12. Chatbot — Duplicate User Message Fix

- `ChatbotService::baseMessages()` now drops the last user message from history before appending the current one, preventing duplication since `ChatbotController::message` saves the user message **before** calling `ChatbotService::reply`.
- Distinct messages:
  - Provider‑failure → `serviceUnavailableMessage`: "Asisten AI Planet Shoes sedang tidak dapat dihubungi. Silakan coba beberapa saat lagi atau hubungi customer service melalui WhatsApp 0898 1103 354."
  - Data‑not‑found → `NOT_FOUND_ANSWER`: "Saya belum menemukan produk tersebut di katalog Planet Shoes."
  - Unavailable → `UNAVAILABLE_ANSWER`: "Saat ini informasi tersebut belum tersedia dalam sistem Planet Shoes. Silakan hubungi customer service."
- System prompt strengthened: model **must** call `search_products` for product‑related questions; answering "belum tersedia" without tool call is prohibited.
- `looksLikeCatalogQuestion()` heuristic nudges model to call a tool first for catalog‑related queries (price, stock, category, brand, etc.).

## 13. Chatbot — Provider Failure vs Not Found

- When **no provider is configured**: returns distinct message "Asisten AI Planet Shoes belum diaktifkan oleh admin..."
- When **all providers fail** (timeout/401/429): returns `serviceUnavailableMessage` — explicitly different from "data not found" to avoid the misleading "Saat ini informasi tersebut belum tersedia..." replies that were the root cause of the original complaint.
- `fallbackMessage` now only used when a fallback_message is configured in settings; otherwise returns `UNAVAILABLE_ANSWER`.

## 14. Chatbot — No-Tool Fallback for Catalog Questions

- If user message looks like a catalog question (`looksLikeCatalogQuestion`), a system nudge is prepended forcing tool usage: `{"tool": "search_products", ...}`. Model must call a tool before answering; cannot reply "belum tersedia" without first fetching data.

## 15. Chatbot — Guest / Unauthenticated Restrictions

- Guest users can only access non-order tools: `search_products` (no‑filter listing), `get_categories`, `get_brands`, `get_active_promotions`, `get_shipping_information`, `get_payment_information`.
- `get_customer_order_status` **removed** from guest registry — guest cannot see another customer's order details.
- All tool results scoped to public products only; no order data exposed.

## 16. Chatbot — Search Products No‑Filter Listing

- `search_products()` with `null` query returns up to `$limit` (default 5) newest active public products — useful for "show me products" / browsing queries.
- Query, category filter, brand filter, and limit (max 10) all supported.
- Returns `status: 'ok'` with product cards including name, price, stock, image, brand, category; or `status: 'not_found'` when no matches.

## 17. Attachment Security, MIME Validation & Rate Limiting

- Attachments on complaints stored on private disk `local`; never on public disk.
- Download endpoints (`complaints.attachment`) verify ownership: only the ticket owner (or admin with proper ability) can download.
- SVG/HTML/ML content types rejected at server side; only `image/jpeg`, `image/png`, `image/webp`, `application/pdf` accepted.
- Client‑side validation mirrors server checks; filename displayed safely via DOM APIs (no `innerHTML`).


- Customer complaint create: `throttle:10,1` (10 attempts per minute).
- Customer complaint reply: `throttle:20,1`.
- Chatbot message: `throttle:20,1` per session key (customer ID or IP).
- Admin complaint actions: bounded by existing admin middleware; no extra rate limit.

## 18. Regression Testing

- `php artisan test` → all 382 tests pass.
- `php vendor/bin/pint --test` → code style passes on all modified files.
- `npm test` → 187 frontend tests pass.
- `npm run build` → successful Vite build; `account-hub.js` and all Blade views compiled.
- `php artisan test` includes:
  - Payment webhook/event dedup / expired late‑paid / amount mismatch / reconcile.
  - Complaint flow: ownership, attachment MIME validation, admin reply/internal note hiding, status/priority/assignee update, closed‑ticket reply rejection.
  - Chatbot: duplicate‑message fix, provider‑failure vs not‑found distinction, catalog nudge, guest restrictions, no‑filter listing.

## 19. Deployment & Migration Notes

- **Migrations are additive only**: `2026_12_27_000002_create_complaint_tables.php` creates three new tables; `down()` drops them in reverse order. No destructive changes to existing data.
- Run `php artisan migrate` (or `DB_DATABASE=planet_shoes_testing php artisan migrate --force`) to apply new tables.
- No data loss; existing tickets, payments, and chat logs untouched.
- ChatbotSetting entries may already exist; new `fallback_message` field can be set via tinker or admin UI if desired.
- Payment gateway changes are backward compatible: existing payments and webhooks continue to work; only new health‑check and status‑state logic added.

## 20. Pending Dependencies, Credentials & Secrets

- **Sandbox DOIT API key** (`pb_test_` prefix) for real connectivity testing — validity unverified in local .env.
- **Webhook URL registration** in DOIT Developer Portal: must point to `{{ route('webhooks.payment', ['provider' => 'doit'] ) }}` for events to be received.
- **`DOIT_MERCHANT_ID` removal** from config — already done; ensure no other code path references it.
- **Coolify environment variables**: `DOIT_API_KEY`, `DOIT_BASE_URL`, `DOIT_WEBHOOK_SECRET`, `DOIT_ENABLED` set on the server; not in source.


- **Never expose** DOIT API key, webhook secret, Brevo key, or any secret to browser, CMS source, or logs.
- All secrets loaded from environment (Coolify). UI only shows presence/absence, never the raw value.
- `config/payment.php` values (`api_key`, `webhook_secret`) are redacted in code review; only `filled()` checks performed.
- Email templates use `name` and `subject` from data, never API keys.
- Docs file (`docs/PLANET_SHOES_PAYMENT_COMPLAINT_CHATBOT_FIX.md`) contains **no credentials** whatsoever.
