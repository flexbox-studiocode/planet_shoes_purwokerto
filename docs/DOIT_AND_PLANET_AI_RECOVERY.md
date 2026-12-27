# DOIT.id Payment Gateway & Planet AI Recovery Report

**Tanggal:** 27–28 Desember 2026
**Repo:** `planet_shoes_purwokerto`
**Branch:** `main` (working tree — belum di-commit)
**Lingkungan yang diverifikasi:** local (lerd `planet_shoes_purwokerto.test`) + QA probe (`https://test.planetshoes.id`)

> **Status keseluruhan: PARTIAL — kode selesai & teruji secara lokal; verifikasi end-to-end sandbox DOIT.id terblokir kredensial yang ditolak DOIT (`invalid_api_key`).**

---

## 1. Ringkasan eksekutif

| Area | Akar masalah | Perbaikan | Status |
|---|---|---|---|
| DOIT webhook HTTP 405 | URL webhook di portal DOIT menunjuk ke `https://test.planetshoes.id/` (root, GET-only), bukan `/webhooks/payment/doit`; selain itu route hanya `POST` sehingga tiap GET/PUT → 405 | Route webhook POST terdaftar & tidak kena CSRF; dokumentasi URL kanonik di CMS; tombol self-test route+signature | ✅ Kode terverifikasi lokal & QA (POST → 400 tanpa signature, GET → 405 ekspektasi) |
| Signature webhook | Parsing header rapuh (`parse_str`), casing header, JSON error → 500 | Parser `t=...,v1=...` eksplisit, ctype_digit timestamp, case-insensitive header, JSON invalid → 400 (`DomainException`) | ✅ Teruji |
| Event non-status | `webhook.test`, `payment.proof_uploaded`, `refund.*` bisa masuk mapping | Di-ack 200 dan dicatat `ignored`, tidak sentuh order | ✅ Teruji (`PaymentWebhookReconciliationTest`) |
| Status tak dikenal | Bisa jatuh ke `Pending` dan menimpa status | Whitelist status dikenal; lainnya di-ack `unknown_event` | ✅ |
| Verifikasi mata uang | Tidak ada | Tolak non-IDR (`currency_mismatch`) | ✅ |
| Nominal | `(int)($data['amount'])*100` (float-lossy) | `round((float)$amount*100)` + fallback `total_amount` bila `amount` absen | ✅ |
| Retry aman | Sudah ada | `start()` expire attempt `pending` lama, buat attempt baru | ✅ Sudah benar (audit) |
| Lifecycle + stok | Sudah ada lock+transaksi | Tidak diubah, teruji | ✅ |
| CMS integrasi | Hanya 2 tombol; status webhook belum ada | Tambah status webhook verified/unverified + last event + failure list + tombol self-test | ✅ |
| Planet AI offline | Tanpa `chatbot_settings`/semua provider gagal → pesan "tidak dapat dihubungi", katalog tidak terjawab | Engine deterministik DB `ChatbotFallbackEngine` (15 intent) | ✅ Teruji 60 test hijau |
| WhatsApp hardcoded di pesan AI | `0898 1103 354` dijawab keras dalam pesan fallback | Diganti pesan netral tanpa nomor | ✅ |
| DOIT API key | Ditolak `401 invalid_api_key` | **Tidak bisa diperbaiki dari kode** | ⛔ **BLOCKER: owner harus terbitkan ulang key** |

---

## 2. Temuan akar masalah (audit)

### 2.1 HTTP 405 pada webhook DOIT

1. **Konfigurasi portal DOIT salah.** Screenshot portal menunjukkan webhook URL = `https://test.planetshoes.id/` (root). Route root hanya `GET`, jadi `POST` dari DOIT → **405 Method Not Allowed**.
2. **URL benar:** `https://test.planetshoes.id/webhooks/payment/doit`
   - Ter-daftar di `routes/web.php` sebagai `Route::post('/webhooks/payment/{provider}', PaymentWebhookController::class)->name('webhooks.payment')`.
   - Bypass CSRF sudah ada: `bootstrap/app.php` → `preventRequestForgery(except: ['webhooks/payment/*', 'webhooks/shipping/*'])`.
