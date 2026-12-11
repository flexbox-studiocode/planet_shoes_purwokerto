# Laporan pemindahan frontend Planet Shoes

| Bagian | Hasil |
|---|---|
| A. Ringkasan | Source frontend dan 106 aset dipindahkan ke repo flexbox-studiocode/planet_shoes_purwokerto. |
| B. Audit awal | Branch main bersih; hanya dokumen perencanaan dan LICENSE. Belum ada aplikasi/backend. |
| C. Implementasi | Fondasi target Laravel 13/PHP 8.4; beranda Blade; CSS/interaksi dipindahkan ke resources; Vite, Tailwind, Alpine disiapkan; HomeController membuat manifest aset. Pratinjau diberi penanda data contoh. Lima halaman terhubung: home, katalog, detail, keranjang, dan cabang. Partial header/footer/dialog dipakai ulang. |
| D. File berubah | Daftar lengkap file baru di bawah. Tidak ada file tracked sebelumnya yang diubah atau dihapus. |
| E. Database | Tidak ada migration, database, koneksi production, atau perubahan skema. Default konfigurasi MySQL. Model admin dasar tersedia tanpa route autentikasi atau fitur akun pelanggan. |
| F. Testing | npm test: 11/11 lulus (aset, filter, varian, total, router pratinjau, MIME, penolakan akses private). node --check: entrypoint dan storefront lulus. php -l: seluruh PHP lulus pada PHP 8.2.12. composer validate: lulus. 106 SHA-256 aset sama dengan source. PHPUnit belum dijalankan karena dependency/runtime target belum tersedia. |
| G. Build | Belum dapat dijalankan: npm install gagal ENOTFOUND registry.npmjs.org; composer install --dry-run gagal DNS repo.packagist.org. Tidak ada lockfile hasil resolusi. |
| H. Keamanan | .env lama, vendor lama, cache sesi/log, dan secret tidak dipindahkan. Tidak ada endpoint transaksi. Harga/stok/cart contoh bukan sumber kebenaran pembayaran. |
| I. Git | Branch frontend/import-storefront. Implementasi sudah di-commit pada branch ini. Push dicoba memakai username adityanurarif9-ai, tetapi gagal karena Git Credential Manager/prompt shell ditolak Windows (0xC0000022), sehingga remote belum terverifikasi menerima commit. Repo lama tetap utuh. |
| J. Blocker | PHP tersedia 8.2.12; target repo PHP 8.4. Dependency Laravel 13 dan npm belum terpasang karena akses DNS dibatasi. PHPUnit, Pint, Vite build, dan HTTP smoke gagal EACCES pada koneksi loopback. Review render file lokal pada desktop serta lebar 390 dan 320 px sudah dilakukan. Build Laravel tetap belum terverifikasi. |
| K. Folder terlindungi | Folder .docs/ dan .planet_shoes-planning/ tidak diubah. git status pada kedua folder kosong. |
| L. Status | Pemindahan source, frontend lima halaman, serta 11 tes otomatis selesai. Runtime/build Laravel 13: TERHAMBAT. Backend transaksi belum dikerjakan. |

## Perbedaan scope yang ditemukan

Figma memuat login pelanggan dan member, sementara panduan Paket 2 menetapkan checkout guest dan mengecualikan akun pelanggan/member. Implementasi ini membawa lima halaman frontend dan interaksi pratinjau; tidak menambahkan akun, stok per cabang, checkout, payment, atau layanan AI. Folder spesifikasi tidak diubah.

## Langkah berikutnya

Gunakan PHP 8.4 pada terminal lokal dengan akses dependency, lalu ikuti README.md untuk composer install, pembuatan .env dan key lokal, npm install, npm run build, composer test, dan Pint. Lockfile harus dihasilkan dari instalasi dependency yang berhasil sebelum integrasi ke main.

## Verifikasi antarmuka terbaru

Render diagnostik Blade diperiksa di Chrome lewat file lokal karena server HTTP tidak dapat dijangkau lingkungan browser. Review mencakup hero desktop/mobile, logo brand, foto produk, kategori, detail, dan keranjang. Pada viewport 390 px, filter Running menghasilkan satu produk KANKY Zen. Fixture keranjang dua KANKY Zen berkurang dari Rp577.600 menjadi Rp288.800 setelah satu item dikurangi, lalu menampilkan kondisi kosong setelah dihapus. Ini pengujian frontend dengan data contoh, bukan bukti backend transaksi atau persistensi lintas halaman pada Laravel.

Tombol cabang mobile ditambahkan. History URL katalog tidak dimutasi pada protokol file agar render diagnostik tidak melempar SecurityError; URL filter tetap dipertahankan pada HTTP.

## Penyelarasan desain

Referensi beranda desktop 486:156 dan mobile 557:1179 dipakai untuk penyelarasan Poppins, ikon navigasi lokal, susunan header mobile, kampanye dua cabang, rasio gambar komunitas, kategori, serta aksen kontak dan footer. Ukuran 320 dan 390 px diperiksa melalui browser. Akun pelanggan diganti akses cabang sesuai scope; area Tanya AI menjadi pencarian katalog yang berfungsi. Produk, ukuran dan keranjang masih data contoh. Font Poppins/Montserrat dimuat dari Google Fonts dengan fallback lokal.

## Daftar file baru

