# Planet Shoes CMS — Laporan Sistem Backup, Import & Export

**Repository:** `https://github.com/flexbox-studiocode/planet_shoes_purwokerto`  
**Branch:** `feat/planet-shoes-cms-backup-import-export`  
**Tanggal:** 2027-01-02  
**Menu Admin:** `Pengelolaan → Backup & Restore` (`/admin/backups`)

---

## 1. Ringkasan Arsitektur

Sistem Backup & Restore diimplementasikan secara modular menggunakan komponen native Laravel 13 dan PHP 8.4 (`ZipArchive`, `finfo`, private `Storage::disk('local')`):

| Lapisan | File | Tanggung Jawab |
|---|---|---|
| Konfigurasi | `config/backup.php` | Versi format, batas keamanan ZIP-bomb, allowlist MIME/ekstensi, pola setting sensitif, retensi & rate limit. |
| Migrasi & Model | `database/migrations/2027_01_03_000001_create_backup_tables.php`, `app/Models/Backup.php`, `BackupImportStaging.php`, `BackupEntityMap.php` | Riwayat ekspor/impor (audit trail permanen), staging unggahan sebelum konfirmasi, pemetaan ID stabil lintas backup. |
| Registry Modul | `app/Services/Backup/BackupModuleRegistry.php` | Definisi 16 modul wajib, grup kategori, dependensi FK, urutan impor deterministik, dan permission per modul. |
| Keamanan Media | `app/Services/Backup/BackupMediaService.php` | Validasi path traversal, `realpath()` jail, penolakan symlink, verifikasi MIME `finfo`, checksum SHA-256, pemisahan media publik & privat. |
| Statistik & Preview | `app/Services/Backup/BackupSummaryService.php` | Perhitungan jumlah record langsung dari database, breakdown status/cabang/metode bayar, serta estimasi ukuran arsip ZIP. |
| Export Engine | `app/Services/Backup/BackupExportService.php` | Pembuatan arsip ZIP terstruktur dengan `manifest.json`, `metadata.json`, `media-manifest.json`, dan seluruh file media terverifikasi. |
| Validator & Preview Impor | `app/Services/Backup/BackupArchiveValidator.php` | Validasi upload ZIP, anti ZIP-bomb, checksum SHA-256 per file & media, deteksi ekstensi berbahaya, serta analisis konflik non-destruktif. |
| Import & Rollback Engine | `app/Services/Backup/BackupImportService.php` | Impor transaksional per modul (`DB::transaction()`), 3 kebijakan konflik (`skip`, `update`, `create_new`), deduplikasi mutasi stok/histori, bebas efek samping email/webhook. |
| Queue Jobs | `app/Jobs/RunBackupExportJob.php`, `RunBackupImportJob.php` | Eksekusi background opsional (`BACKUP_USE_QUEUE=true`) dengan pelacakan progres di tabel `backups`. |
| Controller & Routes | `app/Http/Controllers/Admin/BackupController.php`, `routes/admin.php` | Endpoint terproteksi middleware `admin:<ability>`, rate limiting, signed URL unduhan sementara (15 menit), dan pencatatan `AuditLogService`. |
| Antarmuka CMS | `resources/views/admin/backups/{index,import-preview,show}.blade.php`, `resources/css/admin-backups.css` | 4 bagian utama (Dashboard, Ekspor, Impor, Riwayat) dengan identitas visual Planet Shoes (putih, hitam `#141414`, aksen kuning `#ffea00`), modal konfirmasi kustom, progress bar, dan responsif desktop/mobile. |

---

## 2. Format Arsip Ekspor

Nama file: `planet-shoes-backup-YYYY-MM-DD[-cabang]-xxxxxx.zip` (disimpan di `storage/app/private/backups/`).

Struktur ZIP (`format_version: "1.0"`):

```text
backup/
  manifest.json                 # ID backup, versi format, schema version, checksum SHA-256, dependensi, jumlah record/file
  metadata.json                 # Aplikasi sumber, waktu & zona waktu, aktor, scope cabang, filter
  media-manifest.json           # Indeks file media (disk, visibility, relative_path, mime, size, sha256)
  references/
    branches.json               # Referensi non-sensitif cabang untuk pemetaan lintas environment
  products/
    products.json
    variants.json
    product-images.json
  categories/
    categories.json
  brands/
    brands.json
  stock/
    inventories.json
    inventory-movements.json
    stock-reservations.json
  orders/
    orders.json
    order-items.json
    order-history.json
  payments/
    payment-methods.json
    payments.json
    payment-proofs.json
    payment-history.json
  customers/
    customers.json              # TANPA password, remember_token, maupun hash OTP
    customer-addresses.json
  shipments/
    shipments.json
    shipment-history.json
    shipment-api-logs.json      # Teredaksi melalui AuditLogService::redact()
    shipping-webhooks.json
  instant-delivery/
    settings.json
    shipments.json
    tracking-history.json
  memberships/
    applications.json
    members.json
    loyalty-history.json
    loyalty-settings.json
    benefit-programs.json
    benefit-claims.json
  events/
    events.json
    event-images.json
    slug-histories.json
  complaints/
    complaints.json
    messages.json
    attachments.json
  returns/
    policies.json
    returns.json
    exchanges.json
    inspections.json
  promotions/
    promotions.json
    vouchers.json
  website-content/
    banners.json
    pages.json                  # Sertifikat & store_settings non-rahasia (memblokir secret/token/doit_enabled)
    reviews.json
  media/
    public/public/<modul>/...   # Foto produk, gambar kategori, logo brand, banner, gambar event
    private/local/<modul>/...   # Bukti pembayaran, bukti serah terima Instant, bukti membership, lampiran pengaduan
```

