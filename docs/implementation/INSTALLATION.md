# INSTALLATION GUIDE — Planet Shoes Purwokerto

## Prasyarat

- PHP `>= 8.4` (ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`/`imagick`, `bcmath`, `intl`, `curl`, `xml`, `zip`)
- Composer 2.x
- MySQL 8.4
- Node.js `>= 22.12.0` dan npm

## Langkah Instalasi Lokal

1. **Checkout branch:**
   ```bash
   git checkout feature/planet-shoes-full-implementation
   ```
2. **Install dependencies:**
   ```bash
   composer install
   npm ci
   ```
3. **Konfigurasi environment:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Lengkapi variabel di `.env` sesuai [ENVIRONMENT.md](ENVIRONMENT.md).
4. **Database migration & seed:**
   ```bash
   php artisan migrate
   php artisan db:seed
   ```
   Untuk seeding hanya data master wajib (tanpa sample):
   ```bash
   php artisan db:seed --class=AdminUserSeeder
   php artisan db:seed --class=BranchSeeder
   php artisan db:seed --class=PaymentMethodSeeder
   php artisan db:seed --class=CertificateSeeder
   php artisan regions:import
   ```
5. **Storage link:**
   ```bash
   php artisan storage:link
   ```
   Catatan: bukti pembayaran (`payment-proofs/`) dan lampiran pengaduan (`complaints/`) disimpan di disk private `local` (`storage/app/private`) dan **tidak** terekspos ke publik.
6. **Build aset frontend:**
   ```bash
   npm run build
   ```
   Atau untuk development dengan HMR:
   ```bash
   npm run dev
   ```
7. **Queue worker & Scheduler:**
   ```bash
   php artisan queue:work --tries=3
   php artisan schedule:work
   ```
   Di VPS production gunakan Supervisor/systemd untuk queue worker dan cron `* * * * * php artisan schedule:run >> /dev/null 2>&1` untuk scheduler.

## Verifikasi Instalasi

```bash
php artisan route:list
php artisan payments:process-lifecycle
php vendor/bin/phpunit
npm test
```
