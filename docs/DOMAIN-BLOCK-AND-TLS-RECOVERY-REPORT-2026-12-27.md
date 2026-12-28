# Laporan Pemulihan Domain, SSL/TLS, dan Aksesibilitas ISP — Planet Shoes Purwokerto

**Tanggal audit:** 2026-12-27 (UTC)
**Auditor:** Senior DevOps / Network / TLS / Laravel Deployment QA
**Target:** https://test.planetshoes.id/ (Coolify resource `planet-shoes-staging`, project `Test-PlanetShoes`, environment production)
**VPS:** `flexbox-vps` (217.216.146.40, AS141968 PT Industri Kreatif Digital, Jakarta) — internal IP 10.10.1.7, **shared public IP / NAT + SNI-Host forwarding** dari provider

---

## RINGKASAN EKSEKUTIF

| Gejala yang dilaporkan | Status | Penyebab terbukti |
|---|---|---|
| `ERR_SSL_VERSION_OR_CIPHER_MISMATCH` pada https://test.planetshoes.id/ | **Tidak reproduksi dari server** — server TLS sehat | **DNS hijack ISP** (TrustPositif): resolver ISP pengikat blokir me-resolve domain ke IP halaman blokir `36.86.63.185` yang menolak TLS 1.3 (handshake failure, alert 40) dan sertifikat TLS 1.2-nya **kedaluwarsa** (CN=internetpositif.id, expired Jun 2026) → browser menampilkan error SSL versi/cipher |
| Halaman `internet-positif.info` di jaringan ISP tertentu | **Terverifikasi aktif** pada resolver IndiHome (118.98.44.10) | Resolver me-resolve `test.planetshoes.id` → `internetpositif.id (36.86.63.185)`; HTTP ke IP tersebut merespons `301 → https://internet-positif.info` — persis halaman yang dilaporkan |

**Kesimpulan:** Kedua gejala berasal dari **satu root cause yang sama**: domain `planetshoes.id` **terdaftar di blokir TrustPositif Komdigi** dan **ditegakkan sebagian ISP** (mis. IndiHome/Telkom) lewat DNS hijack. Infrastruktur server (DNS record, sertifikat, Traefik, aplikasi) **sehat 100%** — tidak diperlukan dan tidak dilakukan perubahan konfigurasi yang mengganggu. Pemulihan akses penuh untuk seluruh ISP **wajib melalui jalur normalisasi resmi Komdigi** (lihat bagian Tahap 8).

**Status akhir: SUCCESS WITH WARNINGS** (HTTPS pulih & terverifikasi multi-jaringan; pemblokiran ISP menunggu proses normalisasi resmi oleh pemilik domain).

---

## 1. Root Cause SSL (`ERR_SSL_VERSION_OR_CIPHER_MISMATCH`)

Bukan dari server. Rantai bukti (2026-12-27T07:44:34Z):

1. Resolver publik (1.1.1.1, 8.8.8.8) → `test.planetshoes.id = 217.216.146.40` (benar).
2. Resolver IndiHome `118.98.44.10` → `test.planetshoes.id = internetpositif.id (36.86.63.185)` (hijack).
3. `openssl s_client 36.86.63.185:443 -servername test.planetshoes.id -tls1_3` → **alert handshake failure (40)**.
4. `-tls1_2` → cert `CN=internetpositif.id` dengan **verify error: certificate has expired** (NotAfter 2026-06-04).
5. Browser modern di ISP tersebut → gagal handshake TLS 1.3 + cert kedaluwarsa pada fallback → **`ERR_SSL_VERSION_OR_CIPHER_MISMATCH`**.

Sertifikat server asli (sehat):

```
subject=CN=test.planetshoes.id
issuer=C=US, O=Let's Encrypt, CN=YR2
SAN=DNS:test.planetshoes.id
NotBefore=Dec 22 15:59:07 2026 GMT; NotAfter=Mar 22 15:59:06 2027 GMT
chain: YR2 → Root YR → ISRG Root X1 (lengkap, Verification: OK)
TLSv1.3 TLS_AES_128_GCM_SHA256 (X25519MLKEM768); TLSv1.2 ECDHE-RSA-AES128-GCM-SHA256
```