---

## 3. Daftar 16 Modul yang Didukung

1. **Produk** (`products`, `product_variants`, `product_images` + media publik)
2. **Kategori** (`categories` + media publik; resolusi self-reference `parent_slug` 2-pass)
3. **Brand** (`brands` + logo publik)
4. **Stok** (`inventories`, `inventory_movements`, `stock_reservations`)
5. **Pesanan** (`orders`, `order_items`, `order_status_histories` — `access_token` dibuat ulang saat restore baru)
6. **Pembayaran** (`payment_methods`, `payments`, `payment_proofs`, `payment_notifications` + bukti bayar privat)
7. **Pelanggan** (`customers`, `customer_addresses` — tanpa password/secret)
8. **Pengiriman Reguler** (`shipments` non-instant)
9. **Instant Planet Shoes** (`branches` instant settings, `shipments` instant, `shipment_tracking_histories` + bukti serah terima privat; dibatasi ketat untuk Super Admin & Admin Purwokerto)
10. **Histori Pengiriman** (`shipment_tracking_histories`, `shipment_api_logs`, `shipping_webhook_events`)
11. **Membership** (`membership_applications`, `membership_histories`, `loyalty_points_entries`, `loyalty_settings`, `member_benefit_programs`, `member_benefit_claims` + bukti bayar privat; Super Admin only)
12. **Event** (`events`, `event_images`, `event_slug_histories` + media publik)
13. **Pengaduan** (`complaints`, `complaint_messages`, `complaint_attachments` + lampiran privat)
14. **Retur & Penukaran** (`return_policies`, `return_requests`, `return_items`, `return_inspections`)
15. **Promo & Voucher** (`promotions`, `promotion_usages`)
16. **Konten Website** (`banners`, `certificates`, `store_settings` non-rahasia, `reviews` + media publik)

---

## 4. Relasi Data & Identitas Stabil

Impor **tidak** bergantung semata-mata pada auto-increment ID database. Setiap modul menggunakan stable natural key + tabel `backup_entity_maps`:
- **Kategori/Brand/Event/Sertifikat:** `slug`
- **Produk:** `(branch_slug, slug)`
- **Varian:** `(branch_slug, sku)`
- **Stok:** `(branch_slug, variant_sku)`
- **Mutasi Stok:** `sha1(branch|sku|type|delta|before|after|ref|reason|created_at)`
- **Pelanggan:** `email` (lowercase)
- **Pesanan:** `order_number`
- **Pembayaran:** `provider_reference`
- **Pengiriman:** `(order_number, provider)`
- **Pengaduan:** `ticket_number`
- **Retur:** `request_number`
- **Promo:** `(branch_slug, code)`

---

## 5. Kebijakan Konflik & Perlindungan Transaksi

- **Skip Existing:** Data yang cocok dilewati tanpa menimpa data saat ini. Aman & idempoten untuk restore berulang.
- **Update Existing:** Data yang cocok diperbarui. Nominal pembayaran dan status pembayaran **tidak** diubah otomatis menjadi lunas.
- **Create as New:** Membuat slug/SKU/kode baru yang unik bila aman (produk, varian, kategori, brand, event, promo). Pesanan, email pelanggan, dan stok **tidak** digandakan secara otomatis untuk mencegah korupsi finansial.
- **Side-effect free:** Restore tidak mengirim ulang email, tidak menembak webhook, dan tidak mengaktifkan gateway DOIT.id.

---

## 6. Hak Akses & Isolasi Cabang

| Role | `view-backups` | `export-backups` | `import-backups` | `download-backups` | `restore-backups` | `delete-backups` | Cakupan |
|---|:---:|:---:|:---:|:---:|:---:|:---:|---|
| Super Admin (`admin`, `branch_id = null`) | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | Semua cabang + modul global (`memberships`, `instant_delivery`) |
| Admin Purwokerto (`admin`, `PUR`) | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | Hanya data Purwokerto + `instant_delivery` Purwokerto |
| Admin Purbalingga (`admin`, `PBG`) | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | Hanya data Purbalingga (tanpa `instant_delivery` & tanpa `memberships`) |
| Admin Produk / Pesanan / Layanan / Staff | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | Ditolak HTTP 403 di backend & disembunyikan dari sidebar |

