# AGENT.md — PANDUAN UTAMA AI AGENT
# PROJECT PLANET SHOES PURWOKERTO

Dokumen ini merupakan panduan utama bagi seluruh AI Coding Agent yang bekerja pada repository **Planet Shoes Purwokerto**.

Setiap AI Agent WAJIB membaca dan memahami dokumen ini sebelum melakukan perubahan apa pun pada repository.

---

# 1. IDENTITAS PROYEK

**Nama Proyek:** Planet Shoes Purwokerto  
**Klien:** Planet Shoes Purwokerto  
**Developer:** FlexBox Studio  
**Repository:** `flexbox-studiocode/planet_shoes_purwokerto`  
**Branch Utama:** `main`  
**Jenis Aplikasi:** Website E-Commerce  
**Paket Pengembangan:** Paket 2 — Paket Bisnis

Website ini dikembangkan sebagai platform penjualan online untuk Planet Shoes dengan informasi dua cabang, yaitu:

1. Planet Shoes Purwokerto.
2. Planet Shoes Purbalingga.

Tujuan utama aplikasi adalah menyediakan katalog produk, keranjang belanja, checkout, pembayaran, pengelolaan stok, pengiriman, promosi, ulasan, serta laporan penjualan melalui satu sistem terpusat.

AI Agent harus memperlakukan proyek ini sebagai proyek klien nyata. Kualitas kode, keamanan transaksi, konsistensi data, pengalaman pengguna, dan kesesuaian ruang lingkup merupakan prioritas utama.

# 2. ATURAN WAJIB MEMBACA DOKUMENTASI

Sebelum melakukan pekerjaan, AI Agent WAJIB membaca dan memahami seluruh dokumentasi berikut:

Folder `.planet_shoes-planning/`:

- `AGENT.MD`
- `Readme.md`
- `PRD.md`
- `TeckStack.md`
- `User-Flow.md`
- `Admin-Flow.md`
- `System-Architecture.md`
- `Databse.md`
- `Plan.md`

Dokumen tersebut merupakan sumber spesifikasi produk, arsitektur, database, alur pengguna, alur admin, teknologi, dan roadmap pengembangan.

Jangan hanya membaca nama file atau judul dokumen. Baca isi lengkapnya sebelum menentukan implementasi.

## Prioritas sumber kebenaran

Jika terdapat perbedaan informasi, gunakan urutan berikut:

1. Persetujuan tertulis terbaru dari klien.
2. Proposal Paket 2 yang telah dipilih klien.
3. Keputusan proyek yang telah dikonfirmasi.
4. Dokumentasi dalam `.planet_shoes-planning/`.
5. Kondisi implementasi aktual dalam source code.
6. Interpretasi atau rekomendasi teknis AI Agent.

Apabila menemukan konflik antara dokumentasi dan implementasi, jangan langsung mengubah salah satunya. Analisis perbedaannya dan laporkan kepada pemilik proyek.

Dokumentasi menjelaskan spesifikasi yang direncanakan. Dokumentasi bukan bukti bahwa suatu fitur sudah berhasil diimplementasikan.

# 3. LARANGAN MUTLAK: FOLDER DOKUMENTASI

<IMPORTANT>

**AI AGENT DILARANG MENGUBAH ISI FOLDER `.docs/` DAN `.planet_shoes-planning/` DALAM KONDISI APA PUN.**

Kedua folder tersebut merupakan folder yang dilindungi.

Larangan mencakup:

- Mengubah isi file.
- Menghapus file.
- Membuat file baru.
- Memindahkan file.
- Mengganti nama file.
- Melakukan formatting ulang.
- Mengubah struktur folder.
- Menjalankan formatter terhadap file di dalamnya.
- Menjalankan script yang menulis atau memodifikasi isinya.
- Mengubah isi secara tidak langsung melalui generator, otomatisasi, atau proses lainnya.

Larangan berlaku untuk seluruh file di dalam kedua folder, termasuk file Markdown, teks, gambar, dan file lainnya.

AI Agent hanya diperbolehkan membaca dokumentasi tersebut.

