# SECURITY REPORT — Planet Shoes Purwokerto

**Branch:** `feature/planet-shoes-full-implementation`
**Tanggal:** 2026-12-31

## Ringkasan Kontrol Keamanan

| Area | Status | Implementasi |
|---|---|---|
| **Authentication** | Terproteksi | Guard `customer` terpisah dari `web` (admin). Rate limiting pada login, registrasi, verifikasi OTP, reset password, dan endpoint sensitif. |
| **Authorization & RBAC** | Diperkuat | Middleware `admin:<ability>` pada seluruh route admin. Manajemen role (`/admin/settings/roles`) khusus Super Admin; Super Admin dicegah menonaktifkan akun sendiri. |
| **Branch Isolation (IDOR)** | Diperkuat | `BranchScope::authorize()` memblokir akses lintas cabang (HTTP `403`) untuk order, bukti pembayaran, shipment/retry, pengaduan (fixed: `branch_id` kini diisi otomatis), dan retur/penukaran. Session switcher dibersihkan untuk non-Super Admin. |
| **CSRF** | Terproteksi | Seluruh form POST/PUT/DELETE menggunakan `@csrf`; hanya webhook resmi (`/webhooks/*`) yang dikecualikan dengan verifikasi signature. |
| **XSS** | Terproteksi | Blade escaping (`{{ }}`) digunakan untuk input pengguna, alasan penolakan, catatan konsultasi WA, dan riwayat tiket. |
| **SQL Injection** | Terproteksi | Eloquent query builder & parameter binding; tidak ada interpolasi input mentah ke SQL. |
| **Mass Assignment** | Terproteksi | `$fillable` eksplisit pada seluruh model baru dan existing. |
| **File Upload Security** | Diperkuat | Validasi ukuran (maks 5 MB), ekstensi, dan **MIME type asli server-side** pada bukti pembayaran (`payment-proofs/`), lampiran pengaduan (`complaints/`), dan upload QRIS (`payment-assets/`). Disimpan dengan UUID filename pada disk private `local` dan dikirim dengan `X-Content-Type-Options: nosniff`. |
| **Webhook Security** | Diperkuat | Verifikasi signature header (`X-Biteship-Signature` / `PayBridge-Signature`), deduplikasi event ID, dan penanganan aman `unknown_event` pada Biteship & DOIT.id. |
| **Sensitive Data Exposure** | Diperkuat | `AuditLogService::redact()` menyamarkan password, token, secret, api_key, signature, authorization, card, cvv, otp sebelum disimpan ke `audit_logs` atau `shipment_api_logs`. |
| **Audit Logging** | Baru | Ledger immutable `audit_logs` mencatat login/logout admin, pembuatan/perubahan role, perubahan QRIS/rekening, reservasi/commit/release stok, upload/approval/rejection/rekonsiliasi pembayaran, pembuatan/retry shipment, pengaduan, retur/penukaran, dan kebijakan retur. |

## Catatan Penguatan Tambahan untuk Production

- Pastikan `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, dan `PAYMENT_MOCK_ENABLED=false`.
- Pastikan `DOIT_ENABLED=false` setelah cutover ke pembayaran manual (kecuali masih diperlukan untuk rekonsiliasi transaksi historis).
- Jangan mengekspos `storage/app/private` pada konfigurasi web server Nginx.