3. **GET ke route webhook** memang 405 — ini benar; DOIT harus POST.

**Bukti lokal:**

```
$ curl -s -o /dev/null -w "%{http_code}" -X POST http://planet_shoes_purwokerto.test/webhooks/payment/doit \
    -H "Content-Type: application/json" -H "PayBridge-Signature: t=<ts>,v1=deadbeef" --data '{}'
400        # signature invalid → ditolak, bukan CSRF/405
$ curl -s -o /dev/null -w "%{http_code}" -X POST http://planet_shoes_purwokerto.test/webhooks/payment/doit ... (signature valid)
200 OK
$ curl -s -o /dev/null -w "%{http_code}" http://planet_shoes_purwokerto.test/webhooks/payment/doit
405        # GET → wajar
```

**Bukti QA (sebelum deploy perubahan):**

```
QA webhook POST (signature kosong) → 400   (route hidup, bukan 404/405/419)
QA webhook GET                     → 405
QA root                            → 200
```

### 2.2 Kredensial DOIT ditolak (BLOCKER)

`DOIT_API_KEY` lokal & QA (hash SHA-256 prefix sama → key identik) ditolak:

```
$ curl -H "Authorization: Bearer pb_test_..." https://pay.doit.id/v1/status
{"error":{"code":"invalid_api_key","message":"API key tidak dikenal.","doc_url":"https://doit.id/docs/#err-invalid_api_key"}}
```

Konsekuensi: `DoitPaymentGateway::healthCheck()` → `state: connection_failed`, pesan "API key DOIT.id ditolak (HTTP 401)". Semua panggilan `/v1/payments` dan `/v1/methods` juga 401.

**Tindakan owner (WAJIB):**
1. Login portal DOIT.id → Environment **Sandbox**.
2. Regenerate/copy API key `pb_test_...` yang aktif.
3. Copy webhook signing secret `whs_...` yang cocok dengan key tsb.
4. Set ke environment Coolify (staging `planet-shoes-staging`) **dan** `.env` lokal:
   - `DOIT_API_KEY=pb_test_...`
   - `DOIT_WEBHOOK_SECRET=whs_...`
   - `DOIT_ENABLED=true`
   - `DOIT_BASE_URL=https://pay.doit.id`
5. Ubah Webhook URL di portal DOIT ke: `https://test.planetshoes.id/webhooks/payment/doit`
6. Klik "Test" di portal DOIT → dashboard CMS → `invoice/integrations` harus menjadi **"Webhook terverifikasi"** dengan `last_event = webhook.test`.

> Secret tidak pernah ditampilkan di UI. Argumen/masking: `DoitPaymentGateway` tidak pernah `Log::` mencetak key; only `class_basename($exception)`.

### 2.3 Planet AI: katalog tidak terjawab saat AI offline

**Akar masalah:**
- `ChatbotService::reply()` → bila `providerChain()` kosong (tidak ada `chatbot_settings` dengan `encrypted_api_key` → **kondisi default saat ini**: 0 baris di local DB) atau semua provider gagal → hanya mengembalikan pesan "tidak dapat dihubungi".
- Seluruh `ChatbotToolService` hanya bisa dipanggil lewat loop tool LLM — tidak ada jalur deterministik.
- Akibatnya: pertanyaan "sepatu apa saja yang tersedia", "rekomendasi sepatu sepak bola", "stok ukuran 42" gagal total ketika provider offline/tidak dikonfigurasi.

**Perbaikan:** `app/Services/Chatbot/ChatbotFallbackEngine.php` (baru) — mesin jawaban deterministik berbasis **database**, 15 intent:

| Intent | Pemicu contoh | Sumber data |
|---|---|---|
| `product_discovery` | "sepatu apa saja yang tersedia?" | `products` public + pagination (`halaman N`, maks 10/halaman) |
| `product_recommendation` | "rekomendasi sepatu sepak bola" | kategori/nama produk ↔ aktivitas; maks **5** hasil; fallback aktivitas lain (sepakbola→futsal) dengan disclaimer eksplisit |
| `product_search` | "ada sepatu puma?" | nama/brand/kategori LIKE |
| `product_detail` | "detail sepatu puma" | produk + varian |
| `product_price` | "harga sepatu di bawah 500rb" | parse budget (Rp, rb, juta) + min harga varian |
| `product_stock` | "stok sepatu puma ukuran 42" | jumlah `inventories.quantity_on_hand` |
| `product_variant` | "ukuran apa saja yang tersedia" | varian aktif |
| `category_search` | "kategori apa saja" | `categories` aktif |
| `brand_search` | "brand apa saja" | `brands` aktif |
| `promotion_search` | "ada promo?" | `ChatbotToolService::getActivePromotions()` |
| `branch_information` | "cabang dimana" | `ChatbotToolService::getBranchInformation()` |
| `shipping_information` | "ongkir berapa" | `ChatbotToolService::getShippingInformation()` |
| `payment_information` | "metode pembayaran apa saja" | `PaymentService::availableMethods()` |
| `membership_information` | "cara jadi member" | halaman akun resmi (tanpa data karangan) |

**Kebijakan anti-halusinasi:**
- Tidak ada data dummy; setiap angka (harga, stok, jumlah) diambil dari DB.
- Tidak ada klaim absolut "terbaik" — score relevansi = kategori cocok + stok > 0 + data lengkap.
- Tidak ada nomor WhatsApp hardcoded di pesan.
- Output terstruktur: daftar bernomor (nama, brand, kategori, harga, stok, URL `/produk/<slug>`) + kartu produk (`id/name/brand/url/price/image/in_stock/stock_label`).
- Error provider tidak pernah berbunyi "data tidak ditemukan": provider gagal → jawaban tetap (jika ada) atau pesan "asisten AI sedang tidak dapat dihubungi" (bukan "produk tidak ada").
- Batas: discovery 10, rekomendasi 5.

**Integrasi di `ChatbotService::reply()`:**
1. Bila provider AI tersedia → LLM dulu (perilaku lama, tool loop tetap jalan).
2. Provider semua gagal / tidak ada API key → `ChatbotFallbackEngine::answer()`.
3. Pesan bukan pertanyaan katalog & AI tidak tersedia → pesan "belum diaktifkan"/"tidak dapat dihubungi" (tanpa nomor WA).

---

## 3. File yang diubah / ditambah

| File | Perubahan |
|---|---|
| `app/Services/Payment/DoitPaymentGateway.php` | `SIGNATURE_HEADER` const; `verifyWebhook()` ditulis ulang (header case-insensitive, parser `t/v1` aman, `ctype_digit` timestamp, JSON invalid → `DomainException`, `currency`, `flags`, `timestamp`, `amount`/`total_amount` → cents aman, `reference` fallback `metadata.order_number`, event type kosong → `ignored`) |
| `app/Services/Payment/PaymentService.php` | `handleWebhook()`: `ignored` → ack; whitelist status dikenal; tolak `currency != IDR`; `manualConfigured()` dibuat public |
| `app/Http/Controllers/Admin/OperationsController.php` | `integrations()` kirim `doitWebhook` status; `doitWebhookStatus()` (verified hanya setelah webhook **asli**, bukan self-test); `testDoitWebhook()` self-test signed POST; `verifyDoitWebhook()` melaporkan status nyata; `manualAvailable` pakai `manualConfigured()`; import `Log` |
| `resources/views/admin/operations/integrations.blade.php` | Tampil status webhook (Terverifikasi/Belum/…), waktu & event terakhir, daftar kegagalan processing, tombol "Status Webhook" & "Tes Route & Signature Webhook", URL webhook kanonik |
| `routes/admin.php` | Route baru `POST settings/integrations/doit/webhook-test` → `admin.settings.integrations.doit.webhook_test` |
| `app/Services/Chatbot/ChatbotFallbackEngine.php` | **BARU** — 15-intent database engine |
| `app/Services/Chatbot/ChatbotService.php` | Inject `ChatbotFallbackEngine`; `reply()` fallback deterministik saat AI gagal/tidak ada; pesan "tidak dapat dihubungi"/"belum diaktifkan" tanpa nomor WA |
| `app/Http/Controllers/Api/ChatbotController.php` | `message()` menyertakan `source` (`ai` / `catalog`) di response JSON |
| `tests/Feature/ChatbotServiceTest.php` | Update 2 ekspektasi pesan fallback (tanpa WA hardcoded) |
| `tests/Feature/ChatbotOfflineCatalogTest.php` | **BARU** — 11 test untuk engine offline |
| `tests/Feature/PaymentWebhookSignatureTest.php` | **BARU** — 11 test hardening signature/payload |
| `docs/DOIT_AND_PLANET_AI_RECOVERY.md` | **BARU** — laporan ini |

**Tidak ada migrasi baru** (perubahan murni kode/logika; tidak ada kolom baru).
**Backup sebelum kerja:** `storage/backups/planet_shoes_purwokerto_20261227_223208.sql` (diambil sebelum modifikasi).
**Tidak ada** `migrate:fresh`, `db:wipe`, hapus data, atau sentuh kredensial prod/volume persisten.

---

## 4. Status verifikasi (bukti test)

### 4.1 PHPUnit (local, DB `planet_shoes_testing`)

Full suite:

```
vendor/bin/phpunit

OK (408 tests, 544159 assertions)
```

Suite baru:

- `tests/Feature/ChatbotOfflineCatalogTest.php` — 11 tests, 56 assertions OK
  (intent routing 13 kasus, discovery cap 10 + pagination, recommendation cap 5,
  sepakbola→futsal disclaimer, budget parse, stok per inventory, tidak ada data fiktif,
  offline provider tetap jawab, pesan AI tanpa nomor WA).
- `tests/Feature/PaymentWebhookSignatureTest.php` — 11 tests, 28 assertions OK
  (HMAC valid + hex uppercase, tamper body → 400, timestamp basi → 400, header hilang → 400,
  non-JSON → 400 tanpa 500, currency non-IDR tidak lunas, event tak dikenal di-ack,
  amount mismatch tidak lunas, amount string desimal, reference dari `metadata.order_number`,
  header `;`-separated).
- `tests/Feature/AdminDoitIntegrationStatusTest.php` — 4 tests, 16 assertions OK
  (status webhook belum terverifikasi + URL kanonik, self-test tidak mengubah status
  jadi verified, webhook asli → "Terverifikasi", kegagalan processing tampil).

Per-suite (sebelum penambahan baru):
- `ChatbotServiceTest` — 20 tests, 82 assertions OK
- `PaymentWebhookReconciliationTest` — 8 tests, 32 assertions OK
- `PaymentAmountContractTest` — 7 tests, 24 assertions OK
- `WebhookCsrfExemptionTest` — 2 tests, 3 assertions OK
- `ChatbotToolTest`, `AiCmsAndPageTest`, `AdminUnifiedAiSettingsTest` — OK

### 4.2 Webhook HTTP lokal (signed request nyata)

| Kasus | Hasil |
|---|---|
| `POST` + signature valid (`webhook.test`) | `200 OK`; `payment_notifications` row: `event_type=webhook.test`, `processing_status=ignored`; tidak ada order berubah |
| `POST` + signature invalid | `400 Invalid webhook.` |
| `GET` | `405` |

### 4.3 Deterministic engine (probe manual, local DB)

16 pesan diuji — semua intent di atas ter-routing benar; contoh output:

```
intent: product_recommendation | cards: 1
Untuk sepakbola, berikut pilihan yang ditemukan di katalog Planet Shoes:
1. Sepatu Sepak Bola — Brand: Puma — Harga: Rp150.000 — Stok: Tersedia
   Lihat produk: http://planet_shoes_purwokerto.test/produk/sepatu-sepak-bola

intent: product_recommendation (futsal)
Untuk futsal belum ada produk yang cocok di katalog Planet Shoes.
Sebagai alternatif, berikut produk sepakbola yang tersedia (bukan futsal, tetapi serupa): ...

intent: product_price
Berikut produk dengan harga di bawah Rp 500.000: ...

intent: null (halo apa kabar) → handled: no (diteruskan ke AI bila tersedia)
```

