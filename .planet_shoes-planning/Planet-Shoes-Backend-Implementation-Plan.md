# BACKEND IMPLEMENTATION PLAN
## Planet Shoes Purwokerto — Panduan Teknis Backend Developer & AI Agents

**Versi:** 1.0  
**Tanggal penyusunan:** 15 Desember 2026  
**Repository:** `https://github.com/flexbox-studiocode/planet_shoes_purwokerto`  
**Stack target:** Laravel 13, PHP 8.4, MySQL 8.4, Blade, Tailwind CSS, Alpine.js, Vite  
**Ruang lingkup:** Paket 2 — Paket Bisnis  
**Dokumen:** Rencana implementasi backend, bukan bukti bahwa fitur-fitur di dalamnya telah selesai.

---

# 1. Tujuan Dokumen

Dokumen ini menjadi arahan kerja resmi bagi backend developer dan AI coding agents untuk membangun backend Planet Shoes Purwokerto secara bertahap, terukur, aman, dan sesuai ruang lingkup Paket 2.

Dokumen ini dirancang untuk:

1. Menetapkan urutan pengerjaan backend berdasarkan dependensi teknis.
2. Menjelaskan modul, tanggung jawab, aturan bisnis, dan hasil yang harus dibuat.
3. Menjadi acuan implementasi database MySQL dan relasi antartabel.
4. Menetapkan standar integrasi backend dengan frontend Blade/JavaScript yang sudah tersedia.
5. Menetapkan kriteria pengujian dan Definition of Done (DoD) setiap milestone.
6. Mencegah AI agents mengarang keputusan bisnis, API provider, atau kredensial.
7. Menjaga agar perubahan backend tidak merusak frontend yang sudah dikembangkan.

**Prinsip utama:** implementasikan backend secara bertahap. Jangan mengerjakan checkout atau pembayaran sebelum fondasi database, katalog, stok, dan cart tervalidasi.

# 2. Baseline Repository dan Kondisi Awal

Berdasarkan audit repository `main` yang dilakukan pada 15 Desember 2026, kondisi baseline yang perlu dijadikan titik awal adalah sebagai berikut.

| Area | Kondisi baseline audit |
|---|---|
| Laravel | Fondasi Laravel 13 sudah tersedia |
| PHP | Target PHP 8.4 |
| Frontend | Blade, CSS, JavaScript, Tailwind, Alpine, Vite |
| Routing | `routes/web.php` telah berisi rute storefront |
| Controller | Controller storefront dan SEO tersedia |
| Model | Model `User` dasar tersedia |
| Service | `SeoManager` tersedia |
| Database | Konfigurasi MySQL tersedia, migration domain bisnis belum ditemukan |
| Katalog | UI tersedia, data produk belum berasal dari database |
| Detail produk | Controller masih menolak akses produk dengan HTTP 404 |
| Cart | Interaksi sisi browser tersedia, belum menjadi cart backend |
| Autentikasi admin | Belum tersedia sebagai alur login aktif |
| Admin panel | Belum ditemukan |
| Checkout | Belum tersedia |
| Pembayaran | DOIT.id belum terintegrasi |
| Pengiriman | Provider/aggregator belum ditetapkan |
| Testing | Test frontend dan beberapa Laravel feature test tersedia; test transaksi bisnis belum tersedia |

Baseline tersebut harus diverifikasi ulang pada branch dan working tree yang benar sebelum implementasi dimulai. Jika repository telah berubah, catat perbedaannya terlebih dahulu dan jangan menganggap hasil audit lama sebagai kondisi terkini.

## 2.1 File dan modul yang perlu dipertahankan

Frontend yang sudah tersedia harus diperlakukan sebagai implementasi yang perlu diintegrasikan, bukan dibuat ulang tanpa alasan.

Contoh area yang perlu diaudit sebelum perubahan:

- `resources/views/`
- `resources/views/partials/`
- `resources/js/`
- `resources/css/`
- `routes/web.php`
- `app/Http/Controllers/Storefront/`
- `app/Services/SeoManager.php`
- `tests/`
- `vite.config.js`
- `package.json`
- `composer.json`

Jangan mengganti Blade menjadi React/Next.js atau memindahkan aplikasi ke arsitektur frontend terpisah tanpa persetujuan eksplisit.

# 3. Keputusan Produk dan Aturan Bisnis yang Mengikat

Bagian ini wajib dibaca sebelum menulis kode. Aturan bisnis lebih tinggi prioritasnya daripada asumsi teknis agent.

## 3.1 Ruang lingkup Paket 2

Fitur backend yang termasuk target Paket 2:

- Autentikasi admin.
- Satu Admin Console terpusat.
- Pengelolaan dua profil cabang.
- Kategori, brand, produk, varian, dan gambar produk.
- Katalog produk publik.
- Stok global per varian.
- Histori pergerakan stok.
- Keranjang guest.
- Checkout guest.
- Kalkulasi total transaksi di server.
- Kalkulasi ongkir melalui provider yang disetujui.
- Pembuatan dan pengelolaan pesanan.
- Pembayaran DOIT.id melalui kanal yang aktif pada akun merchant.
- Transfer bank manual dengan upload bukti dan verifikasi admin.
- Verifikasi webhook pembayaran.
- Pengelolaan status pesanan.
- Input nomor resi oleh admin.
- Banner dan voucher.
- Rating dan komentar.
- Laporan penjualan dan ekspor Excel.
- Pengelolaan informasi cabang.

## 3.2 Fitur yang tidak boleh ditambahkan sebagai asumsi

Fitur berikut berada di luar baseline Paket 2 atau belum mendapat persetujuan final:

- Akun pelanggan, login pelanggan, dan registrasi pelanggan.
- Wishlist/favorites dan loyalty points.
- Stok terpisah per cabang.
- Admin terpisah per cabang.
- Origin pengiriman berbeda per cabang.
- Tracking kurir otomatis.
- Notifikasi otomatis WhatsApp/email.
- Flash sale dan bundle.
- Foto pada ulasan.
- Bulk shipping labels.
- Local Delivery radius 10 km per cabang.
- Refund/retur dengan kebijakan baru yang belum disetujui.

Jangan mengimplementasikan fitur tersebut hanya karena mudah secara teknis atau ditemukan dalam desain lama.

## 3.3 Aturan cabang

1. Planet Shoes memiliki profil cabang Purwokerto dan Purbalingga.
2. Cabang ditampilkan sebagai informasi toko.
3. Pemilihan cabang oleh pengunjung merupakan preferensi browsing/informasi.
4. Pemilihan cabang tidak mengubah harga, stok, admin, atau origin pengiriman.
5. Produk dan stok bersifat global.
6. Hanya ada satu Admin Console.
7. Alamat, koordinat, nomor WhatsApp, jam operasional, dan tautan Maps resmi harus berasal dari klien atau sumber yang telah diverifikasi.

**Larangan:** jangan menambahkan `branch_id` ke tabel inventory sebagai pemisah stok cabang.

## 3.4 Aturan pelanggan dan cart

- Checkout menggunakan guest checkout.
- Pelanggan tidak wajib membuat akun.
- Cart guest dapat dihubungkan dengan session/token guest yang aman.
- Harga dan stok yang dikirim browser tidak boleh dipercaya.
- Backend harus mengambil ulang data produk, varian, harga, dan stok ketika cart dibaca dan ketika checkout dilakukan.
- Jangan menyimpan data pembayaran sensitif yang tidak dibutuhkan.

## 3.5 Aturan stok

- Stok bersifat global per product variant.
- Seluruh perubahan stok harus memiliki histori.
- Operasi stok kritis harus memakai database transaction dan row locking.
- Strategi reservasi stok saat order belum dibayar masih memerlukan persetujuan bisnis.
- Rekomendasi teknis reservasi sementara boleh disiapkan sebagai desain, tetapi jangan diaktifkan sebelum kebijakan durasi, pelepasan, dan status order disetujui.

## 3.6 Aturan pembayaran

