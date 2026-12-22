# Audit Keamanan & Otorisasi — Planet Shoes

Tanggal audit: 22 Desember 2026
Branch kerja: `security/audit-hardening`
Base branch: `origin/main` (`1bb4558`, pasca PR #40, #41, dan #42)

## 1. Ringkasan Eksekutif

Audit ini memeriksa seluruh controller, middleware, webhook, service pembayaran/pengiriman/inventaris/checkout, validasi upload file, output Blade mentah (`{!! !!}`), query SQL mentah, konfigurasi autentikasi/sesi, rate limiting, serta header keamanan HTTP. Ditemukan **8 temuan keamanan & integritas transaksi (`SEC-01` s.d. `SEC-08`)** — seluruhnya telah diperbaiki dan diverifikasi melalui suite regresi baru `tests/Feature/SecurityAuditTest.php`.

---

## 2. Daftar Temuan & Perbaikan (`SEC-01` – `SEC-08`)

| ID | Prioritas | Temuan & Akar Masalah | Perbaikan | File |
| --- | --- | --- | --- | --- |
| `SEC-01` | **High** | **Biteship webhook poisoning & kebocoran status duplikat tanpa autentikasi.** `ShippingWebhookController` mengecek duplikat `delivery_id` *sebelum* memverifikasi signature sehingga request tanpa kunci sah dapat memetakan keberadaan `delivery_id` atau meracuni `delivery_id` baru (`STATUS_REJECTED`) untuk memblokir webhook asli dari Biteship. | Pindahkan pengecekan signature (`isAuthorized`) ke awal sebelum short-circuit duplikat; request tak sah selalu mengembalikan `401` tanpa menimpa event valid. Event berstatus `failed` maupun `STATUS_REJECTED` tetap dapat diproses ulang saat webhook asli bersignature valid datang. | `app/Http/Controllers/Webhooks/ShippingWebhookController.php` |
| `SEC-02` | **High** | **Isolasi provider pada webhook pembayaran & bug lock/enum pada `PaymentService::reconcile()`.** Lookup pembayaran di `handleWebhook()` belum dibatasi ke `where('provider', $provider)` dan fallback regex `/-(\d+)$/` tidak mencocokkan `order_number`, sehingga berisiko mengenai pembayaran provider lain (mis. `manual`). Selain itu, `reconcile()` mengembalikan enum `PaymentStatus` (bukan string) dan memeriksa `$newStatus !== $payment->status` di luar `lockForUpdate()`. | Batasi ketiga query lookup pembayaran dengan `where('provider', $provider)` serta validasi `order_number` penuh pada fallback regex. Kembalikan `$status->value` (string) pada seluruh jalur `reconcile()`, serta pindahkan pengecekan status dan proteksi anti-downgrade `Paid` ke dalam `DB::transaction` setelah `lockForUpdate()`. | `app/Services/Payment/PaymentService.php` |
| `SEC-03` | **High** | **Sesi pelanggan nonaktif (`is_active = false`) tetap dapat dipakai.** Login menolak akun nonaktif, tetapi rute `auth:customer` dan `/checkout` tidak memeriksa ulang status `is_active` pada sesi yang sudah aktif. | Tambahkan middleware `EnsureActiveCustomer` (`customer.active`) yang otomatis logout, meng-invalidate sesi, meregenerasi CSRF token, dan mengembalikan `403` (JSON) atau redirect ke `/masuk` (HTML) pada grup `auth:customer` dan rute checkout. | `app/Http/Middleware/EnsureActiveCustomer.php`, `bootstrap/app.php`, `routes/web.php` |
| `SEC-04` | **Medium** | **Ketiadaan HTTP security headers & potensi kebocoran token `access_token` pesanan melalui header `Referer`.** URL `/pesanan/{access_token}` dan `/akun/reset-kata-sandi/{token}` membawa token rahasia di path. | Tambahkan middleware global `SecurityHeaders` (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Permissions-Policy`, HSTS di produksi HTTPS). Pada rute sensitif (`pesanan/*`, `akun*`, `admin*`, `checkout*`, `masuk`, `daftar`), paksa `Referrer-Policy: no-referrer` dan `Cache-Control: no-store`. | `app/Http/Middleware/SecurityHeaders.php`, `bootstrap/app.php` |
| `SEC-05` | **Medium** | **Endpoint storefront sensitif belum memiliki rate limit route-level.** `/daftar`, `/akun/lupa-kata-sandi`, `/akun/reset-kata-sandi`, `/checkout/voucher`, `/checkout/shipping-rates`, `/checkout`, `/pesanan/*/pembayaran`, dan `/pesanan/*/bukti-transfer` rentan terhadap spam/enumerasi/cost DoS. | Tambahkan middleware `throttle` proporsional di `routes/web.php` (`POST /masuk` `20,1`, `/daftar` `15,1`, lupa/reset sandi `10,1`, voucher/ongkir `30,1`, checkout/pembayaran `20,1`, upload bukti `15,1`). | `routes/web.php` |
| `SEC-06` | **Medium** | **Potensi CSV Formula Injection pada ekspor laporan & pesanan admin.** Sel teks yang diawali `=`, `+`, `-`, `@`, `\t`, atau `\r` dapat dieksekusi sebagai rumus saat dibuka di Excel/Calc. | Tambahkan utilitas `App\Support\Csv::safeCell()`/`safeRow()` yang menambahkan prefix `'` pada sel berpotensi rumus dan gunakan di `ReportController::export()` serta `OrderController::export()`. | `app/Support/Csv.php`, `app/Http/Controllers/Admin/ReportController.php`, `app/Http/Controllers/Admin/OrderController.php` |
| `SEC-07` | **Low** | **Normalisasi email profil & rotasi ID sesi saat ganti kata sandi.** `CustomerProfileController::update()` tidak menormalisasi email sebelum validasi `unique`, dan `updatePassword()` belum memanggil `session()->regenerate()`. | Normalisasi `mb_strtolower(trim($email))` sebelum validasi pada `update()`, serta panggil `$request->session()->regenerate()` setelah ganti kata sandi. | `app/Http/Controllers/CustomerProfileController.php` |
| `SEC-08` | **Low** | **Validasi skema `hosted_url`, HTML mentah di instruksi DOIT, & sisa `checkout_rates_address` di sesi.** `orders/show.blade.php` merender `metadata.hosted_url` tanpa validasi skema `http/https`, `DoitPaymentGateway::instructions()` menyisipkan tag `<a href>`/`<small>` di dalam string yang dirender `<pre>{{ ... }}</pre>`, dan `CheckoutController::store()` tidak menghapus `checkout_rates_address`. | Validasi skema `http/https` untuk `hosted_url` pada view dan gateway, ubah `instructions()` menjadi plain text rapi, serta hapus `checkout_rates_address` setelah pesanan berhasil dibuat. | `resources/views/orders/show.blade.php`, `app/Services/Payment/DoitPaymentGateway.php`, `app/Http/Controllers/Storefront/CheckoutController.php` |

---

## 3. Kontrol Keamanan yang Sudah Baik (Terverifikasi)

- **Pemisahan guard & tabel:** `customers` terpisah sepenuhnya dari `users` (admin); akun pelanggan tidak dapat lolos middleware `admin`.
- **Admin RBAC (`EnsureAdmin` + `User::canManage()`):** seluruh rute `/admin/*` terproteksi sesuai peran (`admin`, `admin_produk`, `admin_pesanan`, `admin_layanan`), termasuk penolakan otomatis bagi admin dengan `is_active = false`.
- **Proteksi IDOR pelanggan:** `CustomerAddressController` membatasi semua aksi ke `customer_id`, `OrderStatusController` menolak pelanggan berbeda dengan HTTP `404`, dan `CartController` membatasi mutasi ke keranjang sesi aktif.
- **Harga & stok server-side:** `CheckoutService` membaca ulang harga varian, diskon voucher (dengan `lockForUpdate` + atomic conditional `UPDATE`), dan ongkir terikat fingerprint alamat dari server.
- **Upload & path traversal:** bukti transfer disimpan pada disk privat `local` dengan validasi MIME (`jpg,jpeg,png,pdf`, maks `5MB`), gambar produk/event/banner divalidasi `mimes:jpg,jpeg,png,webp`, dan `ProductImageDelivery` memakai `realpath()` containment check.
- **Output Blade & query SQL:** hanya 3 penggunaan `{!! !!}` (seluruhnya output internal SEO/directory yang terkontrol) dan seluruh query raw memakai binding parameter / agregat statis.
- **Konfigurasi sesi & webhook DOIT.id:** `http_only => true`, `same_site => 'lax'`, serta verifikasi HMAC-SHA256 + timestamp tolerance (`300s`) dan `hash_equals()` pada `DoitPaymentGateway::verifyWebhook()`.

---

## 4. Hasil Pengujian & Regresi

| Suite / Perintah | Hasil |
| --- | --- |
| `vendor/bin/phpunit` (PHP `8.4.15`, SQLite `planet_shoes_testing`, termasuk `SecurityAuditTest` baru) | **148 / 148 PASS** (`542.757` assertions, `01:15.404`) |
| `npm run build` | **PASS** (`4.59s`) |
| `npm test` (`tests/Frontend/*.test.mjs`) | **101 / 101 PASS** (`fail: 0`) |
| `npm run build:vercel` | **PASS** |
| `npm run test:vercel` & `npm run test:smoke` | **1 / 1 PASS** masing-masing |
| `node --test tests/Browser/policies.mjs` | **1 / 1 PASS** (`5016.3ms`) |

---

## 5. Checklist Wajib Sebelum Rilis Produksi

- `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true` di balik HTTPS aktif (agar cookie sesi dan header HSTS berjalan).
- `PAYMENT_MOCK_ENABLED=false`, `DOIT_ENABLED=true` dengan `pb_live_` key & `DOIT_WEBHOOK_SECRET` kuat, serta `SHIPPING_PROVIDER=biteship` dengan secret webhook kuat.
- Uji smoke end-to-end dengan MySQL produksi, sandbox/live DOIT.id, Biteship, dan SMTP email asli.
