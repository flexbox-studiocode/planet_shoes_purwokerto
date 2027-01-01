# PAYMENT GUIDE — Planet Shoes Purwokerto

## Metode Pembayaran Pusat (Shared Purwokerto & Purbalingga)

Dikelola terpusat di tabel `payment_methods` (seed awal oleh `PaymentMethodSeeder`):

| Kode | Tipe | Detail Awal |
|---|---|---|
| `manual_qris` | QRIS Statis | Merchant: `PLANET SHOES`, NMID: `ID1023269523933`, Terminal: `A01`. Asset asli tanpa crop/kompresi: `public/assets/qris-planet-shoes-official.jpg` |
| `manual_bca` | Transfer Bank | BCA `3580631168` a.n. `Reno Satriyo Pambudi` |
| `manual_bni` | Transfer Bank | BNI `1230184464` a.n. `Reno Satriyo Pambudi` |
| `manual_bri_1` | Transfer Bank | BRI `6830-0101-1743-537` a.n. `Reno Satriyo Pambudi` |
| `manual_bri_2` | Transfer Bank | BRI `0077-0114-9746-500` a.n. `Reno Satriyo Pambudi` |

## Alur Pembayaran Manual

1. Customer membuat order → sistem mereservasi stok secara atomik dengan `payment_deadline_at = now() + 12 jam`.
2. Customer memilih salah satu metode aktif → sistem menyimpan snapshot rekening/QRIS di `payments.method_snapshot`. Hanya ada satu payment attempt aktif per order.
3. Customer membayar sesuai total transaksi (QRIS statis tidak memuat nominal dinamis) lalu mengunggah bukti (JPG/PNG/WEBP/PDF, maks 5 MB).
4. Bukti disimpan di disk private `local` (`storage/app/private/payment-proofs/{order_id}/{uuid}.{ext}`) dan dicatat di `payment_proofs` tanpa menghapus bukti lama.
5. Status berubah menjadi `under_review` / `payment_under_review`. **Pembayaran tidak otomatis lunas.**
6. Admin cabang memeriksa bukti & nominal:
   - **Setujui (`approveManual`)**: Verifikasi nominal & status, tandai `paid`, commit reservasi stok **tepat satu kali**, picu pembuatan shipment Biteship (kegagalan Biteship tidak membatalkan status `paid`), kirim email.
   - **Tolak (`rejectManual`)**: Alasan wajib, bukti lama ditandai `rejected` (tetap tersimpan), pelanggan mendapat deadline baru **12 jam** untuk mengganti metode atau mengunggah bukti baru.

## Reminder, Expiry, dan Rekonsiliasi Terlambat

Dijalankan otomatis oleh scheduler setiap 15 menit (`routes/console.php`):

```bash
php artisan payments:process-lifecycle
```

- **Jam ke-6**: Reminder pertama (hanya jika belum upload bukti).
- **Jam ke-10**: Reminder kedua (hanya jika belum upload bukti).
- **Jam ke-12**: Order otomatis `expired`, pembayaran `pending` menjadi `expired`, reservasi stok dilepas.
- **Proteksi `under_review`**: Order yang sudah mengunggah bukti **tidak otomatis expired** selama verifikasi Admin berlangsung.
- **Pembayaran terlambat**: Jika ada dana masuk setelah order `expired`/`cancelled`, gunakan aksi **Rekonsiliasi manual** di `/admin/payments`. Order tidak pernah diaktifkan ulang secara otomatis.

## Pengelolaan CMS (Super Admin Only)

Akses `/admin/payment-methods` hanya dibuka untuk **Super Admin** (`manage-settings`). Admin cabang mendapat HTTP `403`. Semua perubahan dicatat di `audit_logs`. Perubahan rekening tidak memengaruhi snapshot transaksi lama.

## Kompatibilitas DOIT.id (Historis)

Kode integrasi DOIT.id dipertahankan agar transaksi historis tetap dapat dilihat dan direkonsiliasi melalui tombol **Cek status** di `/admin/payments`. Untuk transaksi baru, set `DOIT_ENABLED=false`.
