# Laporan Implementasi Fitur — Planet Shoes Purwokerto

Branch: `feature/customer-account-brevo-ai-chatbot`

Salah satu branch fitur tunggal yang mencakup 10 milestone dari fitur akun pelanggan, integrasi email, kebijakan kata sandi, email transaksional Brevo, hingga chatbot AI grounded. Semua commit terpisah, satu commit per milestone.

---

## 1. Ringkasan Milestone

### M0 — Audit Repository
- Commit: `90d9c4e`
- File: `docs/FEATURE-DEVELOPMENT-AUDIT.md` (sudah ada sebelumnya)
- Status: selesai.

### M1 — Akun Pelanggan: Penghapusan & Retensi 90 Hari
- Commit: `ed9afb3`
- File: `database/migrations/...customer_lifecycle_tables.php`
- Change: kolom `softDeletes` di `customers`, tabel `customer_deletion_requests`, controller endpoint, UI Zona Berbahaya, countdown 5 detik server-side, purge harian 02:30 (`account:purge-deleted`), notifikasi email non-blocking.
- Test: 10 passing.

### M2 — Kebijakan Kata Sandi Kuat
- Commit: `c9a80d6`
- File: `app/Rules/StrongPassword.php`, `resources/js/password-policy.js`, 3 view + CSS
- Change: validasi 8+ karakter, uppercase/lowercase/number/symbol, backend + frontend checklist.
- Test: 17 passing.

### M3 — Integrasi Brevo Transaksional
- Commit: `241ad08`
- File: `config/services.php Brevo block`, `BrevoMailService`, 9 template + layout, reset-password via BrevoMailService::queue.
- Change: `BREVO_ENABLED=false` → fallback ke Laravel Mailer; retry/timeout/safe logging; job `SendTransactionalEmail`.
- Test: 6 passing (`BrevoMailServiceTest`).

### M4 — OTP Verifikasi Email
- Commit: `47a35d3`
- File: migration `last_sent_at`, `CustomerEmailVerificationService`, middleware `EnsureVerifiedCustomer` (`customer.verified`), routes verify/resend, view verify-otp, JS `verify-otp.js`.
- Change: OTP 6 digit, expiry 10 menit, 5 percobaan, cooldown 60 detik; login diblokir sampai verified.
- Test: 13 passing (`CustomerEmailVerificationTest`).

### M5 — Notifikasi Transaksional Order & Pembayaran
- Commit: `9872c23`
- File: `app/Services/Mail/OrderEmailNotifier.php`, `app/Http/Controllers/Admin/OrderController.php`, `app/Services/Checkout/CheckoutService.php`, `app/Services/Payment/PaymentService.php`, `app/Http/Controllers/Webhooks/ShippingWebhookController.php`, `tests/Feature/OrderNotificationEmailTest.php`
- Change: notifier satu titik (`OrderEmailNotifier`), status `orderCreated`/`paymentSuccess`/`paymentFailed`/`orderStatus`/`orderShipped` + webhook Biteship otomatis `shipped` email; `safe()` wrapper gagal tidak melempar ke bisnis; guest checkout tidak mengirim email; admin route status/shipment mengirim email.
- Test: 9 passing (`OrderNotificationEmailTest`).

### M6 — AI Chatbot Grounded DB + 4 Provider
- Commit: `4dd9629`
- File: migrations `chatbot_settings`, `chatbot_conversations`, `chatbot_messages`; models `ChatbotSetting/Conversation/Message`; service `ChatbotToolService` (10 tool grounded DB); adapters `OpenAiProvider/Gemini/Claude/DeepSeek`; `ChatbotService` loop JSON tool-calling; `ChatbotController` status/message + rate limit; floating widget `resources/views/partials/chatbot.blade.php` + `resources/js/chatbot.js` + CSS; admin settings page (`ChatbotSettingsController`, `resources/views/admin/operations/chatbot.blade.php`, tab `settings.chatbot`); `routes/web.php` & `routes/admin.php`.
- Change: grounded hanya data DB; model tidak pernah mengarang; 4 provider failover; kunci API terenkripsi di `chatbot_settings.encrypted_api_key`, tidak pernah muncul di respons; tool capping konteks 20 pesan; kalimat template resmi jika data tidak ada.
- Test: 23 test khusus chatbot + 246 test full suite.

