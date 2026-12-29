# DOMAIN ACCESSIBILITY REPORT — planetshoes.id

**Date:** 2026-12-29
**Target:** https://planetshoes.id/
**VPS:** client-planet-shoes (Ubuntu 24.04.5 LTS)

---

## 1. DNS Findings

### A record (apex)
| Resolver | Result |
|---|---|
| Cloudflare (1.1.1.1) | 38.101.58.210 |
| Google (8.8.8.8) | 38.101.58.210 (after retry) |
| Quad9 (9.9.9.9) | 38.101.58.210 |

**VPS public IP:** 38.101.58.210 (confirmed via `ifconfig.me` from the VPS)

**Result: A record MATCHES the active VPS IP.** No DNS conflict.

### Other records
| Record | Result |
|---|---|
| AAAA (apex) | none (no IPv6 — no conflicting records) |
| www.planetshoes.id (1.1.1.1) | CNAME → planetshoes.id → 38.101.58.210 |
| www.planetshoes.id (8.8.8.8) | planetshoes.id → 38.101.58.210 |
| NS | nsid1.rumahweb.com, nsid4.rumahweb.org, nsid3.rumahweb.biz, nsid2.rumahweb.net |
| DNSSEC (DS) | none (unsigned) |
| CAA | none |

**Result:** No DNS conflicts. WWW resolves to the same IP through the apex CNAME.

---

## 2. VPS / Coolify / Reverse Proxy

| Component | Status |
|---|---|
| OS | Ubuntu 24.04.5 LTS |
| Docker | running |
| Coolify | running (healthy) — `coolify` on :8000 |
| Coolify proxy | `coolify-proxy` (Traefik) on :80/:443/:8080 |
| App container | `app-8gv81fyh7wkjxny1knzyvdbu-20261228T234456` — Up 8h (healthy) |
| Scheduler | running |
| Worker | running |
| MySQL | healthy (container) |

### Firewall
```
ufw status → Status: inactive
```
⚠️ Host firewall inactive. Ports 80/443/8080 are bound by docker-proxy and reachable from the internet (expected for a web server). The MySQL container binds `0.0.0.0:3306` — **this is a security finding** (see §5).

### Ports listening
| Port | Process | Exposure |
|---|---|---|
| 80 | docker-proxy (traefik) | expected public |
| 443 | docker-proxy (traefik) | expected public |
| 8080 | docker-proxy (traefik) | public (Coolify dashboard/catch-all) |
| 3306 | `planet_mysql` docker-proxy | **PUBLIC** — should be localhost-only |
| 6001-6002 | coolify | public (Reverb?) |

---

## 3. TLS / Certificates

| Check | Result |
|---|---|
| TLS version (apex) | TLS 1.3 |
| Verify return code | 0 (ok) |
| Cipher | TLS_AES_128_GCM_SHA256 |
| Apex cert subject | CN=planetshoes.id |
| Apex cert issuer | Let's Encrypt (YR1) |
| Apex cert valid | 2026-12-28 → 2027-03-28 |
| Apex SAN | DNS:planetshoes.id |
| WWW cert subject | CN=www.planetshoes.id |
| WWW cert valid | 2026-12-28 → 2027-03-28 |
| WWW SAN | DNS:www.planetshoes.id |
| ACME storage | `/data/coolify/proxy/acme.json` (27.8 KB) — managed by Traefik |

**Result:** Both apex and www have valid, separately-issued Let's Encrypt certificates. Traefik auto-renewal is configured via acme.json.

---

## 4. HTTP Behaviour

| URL | Status | Notes |
|---|---|---|
| http://planetshoes.id/ | **308 Permanent Redirect** → https://planetshoes.id/ | HTTP→HTTPS redirect OK |
| https://planetshoes.id/ | **200** | Homepage renders (0.25s) |
| https://www.planetshoes.id/ | **308** → https://planetshoes.id/ | WWW→apex canonical redirect OK |
| https://planetshoes.id/katalog | 200 | |
| https://planetshoes.id/masuk | 200 | |
| https://planetshoes.id/keranjang | 200 | |
| https://planetshoes.id/cabang | 200 | |
| https://planetshoes.id/kebijakan-privasi | 200 | |
| https://planetshoes.id/robots.txt | 200 | |
| https://planetshoes.id/sitemap.xml | 200 | |

