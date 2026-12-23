# Keamanan Akun Pelanggan — Panduan Teknis

Branch: `feature/customer-account-brevo-ai-chatbot`
Dokumen ini menjelaskan desain keamanan akun pelanggan: verifikasi email OTP, kebijakan kata sandi kuat, dan penghapusan akun dengan retensi 90 hari.

## 1. Ringkasan

Tiga lapis keamanan akun baru:

1. **Verifikasi email OTP** — pelanggan baru wajib verifikasi email sebelum bisa memakai fitur akun (checkout tetap boleh).
2. **Kebijakan kata sandi kuat** — 8+ karakter, wajib huruf besar, huruf kecil, angka, dan simbol; divalidasi di backend dan frontend.
3. **Penghapusan akun** — soft delete + anonimisasi data, retensi 90 hari, purge terjadwal.

Akun admin (`User`) dan pelanggan (`Customer`) tetap terpisah: guard `web` vs guard `customer`. Fitur ini hanya menyentuh `Customer`.

## 2. Verifikasi email OTP

### Alur

1. Registrasi → kolom `email_verified_at` kosong.
2. Pelanggan diarahkan ke halaman verifikasi; OTP 6 digit dikirim via Brevo.
3. Login: kredensial valid tapi belum verifikasi → diarahkan ulang ke halaman verifikasi (bukan ke profil).
4. OTP benar → `email_verified_at` diisi, pelanggan lanjut ke profil.

### Aturan OTP

| Aturan | Nilai |
|---|---|
| Panjang kode | 6 digit |
| Masa berlaku | 10 menit |
| Maksimum percobaan | 5 (reset per kode baru) |
| Cooldown kirim ulang | 60 detik |
| Penyimpanan | hash bcrypt di kolom `verification_code` (bukan plaintext) |

### File utama

- `app/Services/Auth/CustomerEmailVerificationService.php` — issue/verify/resend, semua aturan di atas.
- `app/Http/Middleware/EnsureVerifiedCustomer.php` — middleware alias `customer.verified` untuk fitur terlindungi.
- `routes/web.php` — grup route `customer.verify.*` (show, verify, resend) + grup pelanggan terlindungi memakai `customer.verified`.
- `resources/views/auth/verify-otp.blade.php` + `resources/js/verify-otp.js` — UI.

Keamanan: OTP selalu hash di DB; percobaan gagal dihitung dan setelah 5 kali kode hangus; resend dibatasi cooldown 60 detik; email dikirim via queue sehingga kegagalan Brevo tidak menghambat request.

## 3. Kebijakan kata sandi kuat

Aturan (class `App\Rules\StrongPassword`):

- Minimal 8 karakter
- Minimal 1 huruf besar (A–Z)
- Minimal 1 huruf kecil (a–z)
- Minimal 1 angka (0–9)
- Minimal 1 simbol (karakter non-alfanumerik)

Diterapkan di: registrasi, ubah kata sandi profil, dan reset kata sandi. Frontend menampilkan checklist syarat + meter kekuatan (`resources/js/password-policy.js`) sebagai bantuan UX, bukan pengganti validasi backend.

## 4. Penghapusan akun

### Alur

1. Pelanggan membuka **Profil → Zona Berbahaya**.
2. Klik "Hapus Akun" → modal konfirmasi dengan hitung mundur **5 detik**.
3. Setelah 5 detik, tombol "Ya, Hapus Akun Saya" aktif; klik mengirim konfirmasi.
4. **Server memaksa jendela 5 detik**: route hapus menyimpan `account_delete_confirmed_until` di session; konfirmasi hanya diterima bila sudah lewat 5 detik sejak sesi penanda dibuat. UX countdown tidak bisa diakali dari klien.
5. Akun di-soft delete + data PII dianonimkan **dalam satu transaksi DB**; riwayat pesanan/pembayaran/faktur **tetap utuh**.
6. Email konfirmasi penghapusan dikirim (non-blocking via queue).
7. Purge permanen terjadi terjadwal setelah **retensi 90 hari**.

### Data yang dianonimkan saat soft delete

| Kolom | Nilai pengganti |
|---|---|
| name | `Pelanggan Terhapus` |
| email | `deleted+<id>@planetspurwokerto.invalid` (unik, tidak bentrok) |
| phone | null |
| password | null |
| remember_token | null |

### Data yang TIDAK pernah dihapus

- `orders`, `payments`, `payment_notifications`, `invoices` — kebutuhan akuntansi/audit.
- `order_status_histories`, `shipment_tracking_histories` — jejak operasional.
- `customer_deletion_requests` — baris audit penghapusan (FK `nullOnDelete`, tetap hidup setelah purge).

### Jadwal purge

- Command: `php artisan account:purge-deleted`
- Jadwal: harian 02:30 (`routes/console.php`)
- Syarat: hanya baris yang `deleted_at` lebih dari `account.retention_days` (default 90) hari.

### Pengaturan

`config/account.php`:

```php
return [
    'retention_days' => env('ACCOUNT_RETENTION_DAYS', 90),
    'purge_cutoff' => env('ACCOUNT_PURGE_CUTOFF', '02:30'),
];
```

## 5. Ringkasan test

- `tests/Feature/CustomerEmailVerificationTest.php` — 13 test (issue, verify, expired, cooldown, attempt limit, login gate, ubah email).
- `tests/Feature/PasswordPolicyTest.php` — kebijakan sandi pada semua titik validasi.
- `tests/Feature/CustomerAccountDeletionTest.php` — soft delete, anonimisasi, jendela 5 detik server-side, retensi purge.

Total branch: 246 test, 543 ribu assertion, semua hijau.