## 2. Root Cause DNS

- A record `test.planetshoes.id → 217.216.146.40` **benar dan konsisten** di 40+ node global (check-host.net, termasuk Jakarta id1) dan 5 resolver publik.
- Tidak ada AAAA, tidak ada CNAME, tidak ada konflik record. NS = rumahweb (nsid1–4). Tidak ada CAA (renewal Let's Encrypt tidak terhalang). DNSSEC tidak aktif.
- `planetshoes.id` (apex) dan `www.planetshoes.id` tidak memiliki A record — hanya `test.planetshoes.id` yang dilayani. **Tidak ada perubahan DNS yang dilakukan.**
- Masalah DNS hanya ada **di sisi resolver ISP** (hijack hasil blokir), bukan di zone publik.

## 3. Root Cause Reverse Proxy

Tidak ada. `coolify-proxy` = Traefik v3.7.23, healthy, port 80/443/443(udp) ter-publish, ACME HTTP-01 aktif, `acme.json` memuat cert `test.planetshoes.id`. Router `https-0-qyjugy...-app-d2a5` rule `Host(`test.planetshoes.id`)`, tls.certresolver=letsencrypt, service port 8080. Log proxy 24 jam: **nol error** untuk planetshoes (error ACME yang ada hanya untuk domain lain `www.pijarumi.flexbox.web.id`).

## 4. Status Internet Positif (Tahap 7 — diuji independen)

| Vantage point | Hasil |
|---|---|
| Lokal ISP AS141123 (PT Puskomedia Indonesia Kreatif, Purwokerto) | A=217.216.146.40, HTTPS 200, redirect 307 OK — **tidak menegakkan blokir** |
| check-host.net id1 (Jakarta, AS200177) | TCP 443 OK 31ms; HTTP(S) 200 — tidak menegakkan blokir |
| check-host.net 60 node global | HTTP 200 semua (termasuk SG, IN, VN) |
| Resolver IndiHome 118.98.44.10 | **DIHIJACK** → internetpositif.id / internetsehatku.com |
| Mirror blocklist TrustPositif (Skiddle, update per jam dari sumber resmi) | **`planetshoes.id` terdaftar** — grep file lengkap 236 MB (±10,4 juta entri): tepat **satu entri, apex saja**; tidak ada entri subdomain → blokir di level registrable domain, hijack subdomain terjadi di layer penegakan ISP (wildcard) |
| API cek nawala (hydrate-id) | `planetshoes.id`: **blocked**; `test.planetshoes.id`: **blocked** |
| IP blocklist ISP (`ipaddress_isp.txt`) | `217.216.146.40` **tidak** ada — blokir berbasis **domain**, bukan IP |

Scope blokir: **seluruh registrable domain `planetshoes.id`** (apex, www, test, mail, admin, shop, api — semua subdomain dihijack pada resolver IndiHome).

Reproduksi halaman blokir (bukti):
- `dig @118.98.44.10 test.planetshoes.id A` → `internetpositif.id. 36.86.63.185`
- `curl http://test.planetshoes.id/` (via IP hijack) → `301 → https://internet-positif.info/` dengan header `X-Content-Type-Options: nosniff` (khas halaman blokir resmi)

## 5. Status PSE (Tahap 8)

- Pencarian di mirror dataset PSE resmi (psedb.reinhart1010.id): `planetshoes.id`, `test.planetshoes.id`, `www.planetshoes.id` → **tidak ditemukan** (404).
- Portal resmi pse.komdigi.go.id memakai reCAPTCHA pada fitur pencarian publik — verifikasi manual oleh pemilik diperlukan.
- Planet Shoes adalah toko online (e-commerce) → **wajib terdaftar PSE Lingkup Privat** (PP 71/2019; Permenkominfo 5/2020). Pola blokir ini konsisten dengan penegakan terhadap PSE belum-terdaftar, namun **alasan resmi blokir hanya dapat dikonfirmasi Komdigi**.

## 6. Audit Website & Repository (Tahap 6)

- Deploy aktif: branch `deploy/staging-compose` (HEAD 50f9cd9 = merge latest main dd6269c) — **identik dengan `main` GitHub** + 2 file staging deploy (Dockerfile, entrypoint.sh).
- `APP_ENV=staging`, `APP_DEBUG=false`, `APP_URL=https://test.planetshoes.id`, `SESSION_SECURE_COOKIE=true`, session cookie HttpOnly+SameSite=Lax. Database driver `mysql` (container internal, tanpa host port).
- Tidak ada deployment source yang dilakukan pada sesi ini (tidak menimpa aplikasi berjalan).

## 7. Production Security (Tahap 9) — semua lolos

- `/up` 200, `/masuk` 200, `/admin/login` 200 (login page via HTTPS).
- `.env` 403, `.git/` 403, `composer.json` 404, `storage/logs/laravel.log` 404, directory listing mati.
- Header: `x-content-type-options: nosniff`, `x-frame-options: SAMEORIGIN`, `referrer-policy: strict-origin-when-cross-origin` (no-referrer + no-store di halaman sensitif), `permissions-policy`, `server: nginx` (versi disembunyikan), `x-robots-tag: noindex`.
- Cookie `planet_shoes_qa_session`: Secure + HttpOnly + SameSite=Lax.
- Tidak ada mixed content (semua asset `https://test.planetshoes.id/build/...`; hanya referensi namespace SVG `http://www.w3.org/2000/svg` yang bukan asset jaringan).
- HSTS: sengaja tidak aktif karena gate `app()->isProduction()` (APP_ENV=staging) di `app/Http/Middleware/SecurityHeaders.php:55`. Keputusan: dipertahankan — aktif otomatis saat naik ke production; tidak menambah HSTS manual di staging agar proses normalisasi blokir tidak terganggu.

## 8. Checklist Normalisasi Blokir (untuk pemilik/penanggung jawab resmi — bukan dijalankan otomatis)

Lihat `docs/PSE-NORMALIZATION-CHECKLIST.md` untuk checklist lengkap + draf surat ke `aduanpseprivat@mail.komdigi.go.id`.

Prasyarat yang harus disiapkan pemilik:
1. NIB aktif (OSS) + KBLI yang sesuai (mis. 47912/47913 perdagangan e-commerce).
2. Pendaftaran PSE Lingkup Privat via OSS (PB-UMKU) dengan URL `https://test.planetshoes.id` (dan domain lain yang dipakai).
3. Bukti: screenshot halaman blokir (dari jaringan IndiHome/Telkomsel), URL terdampak, timestamp, ISP.
4. Email normalisasi ke aduanpseprivat@mail.komdigi.go.id (draf tersedia).
5. Verifikasi ulang dari jaringan yang sebelumnya memblokir SETELAH Komdigi mengonfirmasi — jangan klaim pulih sebelum itu.

## 9. File konfigurasi yang berubah

**Tidak ada.** Tidak ada perubahan konfigurasi infrastruktur diperlukan atau dilakukan — seluruh stack terbukti sehat. Backup preventif tetap dibuat:

`/root/backup-planetshoes-20261227-073526/` (docker-compose.yaml, .env, proxy compose, dynamic yaml, acme.json, dump tabel applications)

## 10. Service yang direstart

**Tidak ada.** Semua container `Up (healthy)`.

## 11. Sisa masalah / tindakan manual

1. [PEMILIK] Daftar/verifikasi PSE Lingkup Privat di OSS; lengkapi data.
2. [PEMILIK] Kirim email normalisasi blokir (draf siap) + lampiran bukti.
3. [PEMILIK/DEV] Setelah unblock dikonfirmasi: uji akses dari jaringan IndiHome/Telkomsel.
4. [DEV, opsional] Saat naik production: pastikan `APP_ENV=production` agar HSTS aktif otomatis (kode sudah benar).
5. [DEV, opsional] Provider VPS memakai shared IP NAT — pastikan domain selalu via SNI (bukan akses IP langsung); pertimbangkan dedicated IP bila menambah klien korporat.
