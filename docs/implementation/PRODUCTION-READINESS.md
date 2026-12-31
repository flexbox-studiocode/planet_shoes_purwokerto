# PRODUCTION READINESS CHECKLIST — Planet Shoes Purwokerto

> **Penting:** Agent **tidak** melakukan deployment production. Seluruh deployment ke VPS dilakukan secara manual oleh pemilik project setelah checklist ini ditinjau.

## 1. Persiapan Sebelum Deploy

- [ ] Review diff branch `feature/planet-shoes-full-implementation` terhadap `origin/main`.
- [ ] Backup penuh database MySQL 8.4 production (lihat [BACKUP-RESTORE.md](BACKUP-RESTORE.md)).
- [ ] Backup penuh `storage/app/private/`.
- [ ] Verifikasi seluruh variabel `.env` production (lihat [ENVIRONMENT.md](ENVIRONMENT.md)):
  - [ ] `APP_ENV=production`
  - [ ] `APP_DEBUG=false`
  - [ ] `APP_URL=https://planetshoes.id`
  - [ ] `SESSION_SECURE_COOKIE=true`
  - [ ] `PAYMENT_MOCK_ENABLED=false`
  - [ ] `DOIT_ENABLED=false` (bila cutover ke pembayaran manual; simpan key hanya jika perlu rekonsiliasi historis)
  - [ ] `SHIPPING_PROVIDER=biteship` + `BITESHIP_API_KEY=biteship_live....` + `BITESHIP_WEBHOOK_SIGNATURE_SECRET`
  - [ ] `SHIPPING_INSTANT_ENABLED=true` + `SHIPPING_INSTANT_BRANCH=purwokerto`
  - [ ] `BREVO_ENABLED=true` + `BREVO_API_KEY` + `BREVO_SENDER_EMAIL`
  - [ ] `QUEUE_CONNECTION=database` (atau `redis`)

## 2. Langkah Deploy (Dikerjakan Owner)

- [ ] Pull branch/release candidate yang disetujui.
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `npm ci && npm run build`
- [ ] `php artisan migrate --force`
- [ ] `php artisan db:seed --class=BranchSeeder --force` (verifikasi koordinat Purwokerto & Purbalingga)
- [ ] `php artisan db:seed --class=PaymentMethodSeeder --force` (seed QRIS resmi & 4 rekening bank pusat)
- [ ] `php artisan config:cache && php artisan route:cache && php artisan view:cache`
- [ ] Pastikan file `public/assets/qris-planet-shoes-official.jpg` dapat diakses dan terbaca saat di-scan.
- [ ] Restart queue worker (`php artisan queue:restart` atau reload Supervisor/systemd).
- [ ] Pastikan cron scheduler aktif: `* * * * * php artisan schedule:run >> /dev/null 2>&1` (menjalankan `payments:process-lifecycle` tiap 15 menit).

## 3. Verifikasi Pasca-Deploy (Smoke Test)

- [ ] Login Super Admin, Admin Purwokerto, dan Admin Purbalingga; pastikan isolasi cabang berjalan.
- [ ] Buka `/admin/payment-methods` sebagai Super Admin; pastikan QRIS (`ID1023269523933`, `A01`), BCA, BNI, BRI 1, dan BRI 2 aktif & benar.
- [ ] Pastikan Admin cabang mendapat `403` saat mengakses `/admin/payment-methods`.
- [ ] Uji checkout → reservasi stok → pilih QRIS/bank → upload bukti → verifikasi admin → commit stok tepat 1x.
- [ ] Uji hitung ongkir Biteship dari cabang Purwokerto dan Purbalingga.
- [ ] Verifikasi URL webhook Biteship (`https://planetshoes.id/webhooks/shipping/biteship`) dan signature header.
- [ ] Atur nomor WhatsApp CS pusat di `/admin/returns/policies`.
- [ ] Pantau `storage/logs/laravel.log` dan `failed_jobs`.
