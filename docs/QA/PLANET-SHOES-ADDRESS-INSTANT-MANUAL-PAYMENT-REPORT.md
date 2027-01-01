# Laporan Implementasi & QA — Address Management, Instant Delivery CMS & Manual Payment

**Branch:** `feature/planet-shoes-address-instant-manual-payment` (dari `main` @ `f97a3e1`)  
**Tanggal:** 31 Desember 2026  
**Status:** Siap direview & diuji (belum di-merge ke `main`, belum dideploy ke produksi)

---

## 1. Ringkasan Perubahan
Implementasi end-to-end ini menyempurnakan dan mengeraskan tiga area utama pada Planet Shoes tanpa membangun ulang modul yang sudah berfungsi:
1. **Customer Address Management (`/akun#alamat` & integrasi checkout)**
2. **Instant Planet Shoes Purwokerto (aturan operasional 24 jam, invalidasi cache, dan migrasi data)**
3. **Redesign CMS Admin Instant Planet Shoes (`/admin/pengiriman/instant`)**
4. **Pembayaran Manual QRIS / BCA / BNI / BRI & penonaktifan DOIT.id untuk transaksi baru**

---

## 2. Temuan Awal
- **Tombol `+ Tambah Alamat Baru` tersembunyi di desktop:** `.phase-four-address-add` disetel `display: none` di luar `@media (max-width: 760px)` pada `resources/css/phase-four.css`, sehingga pengguna desktop tidak melihat tombol tambah alamat.
- **Catatan alamat belum tersimpan terpisah:** tabel `customer_addresses` belum memiliki kolom `notes`.
- **Jam operasional Instant di database masih `NULL`:** baris `branches` Purwokerto memiliki `instant_open_time = null`, `instant_close_time = null`, dan `instant_cutoff_time = null` sementara `opening_hours` tercatat `09.00 – 21.00 WIB`. `InstantDeliveryProvider::checkOperationalWindow()` sebelumnya mengembalikan `null` saat jam kosong (mengizinkan layanan 24/7 tanpa batas).
- **Format `<input type="time">` dipengaruhi locale browser:** Chrome locale US menampilkan `20:00` sebagai `08:00 PM`.
- **Cache ongkir belum mengikutsertakan `branch_slug` dan `addressFingerprint`:** berisiko tabrakan cache saat alamat tanpa koordinat berubah.
- **DOIT.id masih aktif di `.env` lokal:** `DOIT_ENABLED=true` menyebabkan `availableMethods()` dan `start()` tetap menampilkan/menerima `doit_*`.
- **Checkout belum menampilkan 4 card metode pembayaran manual:** pelanggan harus berpindah halaman terlebih dahulu untuk memilih QRIS / BCA / BNI / BRI.
- **Bug route di return-to-checkout banner:** sempat tertulis `route('checkout')`, langsung terdeteksi oleh PHPUnit dan diperbaiki ke `route('checkout.show')`.

---

## 3. Penyebab Masalah Instant & Perbaikannya
- **Penyebab utama:**
  1. Konfigurasi jam operasional (`instant_open_time`, `instant_close_time`, `instant_cutoff_time`) kosong di database.
  2. Tampilan jam di CMS memakai `<input type="time">` yang dirender 12-jam (`08:00 PM`) pada browser locale US.
  3. Validasi CMS belum memeriksa urutan logis (`open < close`, `open <= cutoff <= close`).
  4. `ShippingService::cacheKey()` belum menyertakan `branch_slug` dan `addressFingerprint`.
- **Perbaikan:**
  - Migration idempotent `2027_01_01_000006_normalize_branch_instant_delivery_settings.php` menetapkan koordinat resmi Purwokerto (`-7.416791134734331`, `109.24327861071106`), default radius `15 km`, dan default jam `09:00`–`21:00` / cutoff `20:00` **hanya saat kolom masih kosong**, serta mengunci `purbalingga` selalu nonaktif.
  - `InstantDeliveryProvider` kini menolak jam kosong (`reason_code: 'hours_unconfigured'`) dan mengembalikan `reason_code` eksplisit (`branch_mismatch`, `branch_inactive`, `disabled`, `origin_missing`, `hours_unconfigured`, `before_open`, `after_cutoff`, `after_close`, `coords_missing`, `out_of_radius`, `available`).
  - `InstantDeliveryController::updateSettings()` memvalidasi format 24 jam `H:i`, `open < close`, dan `open <= cutoff <= close`, serta menaikkan `instant_config_version`.
  - `ShippingService::cacheKey()` menyertakan `branch_slug`, `addressFingerprint`, koordinat origin & tujuan, radius, enabled, `config_version`, jam operasional, cutoff, ETA, dan `cartFingerprint`.

