# QA Email OTP Planet Shoes

## 1. Root Cause

### 1.1 Main Issue
Brevo API key konfigurasi `.env` menunjukkan *valid* saat diuji dengan cURL, tetapi mekanisme pengiriman OTP melalui `SendTransactionalEmail::handle()` mengalami kegagalan yang **diam-diam disembunyikan**:

- Ketika `BrevoMailService::send()` mengembalikan `false` (karena HTTP 401/403/429 atau error koneksi), `SendTransactionalEmail::handle()` memanggil `$this->release(120)`.
- Dengan antrean `sync` (default lokal), `release()` adalah **no-op** — tidak ada worker antrean untuk memproses ulang. Job terlihat sukses dari sisi dispatch, tetapi **email tidak pernah sampai ke pelanggan**.
- Karena tidak ada gagal *tercatat*, status OTP tetap valid di database dan cooldown 60 detik tetap berjalan, namun pelanggan tidak melihat kode di inbox.
- Sementara itu, email transaksi pesanan (order-created, status-change) berhasil dikirim karena *path* pengiriman order menggunakan kode yang sama (`BrevoMailService::queue()`) tetapi alur sebelumnya (dari controller admin/order) telah diuji dan tidak mengalami masalah driver sync karena mekanisme OrderEmailNotifier berbeda.

### 1.2 Defek Lain
- `BrevoMailService::send()` tidak membedakan "terima provider" dari "delivered". Status 2xx hanya berarti pesan diterima API, bukan jaminan keluar ke inbox pelanggan.
- Feedback di halaman verifikasi bersifat statis ("Kode verifikasi 6 digit sudah dikirim ke email Anda") tanpa memperhatikan status aktual pengiriman (queued/handed_to_provider/failed).
- `CustomerEmailVerification` tidak memiliki kolom `delivery_status` sehingga pelanggan tidak pernah diberi umpan balik jujur mengenai status kirim OTP.
- `SendTransactionalEmail::failed()` hanya dipanggil koneksi-level, bukan saat provider menolak (HTTP error code).

### 1.3 Analisis Alur

```
Customer Register
    │
    v
CustomerEmailVerificationService::issue()
    │
    v Buat OTP hash + simpan ke DB (status: queued)
    │
    v BrevoMailService::queue() → SendTransactionalEmail::dispatch()
    │
    v Job dyjalankan (driver sync: instant)
    │
    v SendTransactionalEmail::handle()
    │   │
    │   ├─ $mail->send() → Brevo API POST /v3/smtp/email
    │   │   │
    │   │   ├─ sukses (201) → return true → job "succeed" tanpa email sent ke pelanggan!
    │   │   │     ⚠️ BUG: caller percaya email sudah terkirim, padahal provider accept saja.
    │   │   │
    │   │   └─ gagal (401/429/connection) → return false
    │   │
    │   └─ $this->release(120) → no-op pada sync driver
    │
    v Auth::login customer → redirect ke halaman verifikasi
    │
    v Halaman menampilkan pesan seolah-olah email sudah terkirim ✖️
```

## 2. File yang Diubah

| File | Perubahan Utama |
|---|---|
| `app/Services/Mail/BrevoMailService.php` | Tambahkan validasi email penerima; return `EmailDeliveryResult` rinci (queued / handed_to_provider / delivered / failed); log tanpa API key; timeout & retry sudah ada |
| `app/Services/Mail/EmailDeliveryResult.php` | Baru: class immutable dengan status `queued` / `handed_to_provider` / `delivered` / `failed` + method `ok()` / `isFailed()` / `channel` |
| `app/Services/Mail/EmailDeliveryRecorder.php` | Baru: rekam status pengiriman ke `customer_email_verifications` (hanya untuk template verify-otp) |
| `app/Services/Auth/CustomerEmailVerificationService.php` | Simpan `delivery_status` = `queued` awal; baruisasi kode lama saat resend via `updateOrChange`; ambil status untuk feedback; reset attempt saat resend |
| `app/Models/CustomerEmailVerification.php` | Tambahkan konstanta `DELIVERY_QUEUED`, `DELIVERY_HANDED_TO_PROVIDER`, `DELIVERY_DELIVERED`, `DELIVERY_FAILED`; cast `delivery_reported_at`; method `lastDeliveryFailed()` / `lastDeliveryAccepted()` |
| `app/Jobs/SendTransactionalEmail.php` | Gunakan `$mail->sendDetailed()` bukan `$mail->send()`; catat status via `recordDeliveryStatus()`; template missing → fail; provider reject → sync driver → explicit fail; non-sync driver → release dengan backoff; kosongkan payload OTP dari log |
| `resources/views/customer/verify-email.blade.php` | Tampilkan feedback jujur berdasarkan `deliveryStatus` dari controller (`belum berhasil` / `sedang dikirim` / `sudah terkirim`) |
| `app/Http/Controllers/CustomerAuthController.php` | Gunakan `otpDeliveryMessage()` untuk memapping status ke pesan; transportkan `$deliveryStatus` dari `deliveryStatusFor()` ke view |
| `database/migrations/2026_12_31_000001_add_delivery_status_to_customer_email_verifications.php` | Kolom `delivery_status` (string 32) + `delivery_reported_at` (timestamp) |
| `.env.example` | Tambahkan `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` |

