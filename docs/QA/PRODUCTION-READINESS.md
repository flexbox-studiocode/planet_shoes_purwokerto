# Production Readiness — Planet Shoes Purwokerto

**Date:** 2026-12-26
**Verdict:** ⚠️ **CONDITIONAL GO** — code is release-ready; production cutover depends on the environment hardening checklist and external-credential verifications below.

---

## 1. Environment Hardening Checklist (mandatory before go-live)

| Item | Required value | Notes |
|---|---|---|
| `APP_ENV` | `production` | Do not ship `local`. |
| `APP_DEBUG` | `false` | Never `true` in production (leaks stack traces). |
| `APP_KEY` | 32-byte base64 | `php artisan key:generate`; store in secret manager, never in Git. |
| `APP_URL` | `https://<public-host>` | HTTPS only. |
| `ASSET_URL` | `https://<public-host>` | Leave empty only if assets served from `APP_URL`. |
| `SESSION_SECURE_COOKIE` | `true` | Required behind HTTPS. |
| `SESSION_DRIVER` | `redis` or `database` | Avoid `file` on multi-node deployments. |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stack` / `warning` | Reduce noise; centralize logs. |
| `MAIL_MAILER` | `smtp` (Brevo) | Set `BREVO_API_KEY` / SMTP creds. |
| `QUEUE_CONNECTION` | `redis` or `database` | Transactional emails are queued. |
| `CACHE_STORE` | `redis` | Shared cache for shipping rate cache keys. |
| HTTPS + HSTS | enabled | Terminate TLS at proxy/LB. |
| File storage | private disk for payment proofs | Ensure `storage/app/private` not web-exposed. |
| DB backup | scheduled | Daily mysqldump + retention. |

> `.env.example` already documents `ASSET_URL`, `DOIT_*`, `BITESHIP_*`, `SHIPPING_PROVIDER`, and mail/queue variables.

---

## 2. External Integrations

### DOIT.id Payment (`BLOCKER-PAYMENT-01`)
- **Status:** ❌ BLOCKED — no official merchant sandbox credentials or current API/webhook documentation available.
- **Code state:** Amount contract locked by `PaymentAmountContractTest`; HMAC webhook signature + timestamp tolerance + event idempotency + amount match implemented and tested against mocks.
- **Go-live requirement:** Complete a sandbox payment with real credentials, confirm payload `amount` equals integer rupiah order total, confirm webhook signature header contract, then set `DOIT_ENABLED=true`.
- **Until then:** keep `DOIT_ENABLED=false`; manual bank transfer flow is the production payment path.

### Biteship Shipping (`BLOCKER-SHIPPING-01`)
- **Status:** ❌ BLOCKED — no production provider credentials, origin/shipper config, or courier approval.
- **Code state:** `BiteshipProvider` rates/shipment/tracking adapter; `ShippingService` cache keyed by cart fingerprint; Instant Planet Shoes internal service evaluated by Purwokerto coordinates.
- **Go-live requirement:** Set `SHIPPING_PROVIDER=biteship`, fill `BITESHIP_*` shipper variables and API key, verify rates for a real Purwokerto address, verify webhook signature keys.
- **Until then:** `SHIPPING_PROVIDER=none` shows a clear "ongkir belum dikonfigurasi" state (no fake rates).

### Email (Brevo)
- Transactional order emails queued via `SendTransactionalEmail`. Requires valid `BREVO_API_KEY` / SMTP and a worker (`queue:work`).

---

## 3. Business Policies to Confirm

| Policy | Status |
|---|---|
| Stock reservation at checkout | ⚠️ Not implemented; oversell possible between order creation and paid webhook. Confirm whether reservation is required. |
| Order expiry for unpaid orders | ⚠️ Confirm auto-cancel window. |
| Refund flow | ⚠️ Manual via admin; confirm process. |
| Branch coordinates / Instant delivery radius | ⚠️ Seeded; confirm production coordinates. |
| Shipping cost source | ✅ Server-side only; client totals ignored. |

---

## 4. Deployment Sequence

1. Provision PHP 8.4 + MySQL 8.4 + Redis; point `DB_*` to production database.
2. Inject secrets via secret manager (never commit `.env`).
3. `composer install --no-dev --optimize-autoloader`
4. `npm ci && npm run build`
5. `php artisan migrate --force`
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
7. Start queue worker (`queue:work`) and scheduler (`schedule:work`).
8. Verify health: home, catalog, product, cart, checkout (auth-gated), order status, admin login.
9. Confirm webhook endpoints reachable: `/webhooks/payment/{provider}`, `/webhooks/shipping/biteship` (CSRF-exempt, signature-verified).

---

## 5. Post-Deploy Verification

| Check | Expected |
|---|---|
| `APP_DEBUG` | `false` (error pages generic) |
| HTTPS redirect | 301 to https |
| Session cookie | `Secure`, `HttpOnly`, `SameSite=Lax` |
| Guest checkout | Redirected to `/checkout/masuk`; JSON → 401 |
| Payment webhook tamper | Rejected (`amount_mismatch`), order stays pending |
| Admin RBAC | Permission-gated routes deny unauthorized roles |
| Payment proof access | Requires authorized admin |
| Rate limits | `/checkout/*`, `/masuk`, `/daftar`, webhooks throttled |

---

## 6. Rollback

- Keep previous release artifact + DB backup.
- `php artisan down` → restore DB backup if migration is destructive → redeploy previous artifact → `php artisan up`.

---

## 7. Sign-off Matrix

| Gate | Status |
|---|---|
| Automated tests (PHPUnit 322, npm 176) | ✅ Pass |
| Production build | ✅ Pass |
| Code style (Pint) | ✅ Pass |
| Dependency audit (`composer audit`, `npm audit`) | ✅ Clean / no critical |
| Security audit (`SECURITY-AUDIT.md`) | ✅ Complete |
| Environment hardening | ⚠️ Pending ops execution |
| DOIT live sandbox | ❌ BLOCKED (credentials) |
| Biteship live | ❌ BLOCKED (credentials) |
| Business policies | ⚠️ Pending stakeholder confirmation |
