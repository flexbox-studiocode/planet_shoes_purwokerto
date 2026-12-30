# Konfigurasi Email Lokal — Brevo & Troubleshooting

Dokumen ini menjelaskan cara mengonfigurasi dan mendiagnosis pengiriman email
transaksional Planet Shoes di lingkungan **lokal / development**.

> Jangan pernah menempelkan nilai API key, secret, atau password ke dokumen,
> commit, log, atau tiket. Lihat bagian "Keamanan" di bawah.

---

## 1. Arsitektur singkat

Semua email transaksional (OTP verifikasi, reset password, welcome, status
pesanan, pembayaran, pengiriman, pengaduan, penghapusan akun) dikirim lewat
**satu pintu**:

```
BrevoMailService (app/Services/Mail/BrevoMailService.php)
        │
        ├── sendDetailed()  → HTTP POST /v3/smtp/email (Brevo API)
        │        └── fallback → Laravel Mailer bila BREVO_ENABLED=false / key kosong
        │
        └── queue() → SendTransactionalEmail (Job, ShouldQueue)
                          └── render view emails.<template> → sendDetailed()
```

- `BrevoMailService` adalah satu-satunya gateway. Jangan membuat jalur email kedua.
- `SendTransactionalEmail` merender template di dalam job (payload queue kecil).
- Status pengiriman jujur: `queued` → `handed_to_provider` → (opsional `delivered`) → `failed`.

## 2. Variabel `.env` yang relevan

Salin struktur berikut ke `.env` lokal (nilai kredensial diisi manual oleh
developer, **bukan** commit):

```env
APP_ENV=local
APP_DEBUG=true
APP_URL=http://planet_shoes_purwokerto.test

# Fallback mailer Laravel — "log" TIDAK mengirim email sungguhan.
MAIL_MAILER=log
MAIL_FROM_ADDRESS="no-reply@planetshoes.id"
MAIL_FROM_NAME="Planet Shoes"

# Brevo (provider transaksional utama)
BREVO_ENABLED=true
BREVO_API_KEY=SET_LOCALLY
BREVO_SENDER_EMAIL=VERIFIED_SENDER
BREVO_SENDER_NAME="Planet Shoes"
BREVO_API_URL=https://api.brevo.com/v3
BREVO_TIMEOUT=15
BREVO_RETRIES=2

# Antrean: "sync" (langsung) atau "database" (butuh worker)
QUEUE_CONNECTION=sync
```

### Penting

- `BREVO_API_KEY=SET_LOCALLY` adalah **placeholder**. Nilai asli hanya diisi di
  `.env` mesin developer, tidak pernah di-commit.
- `BREVO_SENDER_EMAIL` **harus** alamat yang sudah terverifikasi di dashboard
  Brevo (Senders → domain authentication). Sender yang tidak terverifikasi
  menghasilkan HTTP 400/403 dari Brevo.
- `MAIL_MAILER=log` hanya menulis email ke `storage/logs/laravel.log`. Itu
  **bukan** pengiriman ke Gmail. Untuk pengiriman nyata, gunakan Brevo
  (`BREVO_ENABLED=true` + API key valid).

## 3. Queue: sync vs database

| `QUEUE_CONNECTION` | Perilaku | Perlu worker? |
|---|---|---|
| `sync` | Job dijalankan langsung saat dispatch | Tidak |
| `database` | Job disimpan di tabel `jobs` | **Ya** — `php artisan queue:work` |
| `redis` | Job disimpan di Redis | Ya — worker + Redis |

Jika memakai `database`, pastikan:

1. Tabel `jobs` & `failed_jobs` ada (`php artisan migrate`).
2. Worker berjalan: `php artisan queue:work --tries=3`.

```env
QUEUE_CONNECTION=database
```

> Tanpa worker, email akan tersimpan di tabel `jobs` tapi tidak pernah dikirim.

## 4. Diagnosis cepat

Command diagnosa read-only (tidak pernah mencetak secret):