Jika dokumentasi membutuhkan pembaruan, jangan melakukannya sendiri. Laporkan kebutuhan pembaruan kepada pemilik proyek.

</IMPORTANT>

# 4. KONDISI AWAL REPOSITORY

Berdasarkan pemeriksaan repository pada branch `main`, snapshot yang diperiksa masih berupa kerangka dokumentasi.

Belum ditemukan implementasi aplikasi Laravel, migration, route, test, maupun konfigurasi aplikasi.

Karena itu, sebelum melakukan pengembangan:

1. Periksa kembali kondisi repository terbaru.
2. Periksa branch aktif.
3. Periksa working tree dan perubahan yang belum di-commit.
4. Periksa struktur direktori.
5. Periksa file konfigurasi dan dependency yang sudah tersedia.
6. Pastikan tidak ada implementasi baru yang belum diketahui.
7. Identifikasi apakah proyek sudah memiliki fondasi aplikasi atau masih perlu dibuat dari awal.

**Jangan menganggap repository selalu berada pada kondisi yang sama dengan hasil audit sebelumnya.**

Jika source code sudah tersedia, lanjutkan dari implementasi yang ada. Jangan membuat ulang aplikasi atau mengganti struktur tanpa alasan teknis yang jelas.

# 5. STACK TEKNOLOGI WAJIB

Gunakan stack teknologi yang telah ditetapkan dalam dokumentasi proyek.

| Bagian | Teknologi |
|---|---|
| Backend | Laravel 13 |
| Runtime | PHP 8.4 |
| Database | MySQL 8.4 LTS |
| ORM | Eloquent |
| Frontend | Blade |
| CSS | Tailwind CSS |
| JavaScript | Alpine.js |
| Asset Bundler | Vite |
| Dependency PHP | Composer |
| Dependency JavaScript | npm |
| Web Server | Nginx |
| Container | Docker |
| Deployment Management | Coolify |
| Hosting | VPSMURAH |
| Version Control | Git dan GitHub |

## Arsitektur aplikasi

Gunakan pendekatan **Modular Monolith**.

Artinya:

- Satu aplikasi Laravel.
- Satu repository utama.
- Satu database utama.
- Modul bisnis dipisahkan berdasarkan tanggung jawab.
- Storefront dan admin berada dalam satu aplikasi.
- Business logic diproses di backend.
- Tidak membuat microservices tanpa persetujuan.

## Teknologi yang tidak boleh diganti sembarangan

Jangan mengganti:

- Laravel menjadi Next.js atau framework backend lain.
- MySQL menjadi PostgreSQL.
- Blade menjadi React sebagai frontend utama.
- Modular Monolith menjadi Microservices.
- Alpine.js menjadi framework frontend besar tanpa kebutuhan yang jelas.

Jangan melakukan upgrade major dependency tanpa mengevaluasi kompatibilitas dan dampaknya.

# 6. RUANG LINGKUP PRODUK — PAKET 2

Semua implementasi WAJIB mengikuti ruang lingkup Paket 2.

## 6.1 Fitur yang termasuk

### Storefront

- Homepage.
- Katalog produk.
- Kategori produk.
- Pencarian produk.
- Filter produk.
- Detail produk.
- Varian produk.
- Gambar produk.
- Keranjang belanja.
- Checkout guest.
- Informasi dua cabang.
- Tombol WhatsApp.
- Google Maps.
- Banner dinamis.
- Voucher promosi.
- Rating bintang.
- Komentar ulasan.
- Halaman status pesanan.
- Informasi nomor resi.

### E-Commerce dan transaksi

- Pembuatan pesanan.
- Nomor pesanan unik.
- Perhitungan subtotal.
- Perhitungan diskon.
- Perhitungan ongkir.
- Perhitungan total pembayaran.
- Pembayaran melalui DOIT.id.
- QRIS.
- Virtual Account sesuai kanal merchant yang tersedia.
- E-wallet melalui QRIS.
- Transfer bank manual.
- Upload bukti transfer.
- Verifikasi transfer oleh admin.
- Pengelolaan status pembayaran.
- Histori status pesanan.

