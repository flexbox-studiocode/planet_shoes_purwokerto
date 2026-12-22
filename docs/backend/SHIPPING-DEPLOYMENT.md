# Shipping & Payment Deployment Notes (VPS)

Panduan singkat untuk men-deploy integrasi pengiriman (Biteship + Instant Planet Shoes)
dan pembayaran DOIT.id di VPS produksi. Semua nilai rahasia **hanya** di `.env` server
— jangan pernah di-commit ke repository.

## 1. Environment variables

```dotenv
# --- Shipping ---
SHIPPING_PROVIDER=biteship
SHIPPING_INSTANT_ENABLED=true
SHIPPING_INSTANT_RADIUS_KM=15
SHIPPING_INSTANT_BRANCH=purwokerto
SHIPPING_ORIGIN_LAT=-7.41687499374953
SHIPPING_ORIGIN_LNG=109.24302335728824
SHIPPING_DEFAULT_ITEM_WEIGHT_GRAMS=1000

# Biteship (sandbox pakai prefix biteship_test., live pakai biteship_live.)
BITESHIP_API_KEY=            # <- isi key sandbox/live di server
BITESHIP_BASE_URL=https://api.biteship.com
BITESHIP_COURIERS=grab,jnt,jne
BITESHIP_MAX_COURIERS=3      # Starter plan = maksimal 3 kurir terpasang
BITESHIP_TIMEOUT_SECONDS=15
BITESHIP_SHIPPER_NAME="Planet Shoes Purwokerto"
BITESHIP_SHIPPER_PHONE=
BITESHIP_SHIPPER_EMAIL=
BITESHIP_SHIPPER_ORGANIZATION="Planet Shoes Purwokerto"
BITESHIP_SHIPPER_ADDRESS=
BITESHIP_SHIPPER_POSTAL_CODE=
BITESHIP_WEBHOOK_SIGNATURE_KEY=
BITESHIP_WEBHOOK_SIGNATURE_SECRET=

# --- Payment (DOIT.id) ---
DOIT_ENABLED=true
DOIT_BASE_URL=https://pay.doit.id
DOIT_API_KEY=                # pb_test_… (sandbox) / pb_live_… (live)
DOIT_WEBHOOK_SECRET=
PAYMENT_MOCK_ENABLED=false   # WAJIB false di produksi
```

Catatan:
- **Sandbox vs live**: environment Biteship dideteksi dari prefix key
  (`biteship_test.`/`biteship_live.`). Ganti `BITESHIP_API_KEY` + `DOIT_API_KEY`
  ke key live saat go-live, lalu `php artisan config:clear`.
- **`SHIPPING_ORIGIN_LAT/LNG`** sekarang di-null-kan bila kosong/bukan angka
  (bukan lagi diam-diam jadi `0.0`). Instant Planet Shoes membutuhkan koordinat
  asal dari baris cabang Purwokerto (`branches.latitude/longitude` +
  `instant_delivery_enabled = true`), atau fallback config ini.
- **`BITESHIP_COURIERS`** harus memuat `grab,jnt,jne` (ketiganya diprioritaskan
  ketika daftar melebihi `BITESHIP_MAX_COURIERS`, sehingga Grab tidak pernah
  terbuang diam-diam).
- `PAYMENT_MOCK_ENABLED` harus `false` di produksi.

## 2. Migrasi & cache

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Cache ongkir memakai `Cache` Laravel (TTL 30 menit, key `shipping-rates:{cart_id}`).
Pastikan `CACHE_STORE` (redis/database) terkonfigurasi. Tidak ada data rate yang
di-hardcode; setiap harga berasal dari respons Biteship atau Rp0 untuk Instant.

## 3. Queue & scheduler

- Pembuatan shipment Biteship berjalan setelah pembayaran lunas
  (`PaymentService::createShipmentAfterPayment`). Aman dijalankan sinkron; bila
  memakai queue, jalankan worker:
  ```bash
  php artisan queue:work --tries=3
  ```
- Bila ada sinkronisasi tracking terjadwal, pastikan cron Laravel scheduler aktif:
  ```bash
  * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
  ```

## 4. Webhook URLs

Daftarkan di dashboard masing-masing provider:

| Provider | URL | Header / secret |
|---|---|---|
| Biteship | `https://<domain>/webhooks/shipping/biteship` | Header bernama `BITESHIP_WEBHOOK_SIGNATURE_KEY` (default `X-Biteship-Signature`) berisi nilai `BITESHIP_WEBHOOK_SIGNATURE_SECRET`; fallback legacy: header `Authorization` berisi `BITESHIP_WEBHOOK_SIGNATURE_KEY` |
| DOIT.id | `https://<domain>/webhooks/payment/doit` | Signature diverifikasi dengan `DOIT_WEBHOOK_SECRET` |

Webhook harus:
- Idempoten (event id disimpan; duplikat tidak diproses ulang).
- Hanya membuat shipment setelah pembayaran **terverifikasi lunas**.
- Menolak signature yang salah (HTTP 401) dan mencatat event.

## 5. Aset kurir

Logo kurir ada di `public/assets/`:
- `courier-grab.svg`, `courier-jnt.svg`, `courier-jne.svg`, `courier-instant.svg`
- Ikon layanan: `service-{grab-instant,grab-same-day,grab-instant-car,jnt-ez,jnt-jnd,jne-reg,jne-yes,jne-oke,jne-jtr}.svg`

Semua `<img>` logo di checkout punya `onerror` fallback ke `courier-instant.svg`
sehingga logo yang gagal dimuat tidak menampilkan gambar rusak.

## 6. Build aset

```bash
npm ci
npm run build      # menghasilkan public/build/*
```

## 7. Verifikasi pasca-deploy

1. `php artisan about` — pastikan environment `production`, cache store benar.
2. Cek checkout: pilih alamat → ongkir terisi otomatis (debounce 500 ms), tampil
   kartu Instant Planet Shoes (kuning saat dipilih) + Grab/J&T/JNE dengan logo.
3. Pastikan `GET /v1/rates/couriers` di log memuat 3 kurir `grab,jnt,jne`.
4. Lakukan pembayaran QRIS DOIT sandbox → pastikan order `paid`, shipment dibuat
   (Biteship untuk kurir, baris manual untuk Instant Planet Shoes).
5. Kirim webhook Biteship uji (`order.status` delivered) → order jadi `completed`.

## 8. Rollback cepat

```bash
php artisan migrate:rollback --step=1   # bila perlu
php artisan config:clear
```

## 9. Keamanan

- Tidak ada API key yang di-hardcode di kode; semua lewat `config()`/env.
- Key tidak pernah dikirim ke frontend (hanya tarif & metadata dari server).
- `.env` tidak di-commit; gunakan secrets manager / file permission 600 di VPS.