---

## 4. Perbaikan Address Management
- Migration additive `2027_01_01_000005_add_notes_to_customer_addresses_table.php` menambah kolom nullable `notes` (500 karakter).
- `CustomerAddress` dan `CustomerAddressController` memvalidasi, menyimpan, dan mengembalikan `notes`.
- Tombol **`+ Tambah Alamat Baru`** kini selalu terlihat pada **desktop dan mobile**; klik membuka form, Batal/Simpan menutup form kembali.
- Checkout menampilkan shortcut **`+ Tambah alamat baru`** yang membawa konteks `?return=checkout` dengan banner kembali ke `route('checkout.show')` dan pengamanan path internal (mencegah open redirect).
- Pemilihan alamat tersimpan di checkout ikut mengisi `notes`, koordinat, wilayah berjenjang, serta langsung membatalkan tarif lama dan menjadwalkan hitung ulang ongkir.

---

## 5. Perubahan Desain CMS Instant
- Menambahkan `resources/css/admin-instant.css` (di-import oleh `resources/css/admin.css`).
- Redesign `resources/views/admin/instant/index.blade.php`:
  - **8 KPI Overview Cards** dari data nyata database (Status, Radius, Jam Operasional, Total Pesanan, Menunggu Diproses, Sedang Diantar, Selesai, Cutoff).
  - **5 Card Pengaturan Terstruktur:** Status Layanan (toggle kuning/hitam), Radius Pengantaran (catatan Haversine), Jam Operasional 24 Jam WIB (`HH:mm` monospace), Lokasi Asal Resmi (readonly + badge terverifikasi + **peta Leaflet dengan lingkaran radius dinamis**), dan Live Preview Checkout.
  - **Pengelolaan Pesanan Instant:** pencarian (order/nama/WA/kurir), filter status, filter tanggal (`date_from`/`date_to`), pagination, dan empty state responsif.
- Redesign `resources/views/admin/instant/show.blade.php`: ringkasan pesanan & pembayaran, peta koordinat tujuan Leaflet + link Google Maps, bukti serah terima privat melalui route terotorisasi, form transisi state machine, dan timeline pengiriman.

---

## 6. Perubahan Arsitektur Pembayaran & Penonaktifan DOIT.id
- Menambahkan flag `payment.doit.allow_new_payments` (default `false`) di `config/payment.php`.
- `PaymentService::availableMethods()` dan `PaymentService::start()` menolak `doit_*` untuk seluruh pesanan baru **meskipun `DOIT_ENABLED=true` masih tersisa di `.env`**.
- `PaymentService::handleWebhook()` hanya mencari pembayaran legacy (`provider = 'doit'` dan `payment_method_id IS NULL`), sehingga webhook DOIT tidak pernah dapat menyentuh pembayaran manual.
- Checkout menampilkan **4 card metode pembayaran manual**: **QRIS**, **BCA**, **BNI**, **BRI**.
- Halaman pembayaran (`orders/show.blade.php`) menampilkan:
  - QRIS resmi (`public/assets/qris-planet-shoes-official.jpg`, NMID `ID1023269523933`).
  - BCA `3580631168`, BNI `1230184464`, dan **kedua rekening BRI** (`6830-0101-1743-537` & `0077-0114-9746-500`) a.n. `Reno Satriyo Pambudi` dengan tombol salin.
  - Form upload bukti gambar dengan pratinjau langsung, tombol hapus/ganti sebelum submit, dan batas ketat **JPG/JPEG/PNG/WebP maks. 5 MB** (PDF ditolak).
- CMS `/admin/payments` diperjelas label filter (`Menunggu pembayaran`, `Menunggu verifikasi`, `Pembayaran disetujui`, `Pembayaran ditolak`), info customer, rekening tujuan / NMID, serta tombol `Setujui Pembayaran` dan `Tolak Pembayaran` (wajib alasan).

---

## 7. Database Migration
1. `2027_01_01_000005_add_notes_to_customer_addresses_table.php` — additive, rollback aman (`dropColumn('notes')`).
2. `2027_01_01_000006_normalize_branch_instant_delivery_settings.php` — migrasi data idempotent untuk Purwokerto & Purbalingga.