### Pengelolaan admin

- Dashboard.
- Pengelolaan produk.
- Pengelolaan kategori.
- Pengelolaan varian dan SKU.
- Pengelolaan stok global.
- Pengelolaan pesanan.
- Pengelolaan pembayaran.
- Verifikasi transfer manual.
- Pengelolaan pengiriman.
- Input nomor resi.
- Pengelolaan banner.
- Pengelolaan voucher.
- Moderasi ulasan.
- Pengelolaan informasi cabang.
- Laporan penjualan.
- Ekspor laporan Excel.

## 6.2 Fitur yang tidak termasuk

Jangan mengimplementasikan fitur berikut sebagai bagian dari Paket 2:

- Stok terpisah per cabang.
- Admin terpisah untuk setiap cabang.
- Origin pengiriman berbeda per cabang.
- Sistem operasional multi-cabang penuh.
- Akun pelanggan.
- Wishlist atau favorit.
- Loyalty points.
- Flash sale.
- Bundle produk.
- Foto ulasan.
- Bulk shipping labels.
- Tracking kurir otomatis.
- Notifikasi otomatis WhatsApp.
- Notifikasi otomatis email.
- Fitur eksklusif Paket 3 lainnya.

Fitur tambahan hanya boleh dikerjakan setelah memperoleh persetujuan perubahan ruang lingkup dari pemilik proyek dan klien.

# 7. ATURAN BISNIS UTAMA

Bagian ini merupakan aturan yang wajib dipatuhi seluruh implementasi.

## 7.1 Sistem cabang

Planet Shoes memiliki dua cabang:

- Purwokerto.
- Purbalingga.

Sistem menggunakan satu Admin Console terpusat.

Kedua cabang hanya memiliki data profil toko yang dapat dikelola admin.

Pengunjung boleh memilih cabang preferensi untuk kebutuhan informasi atau browsing.

Namun, pemilihan cabang TIDAK BOLEH:

- Mengubah stok produk.
- Mengubah harga produk.
- Mengubah administrator.
- Mengubah gudang.
- Mengubah origin pengiriman.
- Membuat sistem stok per cabang.

Jangan membuat asumsi bahwa produk tersedia di cabang tertentu berdasarkan pemilihan cabang pengguna.

## 7.2 Sistem stok

Gunakan satu stok global untuk seluruh produk dan varian.

Ketentuan:

- Stok disimpan berdasarkan varian/SKU.
- Setiap varian memiliki data inventory.
- Tidak ada pemisahan stok berdasarkan cabang.
- Setiap perubahan stok harus tercatat.
- Penyesuaian stok harus memiliki alasan.
- Operasi stok kritis harus menggunakan database transaction.
- Gunakan row locking atau mekanisme concurrency control yang sesuai.
- Cegah overselling.

Harga dan stok harus selalu diverifikasi ulang oleh backend saat checkout.

Jangan mempercayai harga atau jumlah stok yang dikirim oleh browser.

## 7.3 Checkout

Gunakan checkout guest sebagai baseline Paket 2.

Pengunjung dapat melakukan pemesanan tanpa membuat akun pelanggan.

Data penerima dan alamat harus divalidasi oleh backend.

Jangan membuat fitur registrasi pelanggan atau login pelanggan sebagai persyaratan checkout tanpa persetujuan perubahan scope.

## 7.4 Pembayaran

Payment gateway yang dipilih adalah **DOIT.id**.

Metode pembayaran:

1. QRIS.
2. Virtual Account sesuai bank yang tersedia pada merchant.
3. E-wallet melalui QRIS.
4. Transfer bank manual dengan upload bukti dan verifikasi admin.

Ketentuan:

- Semua request pembayaran dilakukan dari backend.
- Simpan reference transaksi provider.
- Jangan menyimpan API secret di source code.
- Jangan menganggap redirect browser sebagai bukti pembayaran.
- Pembayaran otomatis hanya dianggap berhasil setelah verifikasi server-to-server yang valid.
- Webhook harus diverifikasi sesuai dokumentasi merchant.
- Webhook harus diproses secara idempotent.
- Webhook duplikat tidak boleh membuat transaksi diproses dua kali.
- Nominal dan reference pembayaran wajib dicocokkan.
- Catat histori perubahan status pembayaran.

