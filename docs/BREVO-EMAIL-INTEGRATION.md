# Integrasi Email Transaksional Brevo — Panduan Teknis

Branch: `feature/customer-account-brevo-ai-chatbot`
Sistem email transaksional dikelola oleh satu layanan (`BrevoMailService`) yang bisa bergeser ke `Laravel Mailer` bila kunci Brevo tidak tersedia (`BREVO_ENABLED=false`).

## 1. Layout & 9 Template

### Layout umum

`resources/views/emails/layout.blade.php`

Struktur:
- Header: logo di kiri, judul pesan di kanan.
- Body: tabel satu kolom dengan data, menggunakan `{{ $content }}`.
- Footer: teks terkecil, ikon media sosial, unsubscribe placeholer.
- Warna: kuning `#ffea00` untuk aksen, hitam `#171717` untuk teks utama.

### 9 Template Email

| Nama Template | Penggunaan | Kondisi |
|---|---|---|
| `order-created` | Email pembuatan pesanan | Ketika order dibuat (pelanggan login). |
| `order-status` | Perubahan status pesanan | Ketika admin ubah status (`StatusDiperbarui`). |
| `order-shipped` | Notifikasi pengiriman | Ketika resi terkirim (`PesananSudahDikirim`). |
| `payment-success` | Pembayaran sukses | Ketika pembayaran manual disetujui (`PembayaranPesananBerhasil`). |
| `payment-failed` | Pembayaran gagal | Ketika pembayaran tolak/expired (`PembayaranPesananGagal`). |
| `verify-email` | Verifikasi email (OTP) | Saat pelanggan verifikasi email (Brevo transactional). |
| `reset-password` | Reset kata sandi | Reset password via Brevo (`PenggunaMemintaReset`). |
| `welcome` | Selamat datang | Saat register baru. |
| `complaint` | Pengaduan | Saat pelanggan mengadukan produk/layanan. |

Template layout mewarisi Blade umum dan menggunakan `@section('content')` untuk isi. Data tiap template diberikan sebagai array asosiatif ke method `$mail->queue($template, $data, ...)`.

## 2. `BrevoMailService`

### Deskripsi

Layanan satu entitas yang:
- Mengirim email melalui API `POST /v3/smtp/email` Brevo.
- Retry otomatis 1 kali setelah 250ms jika gagal (transien waktu 3 percobaan total, backoff 60 detik antar job retry).
- Timeout HTTP 30 detik.
- Logging aman: API key tidak dicatat; hanya status HTTP dan pesan error (`HTTP {status}`).
- Fallback ke `Laravel Mailer` bila `BREVO_ENABLED=false` atau exception transport.

### Metoda Utama

| Metode | Parameter | Deskripsi |
|---|---|---|
| `queue(string $template, array $data, string $toEmail, string $subject, ?string $toName)` | template, data, email, subject, nama (opsional) | Mengirim job `SendTransactionalEmail` ke antrean. |
| `send(string $template, array $data, string $toEmail, string $subject, ?string $toName)` | sama | Alias langsung (tanpa antrean), untuk proses non-queue. |

Job `SendTransactionalEmail` menerima properti publik: `$template`, `$data`, `$toEmail`, `$subject`, `$toName`. Render view `emails.$template` di dalam job.

### Fallback

Jika `BREVO_ENABLED=false` di `.env`:
- Email dikirim melalui `Mail::send()` standar Laravel (SMTP atau array driver pengujian).
- Job `SendTransactionalEmail` tidak dispatch; notifier langsung pakai `Mail::send()`.

## 3. Retry & Timeout

- `Http::retry(1, 250, throw: false)` di `BrevoMailService::complete` → 1 kali retry setelah 250ms.
- `SendTransactionalEmail::$tries = 3` (3 kali retry antrean).
- `SendTransactionalEmail::$backoff = 60` (60 detik antrean ulang).
- Log error hanya: `Log::warning('Gagal mengantri email pesanan', ...)` — **tidak melempar exception** ke alur bisnis.

## 4. Konfigurasi `.env`

| Variabel | Deskripsi | Default |
|---|---|---|
| `BREVO_ENABLED` | Aktifkan Brevo sebagai mailer utama | `true` |
| `BREVO_API_KEY` | Kunci API Brevo (ditenkripsi di DB) | — |
| `BREVO_SENDER_NAME` | Nama pengirim | `Planet Shoes` |
| `BREVO_SENDER_EMAIL` | Email pengirim | `no-reply@planetspurwokerto.id` |
| `MAIL_MAILER` | Fallback: `array` untuk pengujian, `smtp` untuk produksi | — |
| `QUEUE_CONNECTION` | `sync` (default) atau `database` | `sync` |

## 5. Retensi & Pengelolaan

- Jika Brevo tidak aktif (`BREVO_ENABLED=false`): seluruh notifikasi via Laravel Mailer; tidak ada perubahan kode bisnis lain.
- Kunci API dienkripsi di kolom `encrypted_api_key` tabel `chatbot_settings`; bukan disimpan di `.env` mentah.
- Log error **tidak** mencakup kunci API; hanya status HTTP dan alasan kegagalan.

## 6. Ringkasan pengujian

- `tests/Feature/BrevoMailServiceTest.php` — 6 test (queue dispatch, retry, timeout, fallback ke mailer, safe logging, template rendering).
- Template semua diuji render HTML dengan data placeholder.
- `Queue::fake` menangkap job `SendTransactionalEmail` payload.