---

## 8. Security Hardening
- Validasi server-side menyeluruh pada koordinat, jam operasional 24 jam, dan bukti pembayaran (`image` + MIME JPG/PNG/WebP + maks. 5 MB + UUID + disk privat `local`).
- Return-to-checkout divalidasi hanya ke path internal `/checkout`.
- DOIT.id diblokir keras untuk transaksi baru & webhook tidak dapat menyentuh pembayaran manual.
- Origin resmi Purwokerto bersifat readonly di CMS; admin Purbalingga tetap diblokir 403.
- `composer audit`: **No security vulnerability advisories found.**
- `npm audit --omit=dev`: **0 vulnerabilities.**

---

## 9. Hasil Pengujian
| Suite | Hasil |
|---|---|
| `npm run build` | Lulus (exit 0) |
| `npm test` | **239 / 239 lulus** |
| PHPUnit targeted (`CustomerAddressTest`, `InstantDeliveryTest`, `InstantBranchGateTest`, `InstantDeliveryAdminCmsTest`, `ManualPaymentWorkflowTest`, `PaymentWebhookReconciliationTest`, `PaymentWebhookSignatureTest`) | **57 / 57 lulus** (setelah fixture jam operasional & opt-in legacy DOIT disesuaikan) |
| PHPUnit `MasterPromptHardeningTest` | **6 / 6 lulus** (36 assertion) |
| PHPUnit regression (`AdminDoitIntegrationStatusTest`, `BranchIsolationTest`, `OrderCancellationAfterWebhookTest`, `AdminRegressionTest`, `CheckoutFlowTest`) | **50 / 50 lulus** (313 assertion) |
| `vendor/bin/pint --test` (file yang diubah/ditambah) | Lulus |
| `composer audit` & `npm audit --omit=dev` | 0 kerentanan |
| Playwright responsive QA (`1440×900`, `768×1024`, `390×844`, `360×800`) | **0 overflow, 0 JS/console error** |

---

## 10. Risiko Tersisa & Catatan
- Pastikan **scheduler** produksi menjalankan `php artisan schedule:run` untuk `payments:process-lifecycle`.
- File `.env` lokal masih menyimpan `DOIT_ENABLED=true`; kode sudah memblokir DOIT untuk semua transaksi baru melalui `DOIT_ALLOW_NEW_PAYMENTS=false`, tetapi disarankan menyetel `DOIT_ENABLED=false` di server produksi setelah audit historis selesai.
- Bukti transfer lama yang bertipe PDF (jika ada dari masa lalu) tetap aman dibaca lewat route stream historis; unggahan baru dibatasi ke JPG/JPEG/PNG/WebP maks. 5 MB.

---

## 11. Environment Variable yang Perlu Diperiksa saat Deployment
- `DOIT_ENABLED=false`
- `DOIT_ALLOW_NEW_PAYMENTS=false`
- `SHIPPING_INSTANT_ENABLED=true`
- `SHIPPING_INSTANT_RADIUS_KM=15`
- `SHIPPING_INSTANT_BRANCH=purwokerto`
- `APP_TIMEZONE=Asia/Jakarta` (evaluasi Instant sudah eksplisit menggunakan `Asia/Jakarta`).

---

## 12. Instruksi Deployment & QA Pasca-Deploy
1. Backup database produksi terlebih dahulu.
2. Pull branch setelah di-approve/merge ke `main`.
3. Jalankan:
   - `php artisan migrate --force`
   - `php artisan db:seed --class=PaymentMethodSeeder --force` (jika belum)
   - `npm ci && npm run build`
   - `php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache`
4. Verifikasi pasca-deploy:
   - `/akun#alamat`: tombol `+ Tambah Alamat Baru` muncul di desktop & mobile, simpan alamat + catatan + pin GPS/peta.
   - `/checkout`: pilih alamat baru, klik `Hitung ongkir`, verifikasi Instant tampil untuk Purwokerto (≤ 15 km, jam operasional) dan tidak tampil untuk Purbalingga.
   - `/admin/pengiriman/instant`: cek KPI cards, peta radius 15 km, format jam 24 jam, dan filter pesanan.
   - Checkout → pilih QRIS / BCA / BNI / BRI → unggah bukti JPG/PNG/WebP → verifikasi admin → status berubah ke `paid` satu kali.