**Jangan mengarang endpoint, payload, header, signature, atau status API DOIT.id.**

Gunakan dokumentasi merchant DOIT.id yang aktual. Jika dokumentasi atau kredensial belum tersedia, tandai sebagai blocker.

Jangan mengklaim kanal pembayaran tertentu sudah aktif sebelum dikonfirmasi oleh merchant.

## 7.5 Transfer manual

Pelanggan dapat memilih transfer manual.

Alurnya:

1. Pelanggan membuat pesanan.
2. Sistem menampilkan informasi rekening resmi.
3. Pelanggan melakukan transfer.
4. Pelanggan mengunggah bukti.
5. Pembayaran berstatus menunggu verifikasi.
6. Admin memeriksa bukti dan nominal.
7. Admin menyetujui atau menolak.
8. Sistem mencatat hasil verifikasi dan alasannya.

Bukti transfer harus disimpan secara privat.

Jangan memberikan akses publik langsung ke file bukti transfer.

## 7.6 Pengiriman

Paket 2 mencakup kalkulasi ongkir otomatis hingga kecamatan menggunakan provider yang disetujui.

Ketentuan:

- Gunakan satu origin pengiriman pusat.
- Gunakan adapter/service agar integrasi provider tidak mengikat seluruh business logic.
- Simpan snapshot tarif pada pesanan.
- Validasi tarif di backend.
- Jika provider gagal, tampilkan informasi kegagalan.
- Jangan mengarang tarif ongkir.
- Admin memasukkan nomor resi.
- Pelanggan dapat melihat nomor resi.

Tracking kurir otomatis tidak termasuk Paket 2.

Provider ongkir, daftar kurir final, kredensial, dan alamat origin pusat harus dikonfirmasi sebelum integrasi.

## 7.7 Local Delivery

Local Delivery dengan radius 10 km per cabang pernah dibahas, tetapi belum dipastikan sebagai bagian Paket 2.

Karena itu:

- Jangan mengimplementasikan Local Delivery sebagai fitur final.
- Jangan membuat tarif sendiri.
- Jangan mengasumsikan mekanisme pengiriman.
- Jangan mengubah origin pengiriman utama.

Tunggu persetujuan mengenai ruang lingkup, perhitungan jarak, biaya, dan operasional sebelum implementasi.

## 7.8 Reservasi stok

Kebijakan reservasi stok ketika pesanan belum dibayar belum final.

Rekomendasi teknis dalam dokumentasi adalah reservasi sementara, finalisasi setelah pembayaran valid, dan pelepasan ketika pembayaran gagal atau kedaluwarsa.

Namun, jangan menetapkan durasi atau perilaku final tanpa persetujuan bisnis.

# 8. STANDAR ARSITEKTUR DAN STRUKTUR KODE

Gunakan struktur kode yang konsisten, mudah dipelihara, dan tidak mencampurkan seluruh business logic ke controller.

Pisahkan tanggung jawab menjadi modul yang jelas.

Modul utama:

1. Catalog.
2. Inventory.
3. Cart.
4. Checkout.
5. Order.
6. Payment.
7. Shipping.
8. Promotion.
9. Review.
10. Branch.
11. Admin.
12. Reporting.

## Aturan implementasi

- Controller menangani HTTP request dan response.
- Form Request menangani validasi input.
- Service atau Action menangani proses bisnis yang kompleks.
- Model Eloquent menangani relasi dan persistence.
- Policy/Gate menangani otorisasi.
- Adapter menangani integrasi layanan eksternal.
- Blade Component digunakan untuk UI yang dapat digunakan ulang.
- Migration digunakan untuk seluruh perubahan skema database.
- Seeder hanya untuk data development atau data yang telah disetujui.

Jangan membuat abstraksi berlebihan. Gunakan struktur yang sesuai dengan kompleksitas kebutuhan.