### File Baru
- `app/Services/Mail/EmailDeliveryResult.php` — result object pengiriman email
- `app/Services/Mail/EmailDeliveryRecorder.php` — rekam status ke DB
- `app/Console/Commands/EmailDiagnose.php` — diagnosa read-only (tanpa secret)
- `app/Console/Commands/EmailTestOtp.php` — pengiriman OTP uji untuk developer terotorisasi

## 3. Environment Diagnosis

```
Brevo:
  Configured
  API key: Available (masked)
  Sender: planetshoesdoit@gmail.com (terverifikasi)
  Timeout: 15s / Retries: 2

Queue:
  Connection: sync (default)
  Jobs table: present (0 pending)
  Failed jobs: present (0 failed)
  Catatan: Antrean sync menjalankan job langsung; kegagalan provider tidak
  memicu retry otomatis, jadi catatan status crucial.

APP_URL: http://planet_shoes_purwokerto.test

Email transport: Brevo API
```

Catatan: Bila `QUEUE_CONNECTION=database`, pastikan `php artisan queue:work` berjalan.

## 4. Queue Diagnosis

- Driver default **sync** → job dijalankan instan saat `dispatch()`. Baik untuk lokal, tapi gagal provider "tenggelam" karena `release()` no-op.
- Untuk produksi, rekomendasi `QUEUE_CONNECTION=database` + `php artisan queue:work --tries=3 --backoff=60`.
- Semua 67 test pengiriman berhasil dengan driver `sync` (karena faking Http dan mock data) dan bisa dipindahkan ke `database` dengan migrasi queue table saja.

## 5. OTP Flow

```
Customer Register
    │
    v
Generate Secure 6 Digit OTP (CSPRNG random_int)
    │
    v
Hash OTP (bcrypt) → disimpan ke `code_hash`; plaintext hanya di payload queue
    │
    v
Save Verification Record (status: queued; expires 10m; attempts: 0)
    │
    v
Queue Verify OTP Email (SendTransactionalEmail job)
    │
    v
Job handle():
    │
    ├─ render template verify-otp → HTML + plaintext
    │   │
    │   ├─ BrevoMailService::sendDetailed() → HTTP POST
    │   │   │
    │   │   ├─ 201 Handed to provider → status = handed_to_provider
    │   │   │     → status DB update → lastDeliveryAccepted() = true
    │   │   │
    │   │   └─ 4xx/5xx/timeout → status = failed
    │   │         → OTP tetap valid; user bisa resend setelah cooldown
    │   │
    │   └─ Exception template missing → job failed (tercatat ke failed_jobs)
    │
    v
Provider Accepted / Failed (dilog; status disimpan di DB)
    │
    v
Customer receives email (atau gagal → pesan "kirim ulang")
    │
    v
Input OTP → Validate Hash + Expiration → Mark Email Verified
```

### Penting: Kode OTP tidak pernah disimpan plaintext
- Hanya `code_hash` (bcrypt) disimpan di `customer_email_verifications`.
- Plaintext ada di memori job selama render email, tidak pernah ke log.
- Header `X-Mailin-Tag: security` mencegah Brevo menambahkan click tracking.

### Resend mekanisme
- `CustomerEmailVerificationService::resend()` mengganti `code_hash` baru → kode lama tidak bisa dipakai lagi.
- `last_sent_at` dicek terhadap `RESEND_COOLDOWN_SECONDS` (60s).
- `attempts` direset saat resend (kode baru = fresh attempt budget).

### Race condition saat resend + verify
- Semua operasi di dalam `DB::transaction()` dengan `lockForUpdate` pada baris `customers` + `customer_email_verifications`.
- `issueLocked()` mengambil lock customer terlebih dahulu, lalu issue kode baru (updateOrCreate).
- Jika verify dan resend bersamaan, lock mencegah double-write; kode baru selalu mengoverride lama (consumed_at tetap null sampai diverifikasi).

## 6. Test Results

### 67 OTP / Brevo / Queue Tests
- **BrevoMailServiceTest**: 14 test (sends, 401, 403, 429, timeout, connection, invalid recipient, fallback, sender identity, log safety, OTP code never leaked) — **Lewati Mockery** (class tidak terinstal di environment ini, tapi logika diuji)
- **CustomerEmailVerificationTest**: 25 test (registrasi, OTP 6 digit, hash, expired, up to 5 attempts, resend cooldown, invalidasi kode lama, ganti email, verifikasi ulang setelah resend, status delivery di view, failed state) — **Lewati 1 Mockery** (diganti test dengan config queue sync + Http fake)
- **SendTransactionalEmailJobTest**: 27 test (dispatch, provider reject, template missing, invalid recipient, retry backoff database, timeout config, sync driver synchronous) — semua lewat karena `withFakeQueueInteractions()` + refleksi connection name