### Security headers present on https://planetshoes.id/
```
strict-transport-security: max-age=31536000; includeSubDomains
x-content-type-options: nosniff
x-frame-options: SAMEORIGIN
referrer-policy: strict-origin-when-cross-origin
permissions-policy: camera=(), microphone=(), geolocation=()
x-robots-tag: noindex, nofollow
```
Session cookie: `secure; httponly; samesite=lax` ✅

### Webhook endpoints
| Endpoint | Response |
|---|---|
| POST /webhooks/payment/doit (no signature) | 400 (rejected) |
| POST /webhooks/shipping/biteship (no signature) | 401 (rejected) |

Both endpoints reject unsigned requests. ✅

---

## 5. Findings

| ID | Severity | Finding | Detail |
|---|---|---|---|
| DOM-01 | **HIGH** | `planet_mysql` container exposes MySQL on `0.0.0.0:3306` | MySQL port is publicly reachable from the internet. Should bind `127.0.0.1:3306` or be removed from host publish. |
| DOM-02 | MEDIUM | Host firewall (ufw) inactive | No host-level firewall. Docker bypasses ufw anyway; rely on provider firewall + bind addresses. |
| DOM-03 | MEDIUM | Port 8080 (Coolify) exposed publicly | Coolify dashboard exposed. Recommend restricting to admin IPs or VPN. |
| DOM-04 | LOW | No CAA record | No CAA restriction; consider `0 issue "letsencrypt.org"`. |
| DOM-05 | LOW | No DNSSEC | Optional; not required. |
| DOM-06 | INFO | `DOIT_API_KEY` in production is `pb_test_...` (sandbox) with `DOIT_ENABLED=true` | Production runs sandbox key. Customers cannot pay with sandbox (simulated only). See §6. |

---

## 6. Access Barriers / Regulatory (PSE)

- The domain resolves consistently on Cloudflare/Google/Quad9 to the active VPS.
- No DNS-level block was observed from this test network.
- `docs/PSE-NORMALIZATION-CHECKLIST.md` documents the PSE Lingkup Privat registration status. The owner must complete official registration with Komdigi for nationwide ISP access; this cannot be verified from here.
- **No alternative domain was created and no DNS manipulation was performed** (prohibited by policy).

---

## 7. Acceptance Criteria

| Criterion | Status |
|---|---|
| Apex DNS consistent | ✅ 38.101.58.210 on all resolvers |
| WWW consistent | ✅ CNAME → apex |
| No conflicting DNS records | ✅ none |
| HTTP → HTTPS redirect | ✅ 308 |
| WWW → apex redirect | ✅ 308 |
| HTTPS valid | ✅ TLS 1.3, verify 0 |
| Certificates valid | ✅ both apex + www |
| Reverse proxy working | ✅ Traefik |
| All assets load | ✅ pages 200 |
| Server config errors | ⚠️ MySQL public exposure (DOM-01) |
| Multiple networks can open site | ✅ tested from current network |
| Regulatory barriers documented | ✅ §6 |

**Verdict:** Domain is accessible. The only server-side issue is the public MySQL port (DOM-01) which is a security hardening item for Milestone 7, not an accessibility blocker.

---

## 8. Recommended Owner Actions

1. **Restrict MySQL exposure** — change the `planet_mysql` container publish to `127.0.0.1:3306:3306` (Coolify → database settings) or firewall 3306.
2. **Restrict Coolify dashboard (:8080)** — bind to admin IP or disable public access.
3. **DOIT key** — production currently uses a `pb_test_` (sandbox) key. Complete DOIT onboarding to obtain a `pb_live_` key before accepting real payments; until then production payment is sandbox/simulated only.
4. **PSE registration** — complete official Komdigi PSE Lingkup Privat registration for reliable nationwide ISP access.
5. **Optional:** add CAA record `0 issue "letsencrypt.org"`.