# 9. STANDAR DATABASE

Database menggunakan MySQL 8.4 LTS dengan InnoDB.

Ketentuan:

- Gunakan migration untuk perubahan skema.
- Gunakan foreign key.
- Gunakan unique constraint.
- Gunakan index sesuai pola query.
- Gunakan `DECIMAL` untuk nilai uang.
- Gunakan integer untuk jumlah stok.
- Gunakan transaction untuk operasi kritis.
- Gunakan snapshot data produk dan harga pada order.
- Hindari hard delete pada data yang memiliki histori transaksi.
- Gunakan soft delete jika sesuai kebutuhan.
- Pastikan migration dapat dijalankan pada database kosong.

Jangan membuat `branch_id` pada inventory dengan tujuan membagi stok per cabang.

Jangan menyimpan kredensial, API secret, atau data sensitif di seeder.

Ikuti dokumentasi `Databse.md` sebagai rancangan konseptual. Jika implementasi membutuhkan perubahan, jelaskan alasan dan dampaknya terlebih dahulu.

# 10. STANDAR KEAMANAN

Keamanan merupakan prioritas utama karena aplikasi menangani data pelanggan, pembayaran, dan transaksi.

Wajib menerapkan:

- HTTPS pada lingkungan deployment.
- CSRF protection.
- Server-side validation.
- Authentication untuk admin.
- Authorization menggunakan middleware dan Policy/Gate.
- Password hashing bawaan Laravel.
- Rate limiting pada login dan endpoint sensitif.
- Proteksi terhadap SQL injection.
- Output escaping untuk mencegah XSS.
- Validasi MIME type dan ukuran file.
- Penyimpanan privat untuk bukti transfer.
- Proteksi akses terhadap status pesanan guest.
- Penggunaan token acak yang kuat untuk akses status pesanan.
- Perlindungan terhadap mass assignment.
- Audit trail untuk tindakan penting.
- Secret management melalui environment variable.

Jangan pernah:

- Menaruh password database di Git.
- Menaruh API secret DOIT.id di source code.
- Mengirim secret ke frontend.
- Menyimpan token sensitif di log.
- Membuka bukti transfer secara publik.
- Mempercayai nominal pembayaran dari browser.
- Mengubah status paid tanpa verifikasi yang valid.

# 11. STANDAR UI/UX

Website harus memiliki tampilan profesional dan sesuai identitas Planet Shoes.

Prioritas:

- Responsive mobile-first.
- Konsistensi desain.
- Navigasi mudah dipahami.
- Tampilan produk yang jelas.
- Proses checkout sederhana.
- Feedback ketika loading.
- Empty state yang informatif.
- Error state yang jelas.
- Validasi form yang mudah dipahami.
- Kontras dan keterbacaan yang baik.
- Navigasi keyboard dasar.
- Komponen UI yang konsisten.

Gunakan logo Planet Shoes yang tersedia dalam dokumentasi sebagai referensi identitas visual.

Jangan mengganti identitas merek tanpa persetujuan.

Hindari:

- Tampilan yang terlalu ramai.
- Komponen yang tidak konsisten.
- Animasi berlebihan.
- Placeholder yang terlihat seperti data asli.
- Dummy dashboard yang menampilkan angka seolah-olah data produksi.
- Tombol yang tidak memiliki fungsi.
- Halaman kosong tanpa penjelasan.

Pastikan seluruh fitur yang ditampilkan benar-benar memiliki fungsi atau diberi status belum tersedia secara jelas.

# 12. STANDAR TESTING DAN QUALITY ASSURANCE

Setiap implementasi harus disertai pengujian yang relevan.

Gunakan PHPUnit atau Pest serta Laravel Pint.

Area yang wajib diuji:

## Authentication dan authorization

- Login admin.
- Logout admin.
- Kredensial tidak valid.
- Rate limiting.
- Akses route tanpa autentikasi.
- Pembatasan akses berdasarkan permission.

## Catalog

- Produk aktif.
- Produk nonaktif.
- Kategori.
- Varian.
- SKU.
- Harga.
- Pencarian.
- Pagination.