- DOIT.id merupakan payment gateway yang dipilih.
- QRIS dan Virtual Account hanya boleh ditampilkan jika kanal tersebut aktif pada akun merchant.
- E-wallet dipenuhi melalui QRIS atau kanal merchant yang benar-benar tersedia.
- Jangan menjanjikan direct e-wallet sebelum merchant mengonfirmasi kanalnya.
- Transfer manual tetap disediakan.
- Pembayaran otomatis hanya dianggap berhasil setelah notifikasi server-to-server diverifikasi.
- Redirect browser bukan bukti pembayaran.
- Webhook harus idempotent.
- Endpoint, signature, payload, status, dan mekanisme acknowledgement harus mengikuti dokumentasi merchant DOIT.id yang aktual. Jangan mengarang kontrak API.

## 3.7 Aturan pengiriman

- Paket 2 mencakup kalkulasi ongkir hingga kecamatan melalui provider yang disetujui.
- Provider/aggregator, origin pusat, daftar kurir, layanan, kredensial, dan fallback masih perlu dikonfirmasi.
- Admin memasukkan nomor resi.
- Tidak ada tracking otomatis pada baseline.
- Jangan menampilkan tarif fiktif jika provider gagal.
- Simpan snapshot tarif dan layanan yang dipilih ke pesanan.

# 4. Arsitektur Backend yang Dituju

Gunakan **modular monolith Laravel**. Satu aplikasi Laravel menangani storefront, admin console, domain bisnis, dan integrasi provider.

Tidak perlu membuat microservices untuk tahap ini.

## 4.1 Alur arsitektur

```text
Customer Storefront (Blade + JavaScript)
                 |
                 v
          Laravel Web Routes
                 |
                 v
       Middleware / Validation
                 |
                 v
       Controllers (HTTP Layer)
                 |
                 v
       Application / Domain Services
       |        |        |        |
       v        v        v        v
    Catalog  Cart   Checkout   Payment
       |        |        |        |
       +--------+--------+--------+
                 |
                 v
          Eloquent Models
                 |
                 v
              MySQL 8.4
                 |
       +---------+----------+
       |                    |
       v                    v
    DOIT.id             Shipping Provider
```

## 4.2 Tanggung jawab setiap lapisan

### Routes

- Mendefinisikan URL dan HTTP method.
- Mengelompokkan rute storefront, admin, dan webhook.
- Memasang middleware yang sesuai.
- Tidak menampung logika bisnis.

### Controllers

- Menerima HTTP request.
- Memanggil Form Request untuk validasi.
- Memanggil service/use case.
- Mengembalikan Blade view, redirect, atau JSON sesuai kebutuhan.
- Tidak menampung perhitungan transaksi yang kompleks.

### Form Requests

- Validasi input.
- Normalisasi data yang aman.
- Otorisasi request jika relevan.
- Pesan validasi berbahasa Indonesia.

### Services / Actions

- Menjalankan proses bisnis.
- Mengatur transaksi database.
- Mengintegrasikan provider eksternal.
- Mengembalikan hasil yang konsisten.
- Tidak bergantung langsung pada struktur tampilan.

### Models

- Merepresentasikan entitas database.
- Mendefinisikan relasi, casts, dan scope.
- Tidak menjadi tempat menumpuk seluruh proses checkout atau integrasi gateway.

### Policies / Gates

- Mengatur hak akses admin.
- Memastikan otorisasi dilakukan di server.
- Menolak akses secara default jika tidak ada izin.

### Jobs / Events

- Menjalankan pekerjaan asinkron jika memang dibutuhkan.
- Contoh: pemrosesan laporan berat atau pekerjaan pascatransaksi.
- Jangan menambah queue hanya sebagai dekorasi; tentukan retry, timeout, dan monitoring.

## 4.3 Struktur direktori yang direkomendasikan

Struktur berikut adalah target bertahap. Tidak perlu membuat seluruh direktori kosong pada awal proyek.

```text
app/
├── Actions/
│   ├── Cart/
│   ├── Checkout/
│   ├── Inventory/
│   ├── Orders/
│   └── Payments/
├── Enums/
│   ├── OrderStatus.php
│   ├── PaymentStatus.php
│   └── ProductStatus.php
├── Http/
│   ├── Controllers/
│   │   ├── Admin/
│   │   ├── Storefront/
│   │   └── Webhooks/
│   ├── Middleware/
│   └── Requests/
│       ├── Admin/
│       └── Storefront/
├── Jobs/
├── Models/
├── Policies/
├── Services/
│   ├── Catalog/
│   ├── Inventory/
│   ├── Payment/
│   ├── Shipping/
│   └── Reporting/
└── Support/
    ├── Money/
    └── Security/

database/
├── factories/
├── migrations/
└── seeders/

resources/
├── views/
│   ├── admin/
│   └── ... (storefront yang sudah ada)
└── ...

routes/
├── web.php
└── console.php

tests/
├── Feature/
│   ├── Admin/
│   ├── Catalog/
│   ├── Cart/
│   ├── Checkout/
│   ├── Inventory/
│   ├── Orders/
│   ├── Payments/
│   └── Shipping/
└── Unit/
```

# 5. Standar Teknis Wajib

## 5.1 Versi dan dependency

- PHP 8.4.
- Laravel 13.
- MySQL 8.4.
- InnoDB.
- `utf8mb4` dan collation `utf8mb4_unicode_ci`, kecuali ada alasan kompatibilitas yang terdokumentasi.
- Composer untuk dependency PHP.
- npm/Vite untuk asset frontend.
- Gunakan versi dependency yang kompatibel dengan Laravel 13.
- Jangan memperbarui dependency mayor tanpa mengevaluasi kompatibilitas dan dampaknya.

Periksa versi runtime aktual sebelum menjalankan install, migration, atau test.

## 5.2 Konvensi database

- Nama tabel menggunakan snake_case dan plural.
- Primary key konsisten.
- Foreign key eksplisit.
- Gunakan unique constraint untuk nilai yang harus unik.
- Uang menggunakan `DECIMAL`, bukan `FLOAT` atau `DOUBLE`.
- Kuantitas stok menggunakan integer.
- Waktu disimpan konsisten; gunakan timezone aplikasi yang telah ditentukan.
- Gunakan soft delete hanya jika dibutuhkan dan tidak merusak histori transaksi.
- Tambahkan index berdasarkan query nyata.
- Migration harus dapat dijalankan dari database kosong.
- Jangan mengubah skema production secara manual.

## 5.3 Penanganan uang

- Nilai uang disimpan sebagai `DECIMAL` dengan presisi memadai.
- Jangan memakai floating point untuk menghitung harga.
- Format Rupiah dilakukan pada presentation layer.
- Backend menjadi sumber kebenaran subtotal, diskon, ongkir, dan grand total.
- Snapshot harga pada order item tidak berubah ketika harga katalog berubah.

## 5.4 Keamanan

Wajib menerapkan:

- Password hashing Laravel.
- CSRF untuk form mutasi web.
- Server-side validation.
- Server-side authorization.
- Rate limiting pada login, checkout sensitif, dan endpoint yang rawan abuse.
- Output escaping pada Blade.
- Query aman melalui Eloquent/Query Builder.
- Upload file dengan validasi MIME, ukuran, ekstensi, dan penyimpanan private/public yang tepat.
- Secret hanya di environment/config rahasia.
- HTTPS pada staging/production.
- Redaksi data sensitif pada log.
- Proteksi IDOR pada akses pesanan guest.
- Verifikasi signature/authentication webhook sesuai kontrak provider.
- Idempotency pada callback pembayaran.
- Backup database dan prosedur restore.

# 6. Rencana Implementasi Berbasis Milestone

Milestone harus dikerjakan sesuai urutan dependensi. Milestone tidak boleh dinyatakan selesai hanya karena file telah dibuat.

---

# MILESTONE 0 — Audit Teknis dan Persiapan Lingkungan

**Prioritas:** P0 — wajib sebelum coding backend.

## Tujuan

Memastikan developer memahami kondisi repository, runtime, dependency, aturan agent, dan batas scope.

## Pekerjaan