```bash
php artisan email:diagnose
php artisan email:diagnose --json
```

Contoh keluaran:

```
Email transport   | Brevo API
Brevo             | Configured
Brevo API key     | Available (masked)
Sender email      | planetshoesdoit@gmail.com
Queue connection  | sync
Jobs table        | present (0 pending)
Failed jobs       | present (0 failed)
Config cached     | no
```

### Uji kirim OTP ke email developer (terotorisasi)

```bash
php artisan email:test-otp developer@example.com
```

- Hanya untuk alamat developer yang **terotorisasi**.
- Command **tidak** mencetak OTP ke layar/log — periksa inbox (dan folder
  Spam/Promosi) atau dashboard Brevo → Transactional → Activity.
- Melaporkan status jujur: `handed_to_provider` (2xx) atau `failed` (401/403/429/timeout).

## 5. Troubleshooting

### Email OTP tidak sampai ke Gmail, tapi email pesanan sampai

1. Jalankan `php artisan email:diagnose`. Periksa:
   - `Email transport` = **Brevo API** (bukan `Laravel Mailer (fallback: log)`).
   - `Brevo API key` = **Available (masked)**.
   - `Sender email` = alamat yang **terverifikasi** di Brevo.
2. Cek `storage/logs/laravel.log` untuk baris `Brevo: pengiriman email ditolak`
   atau `Brevo: gagal mengirim email`.
3. Cek `php artisan email:diagnose` → `Failed jobs`. Bila > 0, ada job gagal
   (mis. template hilang, provider menolak).
4. Bila `QUEUE_CONNECTION=database`, pastikan worker berjalan.

### Brevo mengembalikan 401 / 403

- 401 = API key tidak valid / tidak aktif.
- 403 = sender tidak terverifikasi / tidak punya akses kirim.
- Perbaiki di dashboard Brevo → Senders / API keys. Jangan tempel key ke log.

### Brevo mengembalikan 429

- Rate limit / kuota tercapai. Job akan di-release dengan backoff
  (60s → 300s → 900s) lalu dicoba lagi otomatis.

### Timeout / koneksi

- Perbesar `BREVO_TIMEOUT` (default 15 detik) bila jaringan lambat.
- Periksa koneksi keluar ke `api.brevo.com`.

### Config cache menahan nilai lama

```bash
php artisan config:clear
# atau
php artisan optimize:clear
```

Bila `.env` diubah tapi `email:diagnose` masih menunjukkan nilai lama, kemungkinan
`config:cache` aktif. Jalankan `config:clear`.

### Template gagal dirender / hilang

- Job akan gagal dengan log `Email transaksional: template gagal dirender`.
- Pastikan file `resources/views/emails/<template>.blade.php` ada.

## 6. Keamanan

- **Jangan pernah** mencetak API key, OTP, atau isi email ke log/stdout.
- `BrevoMailService` hanya mencatat fakta aman: status HTTP, alasan
  (`credential_access`, `rate_limit`, `api_error`, `connection`), `messageId`,
  dan subjek. Tidak ada API key, tidak ada body email, tidak ada OTP.
- OTP disimpan sebagai bcrypt hash; plaintext hanya ada di payload queue
  (dibutuhkan untuk render email) dan tidak pernah ditulis ke log/database.
- `email:test-otp` tidak pernah mencetak OTP.
- `verify-otp` email ditandai `securitySensitive` (header `X-Mailin-Tag: security`)
  agar Brevo tidak menambah click tracking pada kode.

## 7. Referensi

- `config/services.php` → blok `brevo`
- `app/Services/Mail/BrevoMailService.php`
- `app/Services/Mail/EmailDeliveryResult.php`
- `app/Services/Mail/EmailDeliveryRecorder.php`
- `app/Jobs/SendTransactionalEmail.php`
- `app/Services/Auth/CustomerEmailVerificationService.php`
- `docs/BREVO-EMAIL-INTEGRATION.md`
- `docs/QA/EMAIL-OTP-FINAL-QA.md`