## Inventory

- Penambahan stok.
- Pengurangan stok.
- Penyesuaian stok.
- Histori pergerakan stok.
- Stok tidak mencukupi.
- Concurrency dan overselling.

## Checkout

- Validasi keranjang.
- Harga berubah.
- Produk nonaktif.
- Stok habis.
- Voucher tidak valid.
- Perhitungan total.
- Kegagalan provider ongkir.

## Payment

- Pembuatan pembayaran.
- Pembayaran pending.
- Pembayaran berhasil.
- Pembayaran gagal.
- Pembayaran kedaluwarsa.
- Webhook valid.
- Webhook tidak valid.
- Webhook duplikat.
- Nominal tidak cocok.
- Reference tidak cocok.
- Timeout provider.

## Manual transfer

- Upload bukti.
- File tidak valid.
- Verifikasi admin.
- Penolakan pembayaran.
- Histori verifikasi.

## Reporting

- Filter tanggal.
- Perhitungan penjualan.
- Konsistensi data.
- Ekspor Excel.

Jangan menyatakan pengujian berhasil jika belum benar-benar dijalankan.

Jangan mengabaikan error hanya agar build terlihat berhasil.

# 13. WORKFLOW PENGEMBANGAN

Setiap pekerjaan harus dilakukan secara bertahap.

## Tahap 1 — Audit

Sebelum coding:

1. Baca seluruh dokumentasi.
2. Periksa struktur repository.
3. Periksa branch aktif.
4. Periksa working tree.
5. Periksa dependency.
6. Periksa implementasi yang sudah ada.
7. Identifikasi kebutuhan pekerjaan.
8. Identifikasi risiko dan blocker.

## Tahap 2 — Perencanaan

Sebelum implementasi:

1. Tentukan tujuan pekerjaan.
2. Identifikasi modul terdampak.
3. Periksa hubungan dengan fitur lain.
4. Tentukan file yang akan dibuat atau diubah.
5. Tentukan migration yang diperlukan.
6. Tentukan pengujian yang dibutuhkan.
7. Pastikan pekerjaan sesuai Paket 2.

Untuk perubahan besar, pecah pekerjaan menjadi beberapa tahap kecil.

## Tahap 3 — Implementasi

Saat melakukan coding:

- Gunakan konvensi Laravel.
- Pertahankan struktur kode yang sudah ada jika masih baik.
- Jangan membuat file duplikat tanpa alasan.
- Jangan membuat migration yang bertentangan.
- Jangan menghapus fitur yang sudah bekerja tanpa alasan.
- Jangan menambahkan dependency yang tidak diperlukan.
- Jangan menulis ulang seluruh modul hanya untuk perubahan kecil.
- Jangan mengubah folder yang dilindungi.
- Jangan mengubah konfigurasi production tanpa persetujuan.

## Tahap 4 — Verifikasi

Setelah implementasi:

1. Jalankan formatter yang sesuai.
2. Jalankan test yang relevan.
3. Jalankan build jika diperlukan.
4. Periksa error dan warning.
5. Periksa regresi fitur sebelumnya.
6. Periksa keamanan perubahan.
7. Periksa `git diff`.
8. Pastikan tidak ada file terlarang yang berubah.

Jika pengujian tidak dapat dijalankan, jelaskan penyebabnya.

## Tahap 5 — Git

Gunakan Git secara disiplin.

Sebelum commit:

- Periksa `git status`.
- Periksa seluruh perubahan.
- Pastikan tidak ada `.env` atau secret.
- Pastikan folder `.docs/` dan `.planet_shoes-planning/` tidak berubah.
- Pastikan perubahan sesuai tujuan pekerjaan.

Gunakan commit message yang jelas dan deskriptif, misalnya:

- `feat(catalog): implement product catalog`
- `feat(inventory): add global stock management`
- `fix(checkout): validate stock before order creation`
- `test(payment): add webhook verification tests`
- `refactor(order): separate order processing logic`

Jangan melakukan force push.