1. Periksa branch aktif dan working tree.
2. Periksa commit terbaru dan perubahan lokal.
3. Baca `README.md`, `MIGRATION.md`, `RUNTIME-REVIEW.md`, dan dokumen teknis relevan.
4. Baca instruksi agent yang berlaku.
5. Verifikasi folder terlindungi.
6. Periksa `composer.json`, `composer.lock`, `package.json`, dan `package-lock.json`.
7. Verifikasi PHP 8.4 dan ekstensi yang dibutuhkan Laravel.
8. Verifikasi koneksi MySQL 8.4 di lingkungan lokal.
9. Jalankan test yang sudah tersedia sebelum perubahan.
10. Catat hasil baseline.

## Output

- Laporan audit awal.
- Daftar dependency dan versi runtime.
- Daftar test baseline dan hasilnya.
- Daftar blocker.
- Rencana perubahan file.

## Acceptance Criteria

- Aplikasi dapat dijalankan di lingkungan lokal atau blocker runtime tercatat jelas.
- Test baseline dicatat.
- Tidak ada perubahan pada file terlindungi.
- Tidak ada secret yang dicetak atau di-commit.

---

# MILESTONE 1 — Fondasi Database dan Konfigurasi Laravel

**Prioritas:** P0.

## Tujuan

Membangun fondasi database yang dapat dipakai oleh seluruh modul bisnis.

## Pekerjaan

1. Verifikasi `.env.example`.
2. Pastikan konfigurasi koneksi MySQL konsisten.
3. Buat migration tabel inti.
4. Tentukan urutan migration berdasarkan foreign key.
5. Tentukan tipe data, index, unique constraint, dan foreign key.
6. Buat factory untuk data pengujian.
7. Buat seeder development yang aman.
8. Uji fresh migration pada database kosong.
9. Uji rollback migration pada database lokal.
10. Dokumentasikan cara setup database.

## Tabel tahap awal

- `users`
- `password_reset_tokens` jika mekanisme reset admin digunakan.
- `sessions` jika session database dipilih.
- `branches`
- `categories`
- `brands`
- `products`
- `product_variants`
- `product_images`
- `inventories`
- `inventory_movements`

Tabel transaksi seperti `orders`, `payments`, dan `shipments` dibuat pada milestone terkait setelah desain domainnya disepakati.

## Catatan penting

Jangan membuat tabel pelanggan hanya untuk memenuhi pola e-commerce umum. Baseline proyek adalah guest checkout. Jika membutuhkan data penerima, simpan snapshot penerima pada order sesuai kebutuhan dan prinsip minimisasi data.

## Acceptance Criteria

- `php artisan migrate:fresh` berhasil pada database development.
- Foreign key dan unique constraint bekerja.
- Seeder tidak berisi kredensial atau data pelanggan nyata.
- Test migration/schema dasar lulus.
- Tidak ada data production yang dipakai untuk pengujian.

---

# MILESTONE 2 — Autentikasi Admin dan Authorization

**Prioritas:** P0.

## Tujuan

Menyediakan akses aman untuk satu Admin Console terpusat.

## Pekerjaan

1. Audit model `User` dan konfigurasi auth Laravel.
2. Tentukan mekanisme login admin berbasis session.
3. Implementasikan login dan logout.
4. Implementasikan middleware autentikasi admin.
5. Implementasikan role/permission sesuai kebutuhan operasional yang disetujui.
6. Buat Gate/Policy untuk resource penting.
7. Lindungi seluruh route admin.
8. Tambahkan rate limit login.
9. Buat mekanisme pembuatan akun admin pertama yang aman.
10. Pastikan registrasi publik tidak tersedia.
11. Tambahkan test akses tanpa login, login valid, login invalid, logout, dan otorisasi.

## Prinsip

- Tidak ada registrasi admin publik.
- Tidak ada login pelanggan pada baseline Paket 2.
- Jangan menaruh password default di repository.
- Jangan mengandalkan penyembunyian tombol di frontend sebagai authorization.
- Semua tindakan admin diverifikasi di backend.

## Acceptance Criteria

- Admin dapat login dan logout.
- Pengunjung tanpa sesi admin tidak dapat mengakses route admin.
- User tanpa permission ditolak.
- Session diregenerasi setelah login.
- Rate limit aktif.
- Test authorization lulus.

---

# MILESTONE 3 — Master Data Cabang, Kategori, dan Brand

**Prioritas:** P1.

## Tujuan

Menyediakan master data yang menjadi fondasi katalog.

## Pekerjaan

### Cabang

- CRUD profil cabang.
- Nama, slug, alamat, kontak, jam operasional, tautan Maps.
- Status aktif.
- Validasi data.
- Satu panel untuk kedua cabang.
- Tidak ada inventory per cabang.

### Kategori

- CRUD kategori.
- Nama dan slug unik.
- Deskripsi bila diperlukan.
- Status aktif.
- Pengurutan tampilan.
- Relasi ke produk.

### Brand

- CRUD brand.
- Nama dan slug unik.
- Logo.
- Status aktif.
- Relasi ke produk.

## Acceptance Criteria

- Admin dapat mengelola dua profil cabang dari satu panel.
- Kategori dan brand dapat dibuat, diubah, diarsipkan/nonaktifkan.
- Slug unik.
- Data nonaktif tidak tampil pada katalog publik.
- Test CRUD dan authorization lulus.

---

# MILESTONE 4 — Katalog Produk dan Varian

**Prioritas:** P1.

## Tujuan

Membangun katalog yang menjadi sumber data tunggal untuk storefront.

## Pekerjaan

### Produk

- CRUD produk.
- Nama, slug, deskripsi.
- Kategori dan brand.
- Status draft/active/inactive sesuai kebutuhan.
- SEO metadata jika diperlukan.
- Produk yang belum aktif tidak tampil di publik.

### Varian

- Ukuran dan atribut varian.
- SKU unik.
- Harga jual.
- Harga pembanding jika digunakan.
- Status aktif.
- Validasi bahwa varian termasuk produk yang benar.

### Gambar

- Upload gambar produk.
- Validasi MIME dan ukuran.
- Penyimpanan pada disk yang tepat.
- Pengurutan gambar.
- Gambar utama.
- Penghapusan gambar dengan aturan yang aman.
- Jangan menerima path file dari browser sebagai path server.

### Katalog publik

- Ambil produk aktif dari database.
- Pagination.
- Filter kategori.
- Filter brand.
- Pencarian.
- Filter ukuran jika datanya tersedia.
- Filter harga.
- Sorting.
- Detail produk berdasarkan slug.
- Produk tidak ditemukan menghasilkan 404.
- Produk nonaktif tidak dapat dibeli.

## Integrasi frontend

Audit `resources/js/catalog.js`, `resources/js/storefront.js`, `resources/views/catalog.blade.php`, dan `resources/views/product.blade.php`.

Saat integrasi:
- Hapus ketergantungan terhadap array produk kosong atau fixture lama.
- Jangan menyalin seluruh katalog database ke hardcoded JavaScript.
- Pilih pola server-rendered Blade atau endpoint JSON yang konsisten.
- Pertahankan kontrak data yang jelas.
- Pastikan filter URL tetap dapat dibagikan/bookmark.
- Pastikan detail produk menerima data dari controller.
- Pertahankan komponen visual yang telah ada selama tidak menghambat fungsi.

## Acceptance Criteria

- Admin dapat membuat dan mengubah produk serta varian.
- Katalog menampilkan data MySQL.
- Detail produk aktif dapat dibuka.
- Produk nonaktif/invalid menghasilkan respons yang tepat.
- Pencarian, filter, sorting, pagination bekerja.
- Harga dan varian yang ditampilkan berasal dari server.
- Test katalog dan upload lulus.

---

# MILESTONE 5 — Inventory Global dan Histori Stok

**Prioritas:** P1.

## Tujuan

Mengelola stok global secara konsisten dan mencegah stok negatif/overselling.

## Pekerjaan

1. Implementasikan inventory per product variant.
2. Pastikan tidak ada pemisahan stok per cabang.
3. Implementasikan penyesuaian stok oleh admin.
4. Simpan inventory movement untuk setiap perubahan.
5. Catat kuantitas sebelum, perubahan, dan sesudah.
6. Catat alasan dan admin yang melakukan perubahan.
7. Gunakan transaksi database.
8. Gunakan `lockForUpdate()` pada operasi stok yang kritis.
9. Validasi kuantitas tidak negatif.
10. Buat tampilan riwayat stok pada admin.

## Jenis pergerakan stok

Contoh jenis yang dapat digunakan:

- `initial_stock`
- `stock_in`
- `stock_adjustment`
- `order_deduction`
- `order_release`
- `return_restock` hanya jika kebijakan retur telah disetujui.

Nama final harus konsisten dengan implementasi enum/domain.

## Reservasi stok

Sebelum implementasi, minta keputusan tertulis tentang:
- Apakah stok direservasi saat order dibuat?
- Berapa lama reservasi berlaku?
- Kapan stok dilepas?
- Bagaimana menangani webhook terlambat?
- Bagaimana menangani pembayaran sukses setelah order expired?

Jangan mengaktifkan kebijakan reservasi berdasarkan asumsi agent.

## Acceptance Criteria

- Stok tercatat per varian secara global.
- Setiap perubahan stok memiliki movement.
- Stok tidak dapat menjadi negatif melalui jalur aplikasi.
- Operasi bersamaan tidak menyebabkan overselling.
- Test concurrency/transaction lulus.

---

# MILESTONE 6 — Cart Guest

**Prioritas:** P1.

## Tujuan

Mengubah cart browser menjadi cart guest yang tervalidasi server.

## Pekerjaan

1. Tentukan identitas cart guest menggunakan session atau token acak yang aman.
2. Buat tabel `carts` dan `cart_items`.
3. Tentukan masa berlaku cart.
4. Implementasikan tambah item.
5. Implementasikan ubah kuantitas.
6. Implementasikan hapus item.
7. Implementasikan clear cart.
8. Validasi produk dan varian aktif.
9. Validasi kuantitas.
10. Ambil harga terbaru dari database.
11. Tampilkan ringkasan subtotal dari hasil backend.
12. Sinkronkan UI cart dengan respons server.
13. Tangani cart kedaluwarsa dan produk nonaktif.

## Keamanan

- Jangan menerima unit price dari browser sebagai nilai final.
- Jangan menerima subtotal/grand total dari browser sebagai nilai final.
- Jangan mempercayai product name atau SKU dari browser.
- Gunakan token/session yang tidak mudah ditebak.
- Cegah akses cart milik guest lain.

## Acceptance Criteria

- Cart bertahan sesuai kebijakan session/expiry.
- Pengguna dapat mengelola item.
- Harga berasal dari database.
- Produk/varian nonaktif ditolak.
- Cart tidak dapat diakses guest lain.
- Test cart guest lulus.

---

# MILESTONE 7 — Checkout Guest dan Pembuatan Order

**Prioritas:** P1.

## Tujuan

Membuat pesanan dengan total yang dihitung sepenuhnya oleh backend.

## Pekerjaan

1. Finalisasi field penerima dan alamat.
2. Buat validasi checkout.
3. Ambil ulang cart dari database.
4. Validasi produk, varian, status, dan harga.
5. Validasi stok.
6. Validasi voucher jika milestone promosi sudah tersedia.
7. Hitung subtotal.
8. Hitung diskon.
9. Ambil tarif pengiriman tervalidasi dari modul shipping.
10. Hitung grand total.
11. Buat nomor order unik.
12. Buat order dan order items.
13. Simpan snapshot nama produk, SKU, varian, harga, kuantitas, dan total baris.
14. Simpan snapshot alamat dan penerima sesuai kebutuhan operasional.
15. Buat status awal order dan payment yang sesuai.
16. Terapkan strategi stok hanya setelah keputusan reservasi disetujui.
17. Gunakan transaksi database.
18. Pastikan request ganda tidak membuat order duplikat tanpa sengaja.

## Data order minimum

- Nomor order unik.
- Data penerima.
- Nomor kontak.
- Alamat pengiriman.
- Detail kecamatan/kota/provinsi sesuai provider.
- Item snapshot.
- Subtotal.
- Diskon.
- Biaya pengiriman.
- Grand total.
- Layanan pengiriman.
- Snapshot tarif.
- Status order.
- Status pembayaran.
- Timestamp.

## Acceptance Criteria

- Checkout guest berjalan tanpa akun.
- Harga dan total dihitung ulang oleh server.
- Order memiliki nomor unik.
- Snapshot transaksi tidak berubah ketika katalog berubah.
- Stok divalidasi secara atomik.
- Test checkout berhasil dan gagal lulus.

---

# MILESTONE 8 — Integrasi Shipping Provider

**Prioritas:** P1, tetapi implementasi provider menunggu keputusan bisnis.

## Blocker yang wajib diselesaikan

Sebelum coding integrasi, minta konfirmasi:

- Provider atau aggregator yang dipilih.
- Origin pengiriman pusat.
- Daftar kurir dan layanan.
- Format alamat yang diwajibkan.
- Kredensial sandbox dan production.
- Batas wilayah layanan.
- Kebijakan ketika API provider tidak tersedia.
- Pajak/biaya tambahan jika ada.

Jangan memilih provider sendiri dan jangan mengarang endpoint.

## Desain teknis

Buat adapter/interface agar domain checkout tidak terikat ke satu vendor.

Contoh kontrak konseptual:

```php
interface ShippingRateProvider
{
    public function calculateRates(ShippingAddress $address, array $packages): array;
}
```

Kode di atas adalah ilustrasi kontrak internal, bukan API provider.

## Pekerjaan

1. Buat DTO alamat dan paket.
2. Buat adapter provider setelah keputusan disetujui.
3. Implementasikan timeout dan penanganan error.
4. Validasi respons provider.
5. Normalisasi layanan dan tarif.
6. Simpan snapshot tarif ke order.
7. Hindari menahan transaksi database ketika memanggil API eksternal.
8. Jangan membuat tarif default palsu ketika provider gagal.
9. Tambahkan test menggunakan mock/fake provider.
10. Tambahkan test sandbox jika kredensial tersedia.

## Acceptance Criteria

- Tarif berasal dari provider yang disetujui.
- Tarif dan layanan yang dipilih tersimpan sebagai snapshot.
- Kegagalan provider ditangani dengan jelas.
- Tidak ada tarif fiktif.
- Test adapter dan skenario error lulus.

---

# MILESTONE 9 — Pembayaran DOIT.id dan Transfer Manual

**Prioritas:** P1, bergantung pada akses merchant.

## Blocker yang wajib diselesaikan

- Status akun merchant DOIT.id.
- Dokumentasi merchant terbaru.
- Kredensial sandbox.
- Kredensial production melalui kanal aman.
- Kanal QRIS yang aktif.
- Bank Virtual Account yang aktif.
- Format signature/authentication webhook.
- Status transaksi dan mapping status.
- Masa berlaku pembayaran.
- Kebijakan pembatalan, refund, dan transaksi terlambat.

Jangan menaruh credential di repository, prompt publik, atau log.

## 9.1 Desain domain pembayaran

Pisahkan:
- Order.
- Payment.
- Provider reference.
- Payment notification/webhook.
- Status internal.

Satu order dapat memiliki beberapa percobaan pembayaran jika kebijakan bisnis mengizinkan. Jangan menimpa histori transaksi lama.

## 9.2 DOIT.id

Pekerjaan:

1. Pelajari dokumentasi merchant.
2. Catat endpoint, authentication, request, response, dan status.
3. Buat adapter `PaymentGateway`.
4. Buat payment record berstatus awal yang sesuai.
5. Buat payment request melalui server.
6. Simpan provider reference.
7. Tampilkan instruksi pembayaran ke pelanggan.
8. Buat endpoint webhook khusus.
9. Verifikasi signature/authentication.
10. Cocokkan reference, order, nominal, dan mata uang.
11. Proses webhook secara idempotent.
12. Simpan event yang telah disanitasi.
13. Cegah status paid diturunkan oleh event lama.
14. Tangani pending, success, failed, expired, cancelled, dan status lain sesuai dokumentasi.
15. Buat mekanisme rekonsiliasi bila dibutuhkan.
16. Uji webhook valid, invalid, duplikat, terlambat, dan nominal tidak cocok.

## 9.3 Transfer manual

Pekerjaan:

1. Tampilkan instruksi rekening resmi dari klien.
2. Pelanggan dapat mengunggah bukti transfer.
3. Validasi tipe dan ukuran file.
4. Simpan bukti di storage private.
5. Batasi akses bukti hanya untuk admin berwenang.
6. Admin dapat menyetujui atau menolak.
7. Catat admin, waktu, dan alasan keputusan.
8. Status paid hanya setelah approval yang sah.
9. Jangan menganggap upload bukti sebagai pembayaran berhasil.

## Acceptance Criteria

- Pembayaran DOIT.id mengikuti dokumentasi merchant.
- Webhook diverifikasi.
- Webhook duplikat tidak menggandakan efek.
- Nominal/reference tidak cocok ditolak dan dicatat.
- Transfer manual membutuhkan approval admin.
- Bukti transfer tidak dapat diakses publik.
- Tidak ada secret dalam source/log.
- Test pembayaran lulus.

---

# MILESTONE 10 — Order Management dan Status Pesanan

**Prioritas:** P1.

## Tujuan

Menyediakan alur operasional pesanan untuk admin dan halaman status bagi guest.

## Pekerjaan

1. Tetapkan state machine order.
2. Tetapkan state pembayaran secara terpisah.
3. Validasi transisi status.
4. Simpan histori status.
5. Buat daftar order pada admin.
6. Buat filter status/tanggal/nomor order.
7. Buat detail order.
8. Buat aksi admin sesuai transisi yang diizinkan.
9. Input nomor resi.
10. Tampilkan status order kepada guest melalui token akses yang kuat.
11. Jangan menggunakan ID berurutan sebagai satu-satunya proteksi akses order.
12. Catat aktor dan waktu perubahan.

## Catatan

Status final harus disepakati dengan operasional toko. Jangan mencampur status pembayaran dengan status pemenuhan pesanan.

Contoh konseptual status order:
- `pending_payment`
- `processing`
- `ready_to_ship`
- `shipped`
- `completed`
- `cancelled`

Contoh konseptual status payment:
- `pending`
- `paid`
- `failed`
- `expired`
- `cancelled`
- `refunded` jika kebijakan refund telah disetujui.

Daftar di atas harus divalidasi terhadap alur bisnis final sebelum dijadikan enum permanen.

## Acceptance Criteria

- Transisi status tervalidasi.
- Histori status tersimpan.
- Resi dapat dimasukkan admin.
- Guest hanya dapat melihat order yang berhak diakses.
- Tidak ada tracking otomatis yang diklaim.
- Test order lifecycle lulus.

---

# MILESTONE 11 — Voucher, Banner, dan Ulasan

**Prioritas:** P2.

## Voucher

- CRUD voucher.
- Kode unik.
- Periode aktif.
- Jenis diskon.
- Nilai diskon.
- Minimum transaksi.
- Batas penggunaan.
- Batas penggunaan per order/aturan pelanggan guest yang disepakati.
- Validasi server-side.
- Histori penggunaan.
- Cegah penggunaan ganda saat request bersamaan.

Jangan menerapkan kombinasi voucher yang tidak didefinisikan.

## Banner

- CRUD banner.
- Gambar.
- Judul dan deskripsi.
- Link tujuan.
- Periode tampil.
- Status aktif.
- Pengurutan.

## Ulasan

- Rating bintang.
- Komentar.
- Moderasi admin.
- Validasi input dan rate limit.
- Kebijakan siapa yang boleh mengulas harus diputuskan. Jangan mengasumsikan verifikasi pembelian jika belum ditentukan.

## Acceptance Criteria

- Admin dapat mengelola voucher/banner/ulasan.
- Voucher divalidasi di backend.
- Periode dan kuota dihormati.
- Ulasan dapat dimoderasi.
- Test aturan promosi lulus.

---

# MILESTONE 12 — Reporting dan Ekspor Excel

**Prioritas:** P2.

## Tujuan

Menyediakan laporan operasional yang konsisten dengan data transaksi.

## Pekerjaan

1. Sepakati definisi omzet.
2. Tentukan perlakuan order pending, cancelled, failed, dan refunded.
3. Buat filter tanggal.
4. Buat ringkasan jumlah order.
5. Buat ringkasan penjualan.
6. Buat ringkasan produk terjual.
7. Buat laporan stok.
8. Buat ekspor Excel.
9. Terapkan authorization admin.
10. Batasi rentang tanggal/ukuran ekspor untuk mencegah beban berlebih.
11. Pastikan angka laporan sesuai query sumber.

## Acceptance Criteria

- Definisi metrik terdokumentasi.
- Angka laporan dapat direkonsiliasi dengan order.
- Export menghormati filter.
- Akses hanya untuk admin berwenang.
- Test perhitungan laporan lulus.

---

# MILESTONE 13 — Audit Trail, Observability, dan Operasional

**Prioritas:** P1 sebelum production.

## Pekerjaan

- Catat perubahan stok.
- Catat perubahan status order.
- Catat approval transfer manual.
- Catat tindakan admin yang sensitif.
- Redaksi credential, token, dan data sensitif.
- Atur log level per environment.
- Atur monitoring error.
- Atur backup database.
- Uji pemulihan backup.
- Dokumentasikan prosedur deployment dan rollback.
- Dokumentasikan prosedur penanganan webhook gagal.
- Dokumentasikan prosedur rekonsiliasi pembayaran.

## Acceptance Criteria

- Aktivitas kritis dapat ditelusuri.
- Log tidak membocorkan secret.
- Backup dapat dipulihkan di lingkungan uji.
- Prosedur operasional tersedia.

---

# MILESTONE 14 — QA, UAT, dan Deployment Readiness

**Prioritas:** P0 sebelum rilis.

## Test wajib

### Database
- Fresh migration.
- Rollback migration.
- Foreign key.
- Unique constraint.
- Index query utama.

### Authentication & authorization
- Login valid/invalid.
- Logout.
- Session regeneration.
- Rate limit.
- Akses admin tanpa login.
- Akses role/permission yang tidak sesuai.

### Catalog
- Produk aktif/nonaktif.
- Varian aktif/nonaktif.
- Pencarian.
- Filter.
- Sorting.
- Pagination.
- Detail slug.
- Upload gambar.

### Inventory
- Stok masuk.
- Penyesuaian stok.
- Stok tidak negatif.
- Histori movement.
- Dua checkout bersamaan untuk stok terbatas.

### Cart & checkout
- Tambah/ubah/hapus cart.
- Cart guest isolation.
- Harga browser dimanipulasi.
- Produk nonaktif.
- Varian tidak tersedia.
- Stok berubah sebelum checkout.
- Nominal total dimanipulasi.
- Request checkout ganda.

### Shipping
- Provider sukses.
- Provider timeout.
- Respons invalid.
- Tarif tidak tersedia.
- Snapshot tarif.

### Payment
- Webhook valid.
- Signature invalid.
- Nominal salah.
- Reference salah.
- Webhook duplikat.
- Webhook terlambat.
- Payment expired.
- Transfer manual menunggu approval.
- Bukti transfer tidak dapat diakses publik.

### Order
- Transisi valid.
- Transisi tidak valid.
- Akses guest yang sah.
- Akses token order yang salah.
- Input resi.

### Reporting
- Filter tanggal.
- Rekonsiliasi angka.
- Export sesuai filter.

### Regression frontend
- Beranda.
- Katalog.
- Detail produk.
- Keranjang.
- Cabang.
- Navigasi mobile.
- Form validation.
- Tidak ada kerusakan layout setelah integrasi.

## Deployment readiness

Target deployment yang telah direncanakan adalah VPS Ubuntu 24.04, Docker/Coolify, Nginx, MySQL, persistent storage, HTTPS, backup, dan monitoring.

Namun:
- Jangan mengubah VPS, DNS, domain, atau production tanpa instruksi eksplisit.
- Siapkan staging terlebih dahulu.
- Uji environment variable.
- Uji queue/scheduler jika digunakan.
- Uji storage permission.
- Uji backup dan restore.
- Siapkan rollback.
- Production hanya setelah persetujuan pemilik proyek/klien.

## Acceptance Criteria

- Tidak ada blocker keamanan kritis.
- Semua test wajib lulus atau pengecualian disetujui dan dicatat.
- UAT Paket 2 disetujui.
- Backup/restore diuji.
- Staging berjalan stabil.
- Rencana rollback tersedia.
- Production belum disentuh tanpa persetujuan.

# 7. Rancangan Database Konseptual

Bagian ini adalah acuan konseptual. Kolom final harus ditinjau saat membuat migration dan tidak boleh dianggap sebagai migration yang telah tersedia.

## 7.1 Master data

### `users`

Untuk admin internal.

Kolom konseptual:
- `id`
- `name`
- `email`
- `password`
- `email_verified_at` bila digunakan
- `remember_token`
- timestamps

Tambahkan role/permission sesuai kompleksitas kebutuhan. Jangan membuat registrasi pelanggan publik.

### `branches`

- `id`
- `name`
- `slug`
- `address`
- `phone`
- `whatsapp`
- `google_maps_url`
- `opening_hours`
- `is_active`
- timestamps

### `categories`

- `id`
- `name`
- `slug`
- `description`
- `is_active`
- `sort_order`
- timestamps

### `brands`

- `id`
- `name`
- `slug`
- `logo_path`
- `is_active`
- timestamps

### `products`

- `id`
- `category_id`
- `brand_id` nullable
- `name`
- `slug`
- `description`
- `status`
- timestamps

### `product_variants`

- `id`
- `product_id`
- `sku`
- `size` atau atribut varian yang telah disepakati
- `color` bila digunakan
- `price DECIMAL`
- `compare_at_price DECIMAL` nullable
- `is_active`
- timestamps

### `product_images`

- `id`
- `product_id`
- `path`
- `alt_text`
- `sort_order`
- `is_primary`
- timestamps

## 7.2 Inventory

### `inventories`

- `id`
- `product_variant_id` unique
- `quantity_on_hand`
- `quantity_reserved` hanya jika kebijakan reservasi disetujui
- timestamps

**Tidak ada `branch_id`.**

### `inventory_movements`

- `id`
- `product_variant_id`
- `movement_type`
- `quantity_delta`
- `quantity_before`
- `quantity_after`
- `reference_type` nullable
- `reference_id` nullable
- `reason`
- `created_by` nullable
- timestamps

## 7.3 Cart

### `carts`

- `id`
- `guest_token_hash` atau identitas session yang aman
- `expires_at`
- timestamps

Jangan menyimpan token akses mentah jika dapat disimpan dalam bentuk hash.

### `cart_items`

- `id`
- `cart_id`
- `product_variant_id`
- `quantity`
- timestamps

Tentukan unique constraint cart + variant agar item tidak terduplikasi tanpa sengaja.

## 7.4 Order

### `orders`

- `id`
- `order_number` unique
- `access_token_hash` atau mekanisme akses guest aman
- snapshot penerima
- snapshot alamat
- `subtotal DECIMAL`
- `discount_total DECIMAL`
- `shipping_cost DECIMAL`
- `grand_total DECIMAL`
- `order_status`
- `payment_status`
- `shipping_service`
- `shipping_rate_snapshot`
- `placed_at`
- timestamps

### `order_items`

- `id`
- `order_id`
- `product_variant_id` nullable untuk menjaga histori jika produk/varian diarsipkan
- snapshot nama produk
- snapshot SKU
- snapshot atribut varian
- `unit_price DECIMAL`
- `quantity`
- `line_total DECIMAL`
- timestamps

### `order_status_histories`

- `id`
- `order_id`
- `from_status`
- `to_status`
- `note`
- `changed_by` nullable
- timestamps

## 7.5 Payment

### `payments`

- `id`
- `order_id`
- `provider`
- `method`
- `provider_reference`
- `amount DECIMAL`
- `currency`
- `status`
- `paid_at`
- `expires_at`
- metadata yang telah disanitasi
- timestamps

### `payment_notifications`

- `id`
- `payment_id`
- `provider_event_id` nullable/unique jika provider menyediakan ID event yang stabil
- `provider_reference`
- `event_type`
- `payload_redacted`
- `signature_valid`
- `processing_status`
- `processed_at`
- timestamps

Jangan menyimpan secret, signature mentah yang sensitif, atau credential di metadata.

## 7.6 Shipment

### `shipments`

- `id`
- `order_id` unique jika satu shipment per order menjadi aturan final
- `provider`
- `service`
- `tracking_number`
- `shipped_at`
- `notes`
- timestamps

### `shipping_rates` (opsional)

Gunakan hanya jika dibutuhkan untuk cache/riwayat quote. Snapshot tarif yang dipilih tetap harus disimpan pada order.

## 7.7 Promotion, banner, review

Tabel yang direncanakan:
- `promotions`
- `promotion_usages`
- `banners`
- `reviews`

Kolom final ditetapkan ketika aturan voucher, moderasi, dan ulasan sudah disepakati.

# 8. Kontrak Integrasi Frontend dan Backend

## 8.1 Prinsip

- Pertahankan Blade sebagai server-rendered frontend utama.
- Gunakan form POST/PUT/PATCH/DELETE dengan CSRF untuk mutasi yang sesuai.
- Gunakan JSON endpoint hanya jika interaksi frontend benar-benar memerlukannya.
- Jangan membangun API layer terpisah tanpa kebutuhan yang jelas.
- Validasi ulang seluruh input di server.
- Kembalikan error validation yang dapat ditampilkan dengan jelas oleh frontend.

## 8.2 Rute storefront konseptual

Rute yang ada perlu diperiksa dan dikembangkan, bukan digandakan tanpa audit.

| Method | URL konseptual | Tujuan |
|---|---|---|
| GET | `/katalog` | Daftar produk |
| GET | `/produk/{slug}` | Detail produk |
| GET | `/keranjang` | Tampilan cart |
| POST | `/cart/items` | Tambah item |
| PATCH | `/cart/items/{item}` | Ubah kuantitas |
| DELETE | `/cart/items/{item}` | Hapus item |
| POST | `/cart/clear` | Kosongkan cart |
| GET | `/checkout` | Halaman checkout |
| POST | `/checkout` | Validasi dan buat order |
| GET | `/pesanan/{token}` | Status order guest |

URL di atas adalah usulan kontrak internal. Cocokkan dengan konvensi route repository dan jangan membuat duplikasi route.

## 8.3 Rute admin konseptual

Prefix `/admin` dan middleware admin.

Contoh kelompok resource:
- Dashboard.
- Cabang.
- Kategori.
- Brand.
- Produk.
- Varian.
- Inventory.
- Orders.
- Payments.
- Shipments.
- Promotions.
- Banners.
- Reviews.
- Reports.

Semua route admin harus dilindungi middleware dan policy.

## 8.4 Rute webhook

Webhook menggunakan route khusus, method sesuai dokumentasi provider, autentikasi provider, validasi payload, dan idempotency.

Pengecualian CSRF hanya boleh dibatasi pada endpoint webhook yang memang membutuhkan dan harus diganti dengan verifikasi autentikasi provider yang benar.

# 9. Standar Kode dan Engineering

## 9.1 Controller tipis

Controller tidak boleh memuat seluruh logika checkout, stok, payment, atau shipping. Pindahkan proses bisnis ke service/action yang dapat diuji.

## 9.2 Validasi terpusat

Gunakan Form Request untuk input kompleks. Hindari validasi yang tersebar dan berbeda-beda untuk proses yang sama.

## 9.3 Transaksi database

Gunakan `DB::transaction()` untuk operasi yang harus atomik.

Contoh:
- Membuat order dan order items.
- Perubahan stok dan movement.
- Memproses pembayaran yang mengubah state internal.

Jangan menahan transaksi database ketika menunggu request jaringan ke provider eksternal.

## 9.4 Idempotency

Proses yang dapat dipanggil berulang harus dirancang agar tidak menggandakan efek, terutama:
- Webhook pembayaran.
- Pembuatan order akibat retry.
- Pengurangan stok.
- Penggunaan voucher.

## 9.5 Error handling

- Gunakan exception yang tepat.
- Jangan menampilkan stack trace di production.
- Catat error dengan correlation/reference ID jika sesuai.
- Jangan mencatat password, token, secret, atau data pembayaran sensitif.
- Berikan pesan pengguna yang jelas tanpa membocorkan detail internal.

## 9.6 Dokumentasi

Setiap modul baru perlu memiliki:
- Tujuan modul.
- Aturan bisnis.
- Relasi database.
- Route/controller/service terkait.
- Cara menjalankan test.
- Keputusan yang belum final.

# 10. Quality Gates dan Definition of Done

Sebuah milestone hanya boleh diberi status **SELESAI** jika semua kondisi berikut terpenuhi:

1. Implementasi sesuai scope Paket 2.
2. Kode mengikuti struktur dan standar proyek.
3. Validasi server-side tersedia.
4. Authorization tersedia untuk operasi terlindungi.
5. Migration dapat dijalankan pada database kosong.
6. Test relevan dibuat.
7. Test lulus pada runtime target.
8. Tidak ada secret ter-commit.
9. Tidak ada regresi frontend yang diketahui.
10. Dokumentasi diperbarui di luar folder terlindungi.
11. Tidak ada keputusan bisnis yang diam-diam diasumsikan.
12. File terlindungi tidak berubah.

Status yang boleh digunakan:

- `BELUM DIMULAI`
- `SEDANG DIKERJAKAN`
- `TERHAMBAT`
- `SELESAI`

Jangan menggunakan persentase progres tanpa dasar pengukuran yang dapat diverifikasi.

# 11. Instruksi Khusus untuk AI Agents

Bagian ini merupakan aturan kerja wajib bagi OpenCode atau AI coding agents lain.

## 11.1 Sebelum mulai bekerja

1. Periksa branch dan working tree.
2. Baca `AGENTS.md`, `AGENT.md`, atau instruksi repository yang berlaku.
3. Baca dokumen PRD, database, arsitektur, dan roadmap yang menjadi sumber keputusan.
4. Audit implementasi yang sudah ada.
5. Jangan mengasumsikan kode belum ada hanya karena belum terlihat dari satu file.
6. Buat rencana perubahan sebelum mengedit.
7. Identifikasi file yang akan diubah.
8. Identifikasi test yang akan dijalankan.

## 11.2 Folder terlindungi

**DILARANG MENGUBAH ISI:**
- `.docs/`
- `.planet_shoes-planning/`

Larangan berlaku untuk:
- Edit manual.
- Hapus/pindah/rename.
- Formatter.
- Generator dokumentasi.
- Script otomatis.
- Rewrite atau perubahan encoding.

Boleh membaca file tersebut sebagai sumber arahan. Jangan menulis ke dalamnya.

Jika perlu membuat dokumentasi hasil implementasi, simpan di lokasi lain yang tidak dilindungi, misalnya `docs/backend/`, setelah memastikan lokasi tersebut tidak bertentangan dengan aturan repository.

## 11.3 Larangan asumsi

AI agent tidak boleh mengarang:
- Endpoint dan payload DOIT.id.
- Credential provider.
- Tarif kurir.
- Daftar bank VA aktif.
- Alamat dan koordinat cabang.
- Nomor rekening.
- Kebijakan reservasi stok.
- Kebijakan refund/retur.
- Status order final.
- Provider ongkir.
- Data produk resmi.
- Persetujuan fitur di luar Paket 2.

Jika informasi belum tersedia:
1. Tandai sebagai `BLOCKER`.
2. Jelaskan keputusan yang dibutuhkan.
3. Lanjutkan pekerjaan lain yang tidak bergantung pada keputusan tersebut.
4. Jangan mengisi nilai palsu untuk membuat test tampak lulus.

## 11.4 Aturan perubahan kode

- Jangan melakukan rewrite besar tanpa alasan teknis yang terbukti.
- Jangan mengganti stack.
- Jangan menghapus UI yang sudah ada hanya karena backend belum terhubung.
- Jangan membuat dummy data seolah-olah data produksi.
- Jangan menambahkan dependency tanpa evaluasi.
- Jangan mengubah `.env` production atau secret.
- Jangan melakukan deployment atau perubahan VPS/DNS/domain tanpa instruksi.
- Jangan mengubah fitur di luar milestone aktif.
- Jangan menyatakan test lulus jika tidak benar-benar dijalankan.
- Jangan menyatakan integrasi provider berhasil jika hanya menggunakan mock.

## 11.5 Cara menjalankan setiap milestone

Untuk setiap milestone:

1. Audit kondisi awal.
2. Tulis tujuan dan scope.
3. Tulis daftar file yang akan diubah.
4. Implementasikan bagian terkecil yang dapat diuji.
5. Jalankan formatter/linter yang tersedia.
6. Jalankan unit test.
7. Jalankan feature test.
8. Jalankan build frontend jika aset berubah.
9. Periksa diff.
10. Pastikan file terlindungi tidak berubah.
11. Catat blocker dan risiko.
12. Laporkan hasil.

## 11.6 Format laporan wajib AI Agent

Gunakan format berikut setiap selesai mengerjakan satu milestone:

```markdown
# Laporan Implementasi Backend

## 1. Identitas Pekerjaan
- Milestone:
- Tujuan:
- Branch:
- Commit:

## 2. Status
- Status: BELUM DIMULAI / SEDANG DIKERJAKAN / TERHAMBAT / SELESAI

## 3. Audit Sebelum Perubahan
- Kondisi awal:
- Temuan:
- Risiko:

## 4. Implementasi
- Fitur yang dibuat:
- Aturan bisnis yang diterapkan:
- Integrasi yang dibuat:

## 5. File Berubah
| File | Perubahan | Alasan |
|---|---|---|

## 6. Database
- Migration:
- Model/relasi:
- Index/constraint:
- Dampak data:

## 7. Pengujian
| Perintah/Test | Hasil | Catatan |
|---|---|---|

## 8. Keamanan
- Authorization:
- Validasi:
- Proteksi data:
- Secret/logging:

## 9. Blocker dan Keputusan
- Blocker:
- Keputusan yang dibutuhkan:

## 10. Regression Check
- Frontend:
- Backend:
- Database:

## 11. Folder Terlindungi
- `.docs/`: TIDAK DIUBAH
- `.planet_shoes-planning/`: TIDAK DIUBAH

## 12. Kesimpulan
- Hasil:
- Sisa pekerjaan:
- Rekomendasi milestone berikutnya:
```

# 12. Strategi Pengujian Otomatis

Gunakan PHPUnit/Pest sesuai konfigurasi repository yang benar-benar tersedia. Jangan memasang framework test kedua tanpa kebutuhan.

## 12.1 Piramida test

### Unit test

Untuk:
- Kalkulasi uang.
- Kalkulasi diskon.
- Validasi status.
- Normalisasi payload provider.
- Aturan voucher.
- Perhitungan kuantitas.

### Feature test

Untuk:
- Route storefront.
- Admin auth.
- CRUD.
- Cart guest.
- Checkout.
- Inventory.
- Payment webhook.
- Order lifecycle.
- Shipping quote.
- Reporting.

### Integration test

Untuk:
- MySQL transaction.
- Locking dan concurrency.
- Storage upload.
- Provider sandbox bila tersedia.
- Queue bila digunakan.

### Browser/UI regression

Untuk:
- Alur katalog ke detail.
- Tambah cart.
- Update cart.
- Checkout.
- Halaman status pesanan.
- Admin CRUD.
- Responsive mobile/desktop.

## 12.2 Prinsip test

- Gunakan database testing terpisah.
- Jangan menjalankan test destruktif terhadap production.
- Gunakan factory dan data dummy.
- Mock provider eksternal pada unit/feature test.
- Jalankan test sandbox hanya dengan credential sandbox.
- Tambahkan regression test untuk setiap bug yang diperbaiki.
- Test concurrency perlu dijalankan pada MySQL/InnoDB, bukan hanya SQLite, karena perilaku locking berbeda.

# 13. Urutan Prioritas Eksekusi

Urutan implementasi yang disarankan:

| Urutan | Milestone | Prioritas | Ketergantungan |
|---:|---|---|---|
| 0 | Audit dan environment | P0 | - |
| 1 | Fondasi database | P0 | M0 |
| 2 | Admin authentication & authorization | P0 | M1 |
| 3 | Master data cabang/kategori/brand | P1 | M1, M2 |
| 4 | Produk, varian, gambar, katalog | P1 | M1–M3 |
| 5 | Inventory global | P1 | M4 |
| 6 | Cart guest | P1 | M4, M5 |
| 7 | Checkout dan order | P1 | M5, M6 |
| 8 | Shipping provider | P1 | Keputusan provider + M7 |
| 9 | DOIT.id dan transfer manual | P1 | Akses merchant + M7 |
| 10 | Order management dan resi | P1 | M7–M9 |
| 11 | Voucher, banner, ulasan | P2 | M2–M4, M7 |
| 12 | Reporting dan Excel | P2 | M7, M10, M11 |
| 13 | Audit trail dan operasional | P1 | Berjalan bertahap |
| 14 | QA, UAT, deployment readiness | P0 | Seluruh milestone |

**Catatan dependensi:** pekerjaan shipping dan payment dapat dikembangkan dengan mock/fake adapter untuk menyiapkan struktur internal, tetapi integrasi nyata tidak boleh dinyatakan selesai sebelum provider dan kredensial resmi tersedia.

# 14. Blocker Bisnis yang Harus Dikonfirmasi

Daftar berikut harus dipelihara sebagai daftar keputusan proyek.

| ID | Keputusan | Dampak jika belum ada |
|---|---|---|
| B-01 | Provider/aggregator ongkir | Integrasi tarif nyata belum dapat diselesaikan |
| B-02 | Origin pengiriman pusat | Quote ongkir belum dapat dipercaya |
| B-03 | Daftar kurir/layanan | Pilihan pengiriman belum final |
| B-04 | Kredensial sandbox DOIT.id | Uji integrasi gateway belum dapat dilakukan |
| B-05 | Kanal QRIS/VA aktif | Metode pembayaran yang ditampilkan belum final |
| B-06 | Kontrak webhook DOIT.id | Verifikasi pembayaran belum dapat diimplementasikan dengan benar |
| B-07 | Masa berlaku pembayaran | Aturan expired order belum final |
| B-08 | Kebijakan reservasi stok | Mekanisme stok untuk order unpaid belum final |
| B-09 | Refund/retur/pembatalan | State machine dan prosedur operasional belum final |
| B-10 | Kebijakan ulasan | Aturan siapa yang boleh mengulas belum final |
| B-11 | Definisi omzet laporan | Angka laporan belum dapat difinalisasi |
| B-12 | Data resmi dua cabang | Profil cabang belum dapat dipublikasikan secara final |

Jangan menghentikan seluruh backend karena satu blocker. Kerjakan modul independen terlebih dahulu dan tandai bagian yang menunggu keputusan.

# 15. Risiko Teknis dan Mitigasi

| Risiko | Mitigasi |
|---|---|
| Harga dimanipulasi browser | Hitung ulang seluruh nilai di server |
| Overselling | Transaction, row lock, kebijakan reservasi yang disetujui |
| Webhook duplikat | Idempotency dan unique constraint |
| Webhook palsu | Verifikasi autentikasi/signature |
| Akses order guest oleh orang lain | Token akses acak yang kuat dan disimpan dalam bentuk hash |
| Upload bukti transfer bocor | Private storage dan authorization |
| Provider timeout | Timeout, error handling, retry terukur |
| Tarif palsu | Jangan fallback ke angka rekaan |
| Perubahan harga setelah order | Snapshot harga di order item |
| Perubahan stok tanpa histori | Inventory movement wajib |
| Admin tanpa hak akses | Middleware, policy, server-side authorization |
| Migration merusak data | Backup, staging, review migration, rollback plan |
| Integrasi merusak UI | Regression test dan perubahan bertahap |

# 16. Dokumentasi yang Harus Dihasilkan

Di luar folder terlindungi, developer dapat membuat dokumentasi implementasi seperti:

```text
docs/
└── backend/
    ├── BACKEND-ARCHITECTURE.md
    ├── DATABASE-SCHEMA.md
    ├── AUTHORIZATION.md
    ├── CATALOG-MODULE.md
    ├── INVENTORY-MODULE.md
    ├── CART-CHECKOUT.md
    ├── PAYMENT-INTEGRATION.md
    ├── SHIPPING-INTEGRATION.md
    ├── ORDER-LIFECYCLE.md
    ├── TESTING-GUIDE.md
    ├── DEPLOYMENT-RUNBOOK.md
    └── BLOCKERS-AND-DECISIONS.md
```

Buat dokumen sesuai kebutuhan ketika modul benar-benar diimplementasikan. Jangan membuat dokumentasi yang menyatakan integrasi telah selesai padahal masih berupa rancangan.

# 17. Perintah Verifikasi yang Disarankan

Perintah berikut merupakan contoh. Sesuaikan dengan script dan dependency yang benar-benar ada pada repository.

```bash
# Verifikasi runtime
php -v
php artisan --version
composer validate

# Verifikasi dependency
composer install
npm ci

# Database
php artisan migrate:status
php artisan migrate:fresh --seed

# Test backend
php artisan test

# Format/lint PHP jika Pint tersedia
vendor/bin/pint --test

# Test frontend
npm test

# Build frontend
npm run build

# Periksa perubahan
git status --short
git diff --check
git diff --stat
```

`migrate:fresh` menghapus seluruh tabel database yang dipilih. Jalankan hanya pada database development/testing yang aman, bukan production.

# 18. Definition of Project Completion

Backend Paket 2 baru dapat dinyatakan siap untuk UAT ketika:

- Admin dapat login dan mengelola operasional.
- Cabang, kategori, brand, produk, varian, dan gambar dapat dikelola.
- Katalog publik mengambil data dari MySQL.
- Stok global konsisten dan memiliki histori.
- Cart guest berfungsi.
- Checkout guest membuat order dengan perhitungan server.
- Provider ongkir yang disetujui menghasilkan tarif yang tervalidasi.
- DOIT.id diuji sesuai dokumentasi merchant dan webhook terverifikasi.
- Transfer manual membutuhkan approval.
- Admin dapat mengelola order dan memasukkan resi.
- Voucher, banner, ulasan, dan laporan sesuai scope dapat digunakan.
- Test keamanan, transaksi, dan regression lulus.
- Backup/restore dan prosedur operasional tersedia.
- Klien menyetujui UAT Paket 2.

Backend tidak boleh dinyatakan siap produksi hanya karena seluruh halaman dapat dibuka atau semua tombol terlihat berfungsi.

---

# 19. Arahan Akhir untuk Backend Developer dan AI Agents

Kerjakan proyek ini sebagai sistem transaksi yang menjaga integritas data, bukan sekadar kumpulan endpoint CRUD.

Prioritas teknis:

1. Kebenaran data dan aturan bisnis.
2. Keamanan dan authorization.
3. Integritas transaksi dan stok.
4. Ketepatan pembayaran.
5. Integrasi pengiriman.
6. Kemudahan operasional admin.
7. Kualitas pengalaman frontend.
8. Observability dan kesiapan deployment.

Jangan mempercepat pekerjaan dengan mengorbankan validasi server, transaksi database, atau keamanan pembayaran.

**Mulai dari Milestone 0, lalu lanjutkan secara berurutan. Setiap milestone wajib memiliki perubahan yang terukur, test yang dijalankan, laporan hasil, dan daftar blocker. Jangan mengerjakan milestone berikutnya dengan mengabaikan kegagalan atau keputusan bisnis yang belum diselesaikan pada milestone sebelumnya.**

---

**Akhir dokumen — Backend Implementation Plan Planet Shoes Purwokerto**