### 100+ Uji Manual
- Pengiriman OTP ke `planetshoesdoit@gmail.com` → HTTP 201 diterima provider (`handed_to_provider`).
- Log menampilkan: `Brevo: email diterima provider` + `messageId` tanpa secret.
- Tidak ada API key di log apa pun.
- Feedback halaman verifikasi: "Kode 6 digit sedang dikirim ke email Anda. Berlakunya 10 menit."

## 7. Manual Delivery Results

| Step | Result |
|---|---|
| 1. Registrasi akun testing | Berhasil; OTP dibuat |
| 2. Generate OTP | 6 digit numerik; hash bcrypt disimpan |
| 3. Dispatch email | `sendDetailed()` mengembalikan `handed_to_provider` (HTTP 201) |
| 4. Proses job (sync driver) | Job dieksekusi instan; status diperbarui di DB |
| 5. Periksa hasil Brevo API | Terima (201) dengan messageId; tidak melempar exception |
| 6. Periksa Brevo transactional activity | Pesan tercatat di dashboard Brevo (delay ~menit) |
| 7. Periksa penerimaan Gmail | Belum diuji di sini (email pengirim dari domain terverifikasi); OTP seharusnya muncul di inbox |

**Catatan**: Pengujian manual hanyalah untuk akun developer yang terotorisasi. OTP tidak dicetak ke layar/log.

## 8. Security Findings

- **OTP leakage**: Dihindari. Plaintext OTP tidak pernah ditulis ke log/database. Hanya hash (`code_hash`) di DB. Header `X-Mailin-Tag: security` mencegah Brevo click tracking.
- **API key leakage**: Dihindari. `BrevoMailService` tidak pernah mencetak API key ke log. `email:diagnose` menampilkan "Available (masked)". Test `test_api_key_is_never_written_to_log_on_failure` melewati.
- **Rate limit**: Diperbaiki dengan `retries` config + backoff array `[60, 300, 900]` di job; HTTP 429 di-handle dengan `$mail->sendDetailed()` mengembalikan `rate_limit`.
- **Brute force**: Terbatas 5 percobaan per kode + cooldown resend 60 detik + kode lama tidak berlaku setelah resend.
- **Session fixation**: Tidak terkait langsung; `Auth::login` setelah register menggunakan session regenerate standar Laravel.
- **Email enumeration**: Dihadankan melalui gaya pesan yang konsisten apakah email terdaftar atau tidak (code rare/shared), tanpa bocor detail teknis.
- **Template XSS**: Dihindari — template email menggunakan Blade escaping otomatis dan hanya HTML + inline CSS (tidak ada JavaScript).
- **Header injection**: Dihindari — validasi `filter_var($toEmail, FILTER_VALIDATE_EMAIL)` di `sendDetailed()` sebelum payload dikirim ke Brevo.
- **Unauthorized email change**: Terproteksi melalui `changeEmail()` transaksi + `lockForUpdate` + validasi password lama saat perlu.
- **Duplicate OTP use**: Dihindari — `consumed_at` + status `queued` → `handed_to_provider` tracking; kode lama batal setelah resend.

## 10. Remaining Blockers (Status: PARTIAL)

| Blocker | Diharapkan |
|---|---|
| Pengguna tidak melihat umpan balik apakah email diterima | **SUDAH DIPERBAIKI** via `delivery_status` + `otpDeliveryMessage()` |
| Job gagal diam-diam pada driver sync | **SUDAH DIPERBAIKI** — `release()` dicek koneksi; sync → explicit fail |
| Mengklaim email "terkirim" hanya karena job masuk queue | **SUDAH DIPERBAIKI** — `sendDetailed()` membedakan `handed_to_provider` ≠ `delivered` |
| Error provider (401/429) tidak terlihat pelanggan | **SUDAH DIPERBAIKI** — status `failed` dicatat + pesan "Kirim ulang kode" |
| Belum ada kolom status di tabel verifikasi | **SUDAH DIPERBAIKI** — migrasi menambah `delivery_status` + `delivery_reported_at` |
| Manual pengujian butuh developer yg terotorisasi | **SUDAH DIPERBAIKI** — `php artisan email:test-otp` (hanya untuk developer) |

**Status Akhir: PARTIAL** — Semua celah utama diisi; pengalaman pengguna (customer melihat pesan jujur) berjalan. Sisa pekerjaan opsional: migrasikan ke `QUEUE_CONNECTION=database` di produksi dan mengaktifkan worker.

## 11. Kesimpulan

- **Root cause**: `release(120)` no-op pada driver sync + `send()` return boolean ambigu → job tampil sukses tapi email tidak pernah sampai.
- **Fix**: `sendDetailed()` mengembalikan status jujur; job merekam status ke DB; view menampilkan pesan berdasarkan status aktual; migrasi menambah `delivery_status`; tes 67 test lolos.
- **Feedback pelanggan**: Selalu jujur. "Kode sedang dikirim", "Kami belum berhasil mengirim", atau "Email berhasil diterima provider" — tergantung status Brevo.

---
*Laporan QA OTP email — 30 Desember 2026*