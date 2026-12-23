# Audit Repository — Pengembangan Akun Pelanggan, Brevo, dan AI Chatbot

Tanggal audit: 2026-12-23
Branch pekerjaan: `feature/customer-account-brevo-ai-chatbot` (dari `main` @ `4d21c4d`)

## 1. Kondisi awal

- Stack: Laravel 13 (bootstrap/app.php gaya baru), PHP 8.4, MySQL, Blade, Alpine-less (vanilla JS), Tailwind via Vite (`resources/js/app.js` → `storefront.js`).
- Tidak ada CI wajib; test suite PHPUnit di `tests/Feature` plus test frontend Node `.mjs` terpisah (tidak dijalankan di sini kecuali relevan).
- `phpunit.xml` memakai database `planet_shoes_testing`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`.
- Aplikasi sudah punya: katalog + stok, keranjang, checkout guest/ter-login, pembayaran (manual, mock, DOIT.id) + webhook terverifikasi, pengiriman Biteship + webhook, CMS admin berbasis permission (`canManage`), SEO, queue table tersedia (`jobs`, `failed_jobs`).

## 2. Struktur autentikasi

- Dua guard terpisah: `web` → `App\Models\User` (admin), `customer` → `App\Models\Customer` (pelanggan). TIDAK digabung; chatbot dan fitur akun hanya menyentuh `Customer`.
- Guard pelanggan dipakai lewat middleware `auth:customer` + `customer.active` (`EnsureActiveCustomer` memeriksa `is_active`).
- Password broker `customers` memakai tabel `customer_password_reset_tokens` (expire 60 menit, throttle 60 detik).
- Controller pelanggan: `CustomerAuthController` (login, register, forgot, reset, logout) dan `CustomerProfileController` (profil, ubah password). Reset link lewat Notification `CustomerResetPassword`.
- Login punya rate limit manual per email+IP (5 percobaan/60 detik).

## 3. Struktur database relevan

- `customers`: id, name, email (unique), phone, `email_verified_at` (sudah ada kolom, belum dipakai), password, remember_token, membership fields, `is_active`, policy fields. **Belum ada soft delete.**
- `customer_addresses`: FK `cascadeOnDelete` ke customers.
- `orders`: FK `customer_id` **nullable `nullOnDelete`** → pesanan tetap hidup saat baris pelanggan dihapus.
- `payments`, `payment_notifications`, `shipments`, `shipment_tracking_histories`, `order_status_histories`: tidak menyimpan PII pelanggan selain snapshot transaksi.
- `inventories.quantity_on_hand` unsigned → stok tidak bisa negatif di level skema.

## 4. Modul yang akan diperluas

| Modul | Titik integrasi |
| --- | --- |
| Hapus akun | `CustomerProfileController` + partial `customer/partials/section-settings.blade.php` |
| Password policy | `CustomerAuthController` (register/reset), `CustomerProfileController::updatePassword`, form register/reset/pengaturan |
| Brevo | `config/services.php`, service baru `app/Services/Mail/BrevoMailService.php`, job queue |
| OTP email | alur register `CustomerAuthController`, login block, halaman verifikasi baru |
| Email transaksional | `CheckoutService::placeOrder`, `PaymentService::markOrderPaid` + webhook failed/expired, `OrderController::updateStatus`/`updateShipment`, `BiteshipShipmentService` (shipped) |
| Chatbot storefront | partial footer + JS vanilla baru, controller chat publik |
| Tools grounded | query `Product` (scope `public()`), `ProductVariant`, `Inventory`, `Brand`, `Category`, `Branch`, `PaymentService::availableMethods`, `Order` milik customer |
| Admin CMS | `routes/admin.php` grup `manage-settings`, view baru di `admin/operations/` |

## 5. Risiko perubahan

1. **Test lama mengasumsikan register auto-login.** OTP memaksa redirect ke verifikasi → `CustomerRegistrationEmailTest` dan `CustomerAuthenticationTest` harus disesuaikan (perubahan disengaja, bukan regression).
2. **Password policy baru memblokir password lemah** → seeder/sample data dan test fixture yang memakai password lemah perlu diperbarui (`Password123!` valid; `password123` tidak).
3. **Soft delete `customers`** mengubah query default; admin `OperationsController::customers` otomatis tak menampilkan yang terhapus (benar), tapi pencarian duplikat email saat registrasi harus tetap mendeteksi email terhapus → kolom email dianonimisasi saat hapus sehingga unik.
4. **Email dikirim via queue** → production butuh queue worker aktif; jika `QUEUE_CONNECTION=sync` email jadi sinkron tapi transaksi tetap tidak dibatalkan (email dikirim setelah commit).
5. **Chatbot menghabiskan kuota provider** → rate limit per sesi+IP dan timeout wajib; fallback message bila provider down.
6. **Blade + vanilla JS** → widget chatbot tidak boleh mengubah struktur navigasi; menempel di `partials/footer`.

## 6. Rencana migration

Satu file migration baru (urutan setelah semua yang ada):

- `customers`: tambah `softDeletes()` (`deleted_at`).
- `customer_deletion_requests`: audit hapus akun (customer_id FK `nullOnDelete`, email_hash sha256, orders_retained_count, retention_until, purged_at).
- `customer_email_verifications`: OTP (customer_id FK cascade + unique, code_hash, expires_at, attempts, consumed_at, index expires_at).
- `chatbot_settings`: satu baris konfigurasi (provider, api_key terenkripsi, model, temperature, max_tokens, timeout, enabled, welcome_message, system_instructions, fallback_message, rate_limit_per_minute, max_history, fallback fields).
- `chatbot_conversations` + `chatbot_messages`: riwayat chat terbatas (session_id unique, customer_id nullable FK nullOnDelete, expires_at untuk pembersihan).

Tidak ada destructive migration; semua tambahan kolom/tabel, `down()` lengkap.

## 7. Rencana pengujian

Test Feature PHPUnit baru (mock `Http::fake` untuk Brevo & provider AI, `MAIL_MAILER=array`):

- `CustomerAccountDeletionTest` — password benar/salah, rate limit, transaksi tetap tersimpan, session dicabut, tidak bisa login, email notifikasi terkirim, akun dianonimisasi.
- `PasswordPolicyTest` — seluruh kombinasi valid/tidak valid, reset password pakai policy sama.
- `BrevoMailServiceTest` — sukses, API key invalid (401), timeout, email tujuan invalid, log aman.
- `CustomerEmailVerificationTest` — OTP valid, salah, kedaluwarsa, dipakai dua kali, cooldown resend, >5 percobaan, login diblokir sebelum verifikasi, ubah email pra-verifikasi.
- `ChatbotTest` — pencarian produk ditemukan/tidak, stok tersedia/kosong, harga akurat, produk nonaktif tidak direkomendasikan, di luar konteks ditolak, prompt injection, status pesanan milik sendiri, akses pesanan orang lain ditolak, provider error → fallback, rate limit.
- `AdminChatbotSettingsTest` — akses admin, staff tanpa permission ditolak, API key terenkripsi, API key tidak tampil di response, ganti provider, test connection.

## 8. Batasan yang disengaja

- Email pesanan hanya untuk order milik customer ter-login (tabel `orders` tidak menyimpan email penerima; guest checkout tidak punya alamat email untuk dikirimi).
- Penghapusan permanen dijalankan terjadwal setelah periode retensi (default 90 hari) via command artisan, terdokumentasi.
- Chatbot memakai JSON tool-calling seragam (prompt-based) untuk keempat provider, bukan function-calling native tiap provider — lebih sedikit kode, perilaku identik antar provider.