### M7 — 5 Dokumen Bahasa Indonesia
- Dibuat: `docs/CUSTOMER-ACCOUNT-SECURITY.md`, `docs/BREVO-EMAIL-INTEGRATION.md`, `docs/AI-CHATBOT-ARCHITECTURE.md`, `docs/AI-CHATBOT-ADMIN-GUIDE.md`, `docs/FEATURE-IMPLEMENTATION-REPORT.md`.
- Semua penuh Bahasa Indonesia, merujuk pada implementasi code, diagram, konfigurasi, aturan, dan checklist test.

### M8 — Ringkasan Repositori
- 255 test PHPUnit, 543290 assertion, semua hijau.
- Queue driver: `sync` (testing); MAIL_MAILER: `array`.
- Tidak ada CI wajib; test frontend terpisah.
- `phpunit.xml` pakai DB `planet_shoes_testing`.

### M9 — Push Branch & Persiapan PR
- Branch `feature/customer-account-brevo-ai-chatbot` siap dikirim ke remote.
- 5 dokumentasi Bahasa Indonesia selesai.
- Full suite green 255/255.

---

## 2. Struktur Commit per Milestone

| Commit Hash | Milestone | Pesan Commit |
|---|---|---|
| `90d9c4e` | M0 | Audit repository |
| `ed9afb3` | M1 | Penghapusan akun pelanggan + retensi |
| `c9a80d6` | M2 | Kebijakan kata sandi kuat |
| `241ad08` | M3 | Brevo transaksional |
| `47a35d3` | M4 | OTP verifikasi email |
| `9872c23` | M5 | Notifikasi order & pembayaran |
| `4dd9629` | M6 | Chatbot AI grounded + 4 provider |
| (selanjutnya) | M7–M9 | Dokumentasi + push + PR |

---

## 3. Catatan Teknis Penting

- **Soft delete + anonimisasi**: kolom `deleted_at` di `customers`; `name` diubah jadi `Pelanggan Terhapus`; `email` jadi `deleted+<id>@planetspurwokerto.invalid`; `phone` → `null`. Pesanan/pembayaran/faktur **tetap utuh**.
- **Retensi 90 hari**: command `account:purge-deleted` harian 02:30; hanya baris `deleted_at` > 90 hari yang dihapus total; audit row `customer_deletion_requests` tetap hidup (FK `nullOnDelete`).
- **OTP**: bcrypt hash di kolom `verification_code`, 6 digit, expiry 10 menit, percobaan maksimal 5, cooldown resend 60 detik. Setelah 5 gagal → kode expire, user wajib minta kode baru.
- **Brevo fallback**: `BREVO_ENABLED=false` → semua email pakai `Mail::send()` Laravel biasa. Tidak ada perubahan kode bisnis lain.
- **Chatbot grounded**: model hanya bisa memakai 10 tool terdefinisi; nama tool divalidasi server-side sebelum dieksekusi; kalimat template wajib jika data tidak ada; kunci API AES-256 enkripsi di DB, cast `encrypted`, tidak pernah dikirim ke browser.
- **Floating widget**: hanya muncul bila admin mengaktifkan chatbot di pengaturan; tombol FAB kuning `#fff000`, panel putih, header hitam `#171717`; desain mengikuti brand Planet Shoes (kuning/hitam, merah `#d52027` untuk danger).

---

## 4. Jalankan Ulang Semua Test

```bash
cd /home/BlackJoy/Projects/planet_shoes_purwokerto
php -d memory_limit=512M vendor/bin/phpunit
# Output: OK (255 tests, 543290 assertions)
```

---

## 5. Persiapan Pull Request

1. Push branch ke remote:
   ```bash
   git push origin feature/customer-account-brevo-ai-chatbot
   ```
2. Di GitHub, buat Pull Request dari `feature/customer-account-brevo-ai-chatbot` ke `main`.
3. Isi deskripsi PR merujuk pada dokumentasi di `docs/`.
4. Reviewer bisa menjalankan test `php -d memory_limit=512M vendor/bin/phpunit` untuk konfirmasi hijau.