### 4.4 QA staging

- Root `https://test.planetshoes.id/` → 200
- `POST /webhooks/payment/doit` → 400 (route hidup, signature kosong ditolak)
- `GET /webhooks/payment/doit` → 405
- **Deploy belum dilakukan** — QA masih menjalankan commit sebelum perubahan ini (`grep SIGNATURE_HEADER` di container = 0).

---

## 5. Yang belum / blocker

| # | Item | Status | Tindakan |
|---|---|---|---|
| 1 | DOIT sandbox payment create → hosted URL → QRIS/VA → paid/expired | ⛔ BLOCKED | Owner terbitkan `DOIT_API_KEY` (`pb_test_...`) + `DOIT_WEBHOOK_SECRET` (`whs_...`) aktif |
| 2 | Webhook URL portal DOIT | ⚠ Perlu diklik owner | Ubah ke `https://test.planetshoes.id/webhooks/payment/doit` lalu "Test" di portal |
| 3 | Deploy ke QA (Coolify `planet-shoes-staging`) | ⏳ Pending | Lakukan setelah (1) atau segera — kode tidak bergantung kredensial |
| 4 | Data katalog lokal tipis (3 produk, 1 brand, 1 kategori) | ℹ Info | Uji diskusi katalog di QA yang data lebih lengkap |
| 5 | `php artisan route:cache` tersisa dari audit | ⚠ | Jalankan `php artisan optimize:clear` bila route baru tidak terbaca |

---

## 6. Langkah deploy QA (setelah persetujuan)

1. `php artisan optimize:clear` (lokal) — hilangkan route cache sisa audit.
2. `vendor/bin/phpunit` full run → hijau.
3. `npm run build` (bila ada perubahan aset; tidak ada di PR ini).
4. Deploy ke Coolify resource `planet-shoes-staging` (SSH `flexbox-vps`).
5. Tidak ada migrasi → tidak perlu backup DB untuk perubahan ini (namun backup tetap dianjurkan sebelum deploy).
6. Verifikasi:
   - `curl -s -o /dev/null -w "%{http_code}" -X POST https://test.planetshoes.id/webhooks/payment/doit` → `400`
   - CMS → Integrasi: klik "Tes Koneksi" (setelah key valid) → "Terhubung sandbox"; "Tes Route & Signature Webhook" → sukses; klik "Test" portal DOIT → status "Terverifikasi".
   - `/asisten-ai` atau widget: tanya "sepatu apa saja yang tersedia" bahkan tanpa provider → daftar produk DB.
7. **Jangan** menyentuh kredensial production (`pb_live_*`) atau volume persisten.

---

## 7. Referensi kontrak DOIT.id (dipakai sebagai acuan audit)

- Base: `https://pay.doit.id`, Bearer `pb_test_` / `pb_live_`, header `Idempotency-Key`.
- `POST /v1/payments` → `{amount, reference, return_url, expires_in, rail(qris|va|any), va_bank, customer, metadata}` → resp `{id, hosted_url, expires_at, qr_content, va_number, va_bank}`.
- `GET /v1/payments/{id}`, `GET /v1/methods`, `GET /v1/status`.
- Webhook: `PayBridge-Signature: t=<unix>,v1=hmac_sha256(secret, "t.raw_body")`, toleransi 300s.
- Event: `payment.paid`, `payment.expired` (+ `done→paid`, `cancel→expired`, `error→failed` pada integrasi Odoo), `webhook.test`.
- `flags.bayar_telat` → late-paid untuk order yang dibatalkan (jangan auto-fulfil; segregate di metadata + status `late_paid_cancelled`).
- Bank VA: `bmri, bnia, brin, bsyi, cimb, permata, maybank, danamon` (bukan `mandiri/bni/bri/bsi`).

Kode referensi dibaca saja (tidak disalin): `doit.id-module/` (WooCommerce/Odoo/WHMCS/ERPNext).
