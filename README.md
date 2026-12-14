# Planet Shoes Purwokerto

Beranda Planet Shoes yang dipindahkan dari repository awal, dengan 106 aset ekspor Figma lokal. Repository tujuan sebelumnya hanya berisi dokumen perencanaan.

Fondasi menargetkan **Laravel 13, PHP 8.4, Blade, Tailwind CSS, Alpine.js, Vite**, dan MySQL 8.4 sesuai panduan proyek. CSS storefront dipertahankan agar desain hasil pengerjaan sebelumnya tidak hilang; utilitas Tailwind tersedia melalui Vite. Alpine menangani penutupan informasi pratinjau.

## Membuka frontend sekarang

Frontend dapat dilihat tanpa Composer, PHP, atau node_modules:

```powershell
cd D:\planet_shoes\planet_shoes_purwokerto
npm run preview
```

Buka http://127.0.0.1:4173. Server pratinjau hanya melayani tampilan dan aset lokal, hanya mendengarkan pada loopback, dan tidak menerima operasi transaksi. Ini alat pengembangan; runtime aplikasi utama tetap Laravel. Jika koneksi lokal diblokir lingkungan agent, jalankan perintah tersebut dari terminal Windows biasa.

Halaman tersedia: `/`, `/katalog`, `/keranjang`, dan `/cabang`. Rute detail produk belum dibuka sampai katalog database terhubung.

## Runtime lokal yang sudah disiapkan

PHP 8.4.28 tersedia terpisah di `D:\planet_shoes\.runtime\php84`, tanpa mengganti XAMPP atau PATH Windows permanen. Dependency Composer/npm dan aset Vite sudah terpasang/dibangun. Dari terminal Windows biasa:

```powershell
cd D:\planet_shoes\planet_shoes_purwokerto
$env:Path = "D:\planet_shoes\.runtime\php84;" + $env:Path
php artisan serve --host=127.0.0.1 --port=8001
```

Satu-satunya folder proyek aktif adalah `D:\planet_shoes\planet_shoes_purwokerto`. Jalankan seluruh perintah Git, Composer, npm, dan Artisan dari folder ini. Source lama sudah diperiksa saat konsolidasi; arsip cadangan lokal disimpan terpisah dan tidak digunakan untuk menjalankan website.

Untuk pengembangan Vite, buka terminal kedua di folder yang sama lalu jalankan `npm run dev`. Biarkan terminal Laravel dan Vite tetap berjalan. Buka `http://127.0.0.1:8001`, bukan port Vite 5173.

## Menjalankan Laravel lokal

Gunakan PHP 8.4, Composer, Node.js 22.12+ dan npm. PHP 8.2 dari XAMPP tidak dapat memasang dependency target proyek ini.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
npm install
npm run build
php artisan serve --host=127.0.0.1 --port=8001
```

Buka http://127.0.0.1:8001. Katalog menunggu data server; session/cache lokal menggunakan file. Konfigurasi database ditargetkan ke MySQL; isi kredensial lokal sebelum pengembangan backend. Jangan menyalin environment produksi ke repository.

## Status katalog terbaru

Atas permintaan pengguna, empat produk contoh dan foto/harga/diskon/varian/stoknya dihapus dari tampilan. Katalog saat ini kosong dan menampilkan “Katalog sedang disiapkan”. Data pengujian hanya berada di `tests/Fixtures/`, tidak diimpor runtime. Logo brand, hero, dan gambar kategori tetap tersedia. Navbar memiliki dropdown kategori/cabang dan informasi guest. Brand mendukung drag mouse, swipe, scrollbar dan keyboard.

Bagian di bawah menjelaskan struktur frontend yang disiapkan; fungsi produk/keranjang menunggu data server.

## Batas implementasi

- Beranda responsif dengan kampanye desktop/mobile, enam logo brand, kategori bergambar, komunitas, pencarian, kolase Instagram, dan footer.
- Halaman katalog dengan kategori, brand, ukuran contoh, rentang harga, kata kunci, pengurutan, reset, dan kondisi hasil kosong.
- Halaman detail dengan pilihan ukuran, validasi jumlah, status stok habis, dan panduan ukuran.
- Keranjang menyimpan varian per ukuran, menghitung diskon/subtotal contoh, mengubah jumlah, dan menghapus item.
- Halaman informasi dua cabang dengan kontak dari aset desain; tidak mengarang alamat atau jam operasional.
- Gambar menggunakan file lokal di `public/assets/`; manifest dibuat oleh `HomeController` saat request.
- Keranjang tersimpan di browser dan bukan sumber kebenaran harga atau stok transaksi.
- Checkout, pembayaran, admin, stok server, ongkir, serta pesanan belum diimplementasikan.
- Tidak ada akun pelanggan/member. Checkout berikutnya mengikuti baseline guest.
- Area pencarian tidak diberi label layanan AI karena saat ini hanya mencari data contoh katalog.
- Halaman menampilkan informasi bahwa data masih contoh dan pembayaran belum tersedia.
- Rute Laravel tersedia untuk beranda, katalog, detail, keranjang, cabang, dan health check. Tidak ada endpoint transaksi.

## Navigasi brand dan kategori

Menu memakai 49 merek dan 23 kategori dari `Daftar_Brand_&_kategori.xlsx`. Data navigasi ada di `resources/js/taxonomy.js`; snapshot sumber dan hash workbook disimpan untuk pengujian. Kategori dikelompokkan menjadi Sepatu, Apparel, dan Perlengkapan. Brand memakai pencarian merek dan panel kategori bertingkat; URL katalog membawa parameter brand dan category bersama. Workbook belum berisi relasi ketersediaan kategori per merek, sehingga daftar ini adalah opsi filter dan bukan klaim stok. Strip informasi memakai tampilan netral dan dapat ditutup sepanjang sesi browser.

## Revisi visual dan interaksi

Penyelarasan terbaru mengacu pada beranda Figma desktop `486:156` dan mobile `557:1179`. CSS khusus beranda berada di `resources/css/home.css`; ukuran kartu, grid kategori, tipografi, komunitas dan footer mengikuti geometri referensi. `resources/js/motion.js` menangani reveal saat masuk viewport, transisi hasil filter, dan feedback jumlah keranjang tanpa menyembunyikan konten saat JavaScript gagal. Gerakan mengikuti preferensi reduced motion. Detail produk memiliki tab yang dapat dinavigasi dengan keyboard, kontrol jumlah, dan dialog foto.

Status audit dan batas yang belum terverifikasi: lihat `DESIGN-REVIEW.md`.

## Pengujian

```powershell
npm test
npm run test:smoke
composer test
vendor/bin/pint --test
npm run build
```

`npm test` memakai test runner bawaan Node.js dan dapat dijalankan tanpa node_modules. Dua belas tes aset, pencarian/filter, varian keranjang, total, render view, MIME, dan pembatasan akses lulus. `npm run test:smoke` menguji koneksi HTTP dan membutuhkan izin koneksi loopback; lingkungan agent memblokirnya dengan EACCES. Test Laravel memerlukan dependency Composer dan PHP 8.4.

## Status migrasi

Source frontend dan aset telah dipindahkan. Instalasi dependency, lockfile, PHPUnit, Pint, build Vite, dan render pada Laravel 13 harus diverifikasi pada runtime yang sesuai. Jangan memakai vendor atau composer.lock Laravel 12 dari repo lama untuk menjalankan repo ini.

Folder `.docs/` dan `.planet_shoes-planning/` tidak diubah.
