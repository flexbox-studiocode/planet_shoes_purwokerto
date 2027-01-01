# ENVIRONMENT VARIABLES — Planet Shoes Purwokerto

> **Keamanan:** Jangan pernah commit `.env`, API key, webhook secret, token, atau password ke repository.

## Application & Security

| Variable | Keterangan | Wajib Production |
|---|---|---|
| `APP_NAME` | Nama aplikasi (`Planet Shoes`) | Ya |
| `APP_ENV` | `production` / `local` / `testing` | Ya |
| `APP_KEY` | Generated via `php artisan key:generate` | Ya |
| `APP_DEBUG` | Harus `false` di production | Ya |
| `APP_URL` | URL kanonik HTTPS (`https://planetshoes.id`) | Ya |
| `APP_LOCALE` | `id` | Ya |
| `SESSION_DRIVER` | `database` atau `redis` | Ya |
| `SESSION_LIFETIME` | Durasi sesi (menit, mis. `120`) | Ya |
| `SESSION_SECURE_COOKIE` | `true` di production HTTPS | Ya |

## Database

| Variable | Keterangan |
|---|---|
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | Host MySQL 8.4 |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | Nama database |
| `DB_USERNAME` | User database |
| `DB_PASSWORD` | Password database (rahasia) |

## Queue, Cache, Storage & Scheduler

| Variable | Keterangan |
|---|---|
| `QUEUE_CONNECTION` | `database` atau `redis` (jangan `sync` di production) |
| `CACHE_STORE` | `database` atau `redis` |
| `FILESYSTEM_DISK` | `local` (private storage untuk bukti pembayaran & lampiran) |

## Mail / Brevo

| Variable | Keterangan |
|---|---|
| `MAIL_MAILER` | `array` (testing), `log` (dev), atau driver Brevo |
| `BREVO_ENABLED` | `true` di production |
| `BREVO_API_KEY` | API key Brevo (rahasia) |
| `BREVO_SENDER_EMAIL` | Alamat pengirim terverifikasi |
| `BREVO_SENDER_NAME` | `Planet Shoes` |
| `BREVO_API_URL` | `https://api.brevo.com/v3` |
| `BREVO_TIMEOUT` | `15` |
| `BREVO_RETRIES` | `2` |

## Shipping / Biteship

| Variable | Keterangan |
|---|---|
| `SHIPPING_PROVIDER` | `biteship` (production) / `mock` (testing) |
| `BITESHIP_API_KEY` | `biteship_live....` (production) atau `biteship_test....` (sandbox) |
| `BITESHIP_BASE_URL` | `https://api.biteship.com` |
| `BITESHIP_COURIERS` | Daftar kode kurir, mis. `grab,jnt,jne,jntcargo` |
| `BITESHIP_MAX_COURIERS` | Batas kurir sesuai paket Biteship |
| `BITESHIP_TIMEOUT_SECONDS` | `15` |
| `BITESHIP_SHIPPER_NAME` | Fallback nama pengirim |
| `BITESHIP_SHIPPER_PHONE` | Fallback telepon pengirim |
| `BITESHIP_SHIPPER_EMAIL` | Email pengirim |
| `BITESHIP_SHIPPER_ORGANIZATION` | Nama organisasi |
| `BITESHIP_SHIPPER_ADDRESS` | Fallback alamat (master data `branches` tetap otoritatif) |
| `BITESHIP_SHIPPER_POSTAL_CODE` | Fallback kode pos |
| `BITESHIP_WEBHOOK_SIGNATURE_KEY` | Nama header webhook (`X-Biteship-Signature`) |
| `BITESHIP_WEBHOOK_SIGNATURE_SECRET` | Secret verifikasi webhook Biteship (rahasia) |
| `SHIPPING_DEFAULT_ITEM_WEIGHT_GRAMS` | Default berat item bila varian kosong (`1000`) |
| `SHIPPING_INSTANT_ENABLED` | `true` untuk mengaktifkan Instant Planet Shoes |
| `SHIPPING_INSTANT_BRANCH` | `purwokerto` (Purbalingga tetap nonaktif di DB) |
| `SHIPPING_INSTANT_RADIUS_KM` | `15` |

## Payment

| Variable | Keterangan |
|---|---|
| `PAYMENT_MOCK_ENABLED` | Harus `false` di production |
| `DOIT_ENABLED` | `false` untuk cutover ke pembayaran manual; tetap disimpan untuk rekonsiliasi historis |
| `DOIT_API_KEY` | Hanya jika perlu rekonsiliasi transaksi historis DOIT.id |
| `DOIT_BASE_URL` | `https://pay.doit.id` |
| `DOIT_WEBHOOK_SECRET` | Hanya jika DOIT historis aktif |
| `DOIT_WEBHOOK_TOLERANCE` | `300` |

> Konfigurasi QRIS statis dan rekening bank pusat (BCA, BNI, BRI 1, BRI 2) dikelola di database (`payment_methods`) melalui CMS Super Admin (`/admin/payment-methods`).

## Admin Seed & Cabang

| Variable | Keterangan |
|---|---|
| `ADMIN_EMAIL` | Email Super Admin awal |
| `ADMIN_PASSWORD` | Password kuat Super Admin awal (rahasia) |
| `DEFAULT_BRANCH` | `purwokerto` |
| `BRANCH_PURWOKERTO_PHONE` | Opsional override telepon |
| `BRANCH_PURWOKERTO_WHATSAPP` | Opsional override WhatsApp |
| `BRANCH_PURBALINGGA_PHONE` | Opsional override telepon |
| `BRANCH_PURBALINGGA_WHATSAPP` | Opsional override WhatsApp |

## SEO

| Variable | Keterangan |
|---|---|
| `SEO_CANONICAL_URL` | `https://planetshoes.id` |
| `SEO_INDEXABLE` | `true` di production saja |
| `SEO_GSC_VERIFICATION` | Token verifikasi Google Search Console |
| `SEO_BING_VERIFICATION` | Token verifikasi Bing |
| `SEO_GA4_MEASUREMENT_ID` | ID Google Analytics 4 |