---

## 7. Keamanan Arsip & Media

- Penyimpanan arsip & staging hanya pada disk privat `local` (`storage/app/private/backups/`).
- Validasi anti path traversal (`..`, backslash, null byte, path absolut, scheme URL).
- Penolakan symlink saat ekspor, inspeksi ZIP (`OPSYS_UNIX` `S_IFLNK`), dan restorasi.
- Verifikasi `realpath()` tetap berada di dalam root disk Laravel.
- Proteksi anti ZIP-bomb: maks upload `100 MB`, maks ekstraksi `500 MB`, maks `25 MB` per file, maks `10.000` file, maks rasio kompresi `100:1`.
- Blokir ekstensi berbahaya (`.php`, `.phtml`, `.phar`, `.sh`, `.exe`, `.js`, dll.).
- Verifikasi checksum SHA-256 untuk setiap file JSON dan media terhadap `manifest.json`.
- Download hanya melalui route terotorisasi / signed URL 15 menit dengan `Content-Type: application/zip`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, dan rate limiting.
- Menghapus file arsip **tidak** menghapus catatan riwayat audit di tabel `backups` dan `audit_logs`.

---

## 8. Panduan Operasional

### Ekspor Data
1. Buka `Pengelolaan → Backup & Restore` → tab **Ekspor Data**.
2. Pilih modul satu per satu, per grup kategori, atau klik **Pilih Semua**.
3. Tentukan kebijakan dependensi FK (`Sertakan dependensi`, `Gunakan referensi yang ada`, atau `Hentikan jika kurang`).
4. Pilih cakupan data (seluruh data diizinkan atau sesuai filter tanggal/cabang/status/kategori/brand).
5. Klik **Hitung Ringkasan & Ukuran** untuk memverifikasi detail aktual.
6. Klik **Buat & Unduh Arsip Backup** dan konfirmasi pada modal.

### Impor Data
1. Buka tab **Impor Data**, unggah file `.zip` resmi Planet Shoes.
2. Sistem memvalidasi integritas & checksum lalu mengarahkan ke halaman **Preview Sebelum Impor**.
3. Tinjau daftar modul, jumlah baru vs konflik, contoh key konflik, dan media publik/privat.
4. Pilih modul yang akan diimpor, kebijakan konflik, penanganan dependensi, lalu centang konfirmasi.
5. Klik **Jalankan Impor Sekarang** dan periksa laporan hasil per modul.

### Pemulihan Jika Terjadi Kegagalan
- Setiap modul dieksekusi dalam `DB::transaction()` terpisah. Jika satu modul gagal, transaksi modul tersebut di-rollback penuh dan modul berikutnya dihentikan sehingga relasi tidak berada pada kondisi setengah terpasang.
- Halaman detail backup menampilkan daftar `succeeded_modules` dan `failed_modules` beserta alasan sanitasi.
- Perbaiki masalah yang tercatat lalu unggah ulang atau ulangi impor modul yang gagal menggunakan kebijakan `Skip Existing` / `Update Existing` (idempoten).

---

## 9. Hasil Pengujian

- `php vendor/bin/phpunit tests/Feature/AdminBackupRestoreTest.php tests/Feature/AdminMenuSmokeTest.php tests/Feature/AdminStrictRoleSeparationTest.php tests/Feature/BranchIsolationTest.php` — **OK (42 tests, 289 assertions)**
- `npm test` — **241 / 241 passed (0 failed)**
- `npm run build` — **sukses (Vite 7.3.8, 1.87s)**
- `vendor/bin/pint --test` — **lulus**
- `composer audit` — **No security vulnerability advisories found**
- `npm audit --audit-level=high` — **0 vulnerabilities**

---

## 10. Risiko & Batasan yang Diketahui

1. **Password pelanggan sengaja tidak diekspor:** pelanggan yang dipulihkan ke database baru kosong akan mendapat password acak tidak terpakai dan perlu melakukan reset kata sandi melalui OTP/email resmi.
2. **File ZIP berukuran sangat besar di environment synchronous:** untuk produksi dengan ratusan MB media, aktifkan `BACKUP_USE_QUEUE=true` dengan queue worker aktif agar request HTTP tidak terkena timeout proxy.
3. **Retensi otomatis:** penghapusan file arsip kedaluwarsa saat ini dijalankan manual melalui Super Admin (dan download otomatis diblokir setelah `expires_at`); cron pembersih arsip lama dapat ditambahkan sesuai kebutuhan operasional.
4. **Restore ke produksi:** sistem ini **tidak** pernah menjalankan restore otomatis ke produksi atau mengubah data pelanggan live tanpa izin eksplisit.
