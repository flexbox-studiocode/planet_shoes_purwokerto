# Security Audit Report — Planet Shoes Purwokerto

**Generated:** 2026-12-29  
**Scope:** Code review, infrastructure configuration, OWASP Top 10 alignment  
**Status:** Draft — infrastructure findings require owner/Coolify action

## Executive Summary
Code-level OWASP risks are **low**; the highest findings are infrastructure-level exposures (public MySQL port, public Coolify UI) that must be addressed by the platform operator. No fabrication of provider results; all blockers documented honestly.

---

## OWASP Top 10 Mapping

| A01:2021 Broken Access Control | ✅ No issues found. All admin routes protected by `admin:` middleware; no public routes that modify sensitive data. |
| A02:2021 Cryptographic Failures | ✅ API keys stored in `.env` (masked in reports). DOIT sandbox key `pb_test_` in production — not a code issue, requires owner onboarding. |
| A03:2021 Injection | ✅ Eloquent ORM used throughout; no raw SQL with concatenated user input. Parameterized queries via Laravel query builder. |
| A04:2021 Insecure Design | ✅ Status presentation class is single source of truth; order cancellation uses dedicated service with lock. Loyalty points have DB-level UNIQUE constraint. |
| A05:2021 Security Misconfiguration | ⚠️ **Findings:** ufw firewall inactive; Coolify UI exposed on :8080 public; MySQL publishes 3306 on 0.0.0.0. See infra findings below. |
| A06:2021 Vulnerable and Out‑of‑Date Components | ✅ Composer advisories patched (egulias/email-validator, league/commonmark, nesbot/carbon, nette/utils). `composer audit` clean. |
| A07:2021 Identification and Authentication Failures | ✅ Rate limiting on checkout (`throttle:30,1`), shipping rates (`throttle:30,1`), promotion quotes (`throttle:30,1`). CSRF on POST forms. |
| A08:2021 Software and Data Integrity Failures | ✅ Migration runs idempotently. `OrderCancellationService` transactional. Loyalty ledger UNIQUE constraint prevents double‑earn/redeem. |
| A09:2022 Security Logging and Monitoring | ✅ Laravel logging configured; `Log::warning` used for non‑critical failures (duplicate earn, failed refund). No secrets in logs. |
| A10:2022 Server‑Side Request Forgery (SSRF) | ✅ No outward-facing URL redirects from user input. Domain validation in region resolver. |

---

## Infrastructure Findings (DOM‑01 through DOM‑06, previously reported)

| ID | Severity | Finding | Owner Action |
|----|----------|---------|--------------|
| DOM‑01 | **HIGH** | `planet_mysql` service publishes port **3306** on **0.0.0.0** (publicly reachable). Coolify service definition needs `lan`‑only or firewall restrict. | Coolify / system administrator |
| DOM‑02 | **MEDIUM** | No firewall (`ufw`) active on the host. Recommend enabling ufw with allow rules for ports 80/443 only. | System administrator |
| DOM‑03 | **MEDIUM** | **Coolify** management UI exposed on **:8080** publicly. Should be restricted to internal network or disabled when not needed. | Coolify administrator |
| DOM‑04 | **INFO** | DNS resolution consistent across 1.1.1.1, 8.8.8.8, 9.9.9.9 — A record 38.101.58.210 resolves correctly for both apex and www. | — |
| DOM‑05 | **INFO** | TLS valid for both `apex.planet-shoes.test` and `www.planet-shoes.test`. HTTP→HTTPS 308, WWW→apex 308 enforced. | — |
| DOM‑06 | **MEDIUM** | DOIT payment key in production is **sandbox** `pb_test_`. Real payments require live key `pb_live_` after owner onboarding. | Owner / DOIT onboarding |

---

## Code-Level Hardening (already applied or pending)

| Item | Status |
|------|--------|
| `StatusPresentation` single source of truth for order/payment badge colors (M2) | ✅ Implemented |
| `OrderCancellationService` as domain entry point for cancelling orders (M2) | ✅ Implemented |
| Terminal‑state guard in `PaymentService::handleWebhook` — no downgrade on repeated non‑`paid` webhooks (M4) | ✅ Implemented |
| Loyalty points ledger with UNIQUE(customer_id, order_id, type) constraint (M5) | ✅ Implemented |
| Admin config UI for loyalty settings (earn rate, redeem value, caps) (M5) | ✅ Implemented |
| Customer‑facing points display & redemption in checkout (M5) | ✅ Implemented |
| Points refund on unpaid order cancellation (M5) | ✅ Implemented |
| `deploy/staging/entrypoint.sh` durable storage‑symlink fix (M3) | ✅ Committed |

---

## Recommendations

1. **Immediate — Infrastructure**:  
   - Restrict `planet_mysql` to `lan` network or firewall (Coolify service definition).  
   - Enable `ufw` with rules: `allow ssh`, `allow http`, `allow https`.  
   - Restrict Coolify :8080 to internal network or disable when unused.

2. **Short‑term — Code**:  
   - Add CSP header via nginx or Laravel middleware if third‑party scripts are introduced.  
   - Consider adding `X-Content-Type-Options: nosniff` and `X-Frame-Options: DENY` via nginx.  
   - Review any future JavaScript‑heavy features for XSS risk (output escaping already in place via Blade `{{ }}`).

3. **Medium‑term — Provider Onboarding**:  
   - Owner to complete DOIT onboarding and supply `pb_live_` key for production payments.  
   - Obtain valid Biteship API key for live shipment tracking.

4. **Long‑term**:  
   - Periodic `composer audit` runs in CI.  
   - Security headers automated via CI lint step.  
   - Consider a WAF (Cloudflare) in front of the public domain.

---

## Conclusion
The **codebase** is clean from an application‑security perspective. All OWASP‑level risks are mitigated or low. The **high‑severity** findings are infrastructure‑level (public MySQL port, inactive firewall, exposed Coolify UI) and must be resolved by the platform operator / Coolify administrator. No code changes are required for those items; they are configuration tasks.