- .env.example
- .gitignore
- MIGRATION.md
- README.md
- app/Http/Controllers/Controller.php
- app/Http/Controllers/Storefront/HomeController.php
- app/Models/User.php
- app/Providers/AppServiceProvider.php
- artisan
- bootstrap/app.php
- bootstrap/cache/.gitignore
- bootstrap/providers.php
- composer.json
- config/app.php
- config/auth.php
- config/cache.php
- config/database.php
- config/filesystems.php
- config/logging.php
- config/mail.php
- config/queue.php
- config/services.php
- config/session.php
- package.json
- phpunit.xml
- public/assets/00706fe5a0a63cf8.png
- public/assets/0402c2d9286e40b7.png
- public/assets/053f197349db81ac.svg
- public/assets/0574f81f81918848.png
- public/assets/076674d03dace96e.svg
- public/assets/08f486a129bbd1a3.svg
- public/assets/0b6c838f56588f76.png
- public/assets/0eb47fd59dd6e384.png
- public/assets/112e49fe07da392d.png
- public/assets/14d14f2678ff9b79.png
- public/assets/1ea358b0969d194d.png
- public/assets/1f22b2e4f1464743.png
- public/assets/21b863431677db48.png
- public/assets/26bfd7daddd4ca9e.svg
- public/assets/2bf2b308fa22586e.png
- public/assets/2c2b53fa210661b2.svg
- public/assets/2ca03f41ebd660b2.svg
- public/assets/357b470d4b2c4421.svg
- public/assets/3a00c57e38c5087c.png
- public/assets/433fb77734ee2d45.png
- public/assets/437b9e2d0bc8f864.svg
- public/assets/44a7748818e67259.png
- public/assets/484f1131466584c9.svg
- public/assets/48ace839c97ae856.png
- public/assets/48bc52156e1e178e.svg
- public/assets/4a10c38d99185350.svg
- public/assets/4a2425d279f118a7.png
- public/assets/4e365035d4d7ba50.svg
- public/assets/518416afb5191f1f.png
- public/assets/533897aa1596aabd.png
- public/assets/551d40425f15fd56.png
- public/assets/561af4b1cfe623e2.png
- public/assets/579e07a7a67d5918.png
- public/assets/58eef2a5c2d498c1.svg
- public/assets/58f4d9cc2b348126.svg
- public/assets/5a8685cd402e2701.svg
- public/assets/5b7591f2cfce6da7.png
- public/assets/5e2bf9d7828b3461.png
- public/assets/5f3ff42004760e6e.png
- public/assets/60195c9fab881f16.svg
- public/assets/62d85aa9e5e3638c.png
- public/assets/69a52fc5136bc055.png
- public/assets/6caf0ac4c21efdd8.png
- public/assets/6d1d6b5570774684.svg
- public/assets/6e9b461beb92d822.svg
- public/assets/6f5515a5e2a7de21.png
- public/assets/710d2ea6c4db68af.png
- public/assets/713b9095e664ca42.png
- public/assets/7152d6f46c9aeab5.png
- public/assets/71a40f725e3abf6c.png
- public/assets/75d8fe35848a11ce.png
- public/assets/7707f9404a395c3c.svg
- public/assets/81b47f3775978d62.png
- public/assets/84694d640382c263.svg
- public/assets/85ffb7cd60f83155.png
- public/assets/870fa43cf2a3557d.svg
- public/assets/875978b77263442e.svg
- public/assets/88c0d97452456a75.svg
- public/assets/88e8a85945e95264.svg
- public/assets/8a6900177834dcb3.png
- public/assets/8b4943657a13b345.png
- public/assets/8d79201f03d7acb8.svg
- public/assets/9070a2ce7be4fd7f.png
- public/assets/9304fe21cf89b63a.svg
- public/assets/9c171c018b9bb53c.svg
- public/assets/9c9ab18ddae9b115.svg
- public/assets/a23206a75f43421d.svg
- public/assets/a346e1d660507478.svg
- public/assets/a37bd7824a7d1859.svg
- public/assets/a55c9623b51ce777.svg
- public/assets/a9c5ba42a2c5a582.png
- public/assets/ac1489068087fa6d.svg
- public/assets/acf2a0e262aa5227.svg
- public/assets/af8daa2917b5934f.png
- public/assets/b152f3382f242501.svg
- public/assets/b4a9f2de99956b1d.svg
- public/assets/b68fe5b32b495fa6.svg
- public/assets/b7915770d5f246e6.png
- public/assets/bb51f8acd23544dd.png
- public/assets/c0060156727f7c5a.svg
- public/assets/c0ff19f69059b4a3.svg
- public/assets/c1a9c71fe8b72d82.svg
- public/assets/c27184c006b84eb2.svg
- public/assets/c41b5cb0da77965d.svg
- public/assets/c46c2156509a57ab.png
- public/assets/c5e751cc96e980dd.png
- public/assets/d076221194476095.svg
- public/assets/d1902a1a1363dcf9.svg
- public/assets/d29a61c785f8acb7.png
- public/assets/d350b052f76ff6de.png
- public/assets/d3f09ea36e2f2bc0.svg
- public/assets/d521bb3c60fd6f78.svg
- public/assets/d71c340b8e29084b.svg
- public/assets/d7a7178f4e98ec2e.svg
- public/assets/dbab90ba2cc80bd5.svg
- public/assets/dc488f30b0663d2f.png
- public/assets/de2c9dae10b8ab20.png
- public/assets/e568ac15d2ef5ca1.svg
- public/assets/eb7c5c54e7158e66.svg
- public/assets/ecea12be31d20f09.png
- public/assets/f5f4c6758942459d.png
- public/assets/f7dfaba8654dcb2a.svg
- public/assets/f825d6ce4984f221.svg
- public/assets/f8a1afe52bba40fb.svg
- public/assets/fcb7c84fbb86d65c.svg
- public/assets/fdf9f1cb352ab678.png
- public/index.php
- resources/css/app.css
- resources/css/pages.css
- resources/css/storefront.css
- resources/js/app.js
- resources/js/catalog.js
- resources/js/storefront.js
- resources/views/branches.blade.php
- resources/views/cart.blade.php
- resources/views/catalog.blade.php
- resources/views/home.blade.php
- resources/views/partials/dialogs.blade.php
- resources/views/partials/footer.blade.php
- resources/views/partials/head.blade.php
- resources/views/partials/header.blade.php
- resources/views/partials/notice.blade.php
- resources/views/product.blade.php
- routes/console.php
- routes/web.php
- scripts/preview.mjs
- storage/app/private/.gitignore
- storage/app/public/.gitignore
- storage/framework/cache/data/.gitignore
- storage/framework/sessions/.gitignore
- storage/framework/views/.gitignore
- storage/logs/.gitignore
- tests/Feature/HomeTest.php
- tests/Frontend/assets.test.mjs
- tests/Frontend/catalog.test.mjs
- tests/Frontend/preview.test.mjs
- tests/Smoke/preview-http.mjs
- tests/TestCase.php
- vite.config.js