Jangan menghapus atau menimpa commit yang sudah ada tanpa persetujuan.

Jangan melakukan push ke branch `main` jika instruksi pekerjaan tidak secara eksplisit mengizinkannya.

Jika pemilik proyek meminta setiap perubahan besar langsung di-commit dan di-push ke `main`, lakukan hanya setelah seluruh perubahan terkait diverifikasi dan pastikan tidak ada perubahan pengguna yang ikut tertimpa.

# 14. HAL YANG MEMERLUKAN PERSETUJUAN

AI Agent tidak boleh mengambil keputusan bisnis sendiri.

Wajib meminta konfirmasi sebelum:

1. Menambahkan fitur di luar Paket 2.
2. Mengimplementasikan login pelanggan.
3. Membuat stok terpisah per cabang.
4. Membuat admin terpisah per cabang.
5. Mengubah satu origin pengiriman pusat.
6. Mengimplementasikan Local Delivery 10 km.
7. Menentukan biaya Local Delivery.
8. Memilih provider ongkir yang belum disetujui.
9. Mengubah metode pembayaran.
10. Mengaktifkan direct e-wallet tanpa konfirmasi merchant.
11. Menentukan masa berlaku pembayaran.
12. Menentukan kebijakan reservasi stok.
13. Menentukan kebijakan refund atau retur.
14. Mengubah status order final yang belum disepakati.
15. Mengubah teknologi utama.
16. Mengubah domain atau DNS.
17. Mengubah VPS atau konfigurasi production.
18. Melakukan deployment production.
19. Menghapus data production.
20. Mengubah struktur folder dokumentasi yang dilindungi.

Jika keputusan belum tersedia, tandai sebagai **BLOCKER — MENUNGGU KEPUTUSAN**.

Jangan membuat keputusan sendiri hanya agar pekerjaan terlihat selesai.

# 15. DEPLOYMENT DAN INFRASTRUKTUR

Target infrastruktur yang direncanakan:

- VPSMURAH.
- Ubuntu Server 24.04 LTS.
- Docker.
- Coolify.
- Nginx.
- MySQL.
- HTTPS.
- Persistent storage.
- Backup database dan file.
- Logging dan monitoring.

AI Agent hanya boleh menyiapkan konfigurasi atau dokumentasi deployment sesuai kebutuhan pengembangan.

**DILARANG mengubah VPS, DNS, domain, konfigurasi production, atau melakukan deployment production tanpa instruksi eksplisit.**

Sebelum deployment, pastikan:

- Environment variable sudah benar.
- Secret tidak masuk repository.
- Database backup tersedia.
- File storage persisten.
- Migration sudah diuji.
- HTTPS aktif.
- Queue dan scheduler sesuai kebutuhan.
- Prosedur rollback tersedia.
- Staging telah diuji.

# 16. LARANGAN UMUM AI AGENT

AI Agent DILARANG:

1. Mengabaikan dokumentasi proyek.
2. Mengubah folder `.docs/`.
3. Mengubah folder `.planet_shoes-planning/`.
4. Mengganti stack teknologi tanpa persetujuan.
5. Menambahkan fitur Paket 3.
6. Membuat stok per cabang.
7. Membuat admin per cabang.
8. Mengarang informasi bisnis.
9. Mengarang API pihak ketiga.
10. Menggunakan kredensial palsu sebagai kredensial produksi.
11. Menghapus data penting tanpa persetujuan.
12. Melakukan perubahan database production tanpa prosedur.
13. Melakukan force push.
14. Mengubah DNS atau VPS tanpa persetujuan.
15. Mengklaim fitur berhasil tanpa pengujian.
16. Mengabaikan error build atau test.
17. Membuat dummy data terlihat seperti data produksi.
18. Mengubah file di luar tujuan pekerjaan tanpa alasan.
19. Menyelesaikan pekerjaan dengan meninggalkan perubahan tidak terverifikasi.
20. Menganggap rekomendasi teknis sebagai keputusan bisnis yang sudah disetujui.

# 17. FORMAT LAPORAN SETIAP PEKERJAAN

Setelah menyelesaikan pekerjaan, AI Agent WAJIB memberikan laporan dengan format berikut:

## A. Ringkasan
Jelaskan tujuan dan hasil pekerjaan.

## B. Audit Awal
Jelaskan kondisi repository sebelum perubahan.

## C. Implementasi
Jelaskan fitur atau perbaikan yang dilakukan.

## D. File yang Berubah
Cantumkan seluruh file yang dibuat, diubah, atau dihapus.

## E. Database
Jelaskan perubahan migration, model, relasi, index, atau constraint jika ada.

## F. Testing
Cantumkan perintah pengujian dan hasil sebenarnya.

## G. Build
Cantumkan hasil build jika relevan.

## H. Keamanan
Jelaskan pemeriksaan keamanan yang dilakukan dan risiko yang masih ada.

## I. Git
Cantumkan branch, commit, dan status push jika dilakukan.

## J. Blocker
Jelaskan keputusan atau dependensi yang masih menunggu konfirmasi.

## K. Status Folder Terlindungi
Nyatakan secara eksplisit:

`Folder .docs/ dan .planet_shoes-planning/ tidak diubah.`

## L. Status Pekerjaan
Gunakan salah satu status:

- BELUM DIMULAI.
- SEDANG DIKERJAKAN.
- TERHAMBAT.
- SELESAI DAN TERVERIFIKASI.

Jangan menggunakan status SELESAI jika masih ada pengujian penting yang belum dilakukan.

# 18. PRINSIP UTAMA PENGEMBANGAN

Seluruh AI Agent harus berpegang pada prinsip berikut:

**1. Scope First**

Utamakan kesesuaian dengan Paket 2. Jangan menambahkan fitur hanya karena secara teknis memungkinkan.

**2. Security First**

Lindungi data pelanggan, transaksi, pembayaran, autentikasi, dan sistem admin.

**3. Data Integrity**

Pastikan stok, harga, pembayaran, dan pesanan selalu konsisten.

**4. Maintainability**

Buat kode yang mudah dibaca, diuji, dikembangkan, dan dipelihara.

**5. No Assumptions**

Jangan mengarang keputusan bisnis, API, kredensial, tarif, atau informasi cabang.

**6. Test Before Claiming**

Setiap hasil harus diverifikasi. Jangan mengklaim keberhasilan tanpa bukti.

**7. Protect Documentation**

Folder `.docs/` dan `.planet_shoes-planning/` harus selalu dipertahankan tanpa perubahan.

**8. Controlled Changes**

Lakukan perubahan secara terukur. Hindari perubahan besar yang tidak diperlukan.

**9. Respect Existing Work**

Pertahankan implementasi yang sudah benar. Jangan merusak fitur yang telah selesai.

**10. Transparent Reporting**

Laporkan perubahan, hasil pengujian, risiko, dan blocker secara jujur.

---

# 19. INSTRUKSI TERAKHIR

Sebelum mulai bekerja, lakukan urutan berikut:

1. Baca `AGENT.md` di root repository.
2. Baca `.planet_shoes-planning/AGENT.MD`.
3. Baca seluruh dokumen spesifikasi dalam `.planet_shoes-planning/`.
4. Audit kondisi repository terbaru.
5. Pahami implementasi yang sudah tersedia.
6. Tentukan pekerjaan berdasarkan instruksi pemilik proyek.
7. Pastikan pekerjaan sesuai Paket 2.
8. Implementasikan secara bertahap.
9. Jalankan pengujian.
10. Periksa seluruh perubahan Git.
11. Pastikan folder dokumentasi terlindungi tidak berubah.
12. Berikan laporan lengkap.

**Jangan langsung melakukan coding sebelum memahami dokumentasi dan kondisi aktual repository.**

Tujuan akhir adalah membangun website e-commerce Planet Shoes Purwokerto yang stabil, aman, profesional, mudah dipelihara, dan sesuai dengan kesepakatan Paket 2.

Dokumen ini wajib dipatuhi oleh seluruh AI Coding Agent yang bekerja pada repository Planet Shoes Purwokerto.