# Menyiapkan Laravel untuk artisan serve

| Bagian | Hasil |
|---|---|
| A. Ringkasan | PHP 8.4.28 portable, dependency Laravel/npm, environment lokal, dan build Vite disiapkan. Server artisan berhasil dimulai, tetapi koneksi browser ke server agent timeout sehingga server perlu dijalankan dari terminal Windows biasa. |
| B. Audit awal | PHP aktif XAMPP 8.2.12; tidak ada vendor/autoload.php, .env, composer.lock, atau package-lock.json pada repo baru. Port 8000 melayani aplikasi lama dengan PHP 8.2 dan assets styles.css/app.js. |
| C. Implementasi | Runtime resmi PHP x64 NTS terpisah pada D:/planet_shoes/.runtime/php84. SHA-256 ZIP sesuai sumber resmi. Ekstensi Laravel diaktifkan pada runtime portable. Cache sementara yang writable dipakai untuk proses agent; bootstrap mendukung path drive Windows pada APP_*_CACHE. composer.lock dan package-lock.json dihasilkan. .env lokal disalin dari .env.example dan key dibuat. |
| D. File berubah | bootstrap/app.php, composer.lock, package-lock.json, README.md, RUNTIME-REVIEW.md. .env, vendor, node_modules, build, runtime portable dan cache adalah file lokal yang tidak di-commit. |
| E. Database | Tidak ada migration, query bisnis, atau perubahan database. Konfigurasi MySQL tetap kosong. |
| F. Testing | composer install dan composer validate lulus setelah cache diarahkan ke temp. npm test 12/12 lulus. HomeTest 2/2, 6 assertions lulus dengan PHP 8.4.28. PHPUnit memakai salinan test yang sama dan bootstrap di temp karena pemeriksaan is_readable pada workspace gagal di sandbox; dijalankan --no-configuration. Pint --test bootstrap/app.php lulus. Request lewat Laravel HTTP kernel memberi status 200 dengan placeholder katalog dan URL aset build. |
| G. Build | npm run build lulus: Vite 7.3.8, 7 modules, manifest serta CSS/JS di public/build. |
| H. Keamanan | Tidak mengubah XAMPP, PATH Windows permanen, firewall, ACL, vendor source, atau kredensial produksi. .env dan application key tidak dicetak/di-commit. |
| I. Git | Perubahan setup disimpan pada frontend/import-storefront; tidak merge/push main. |
| J. Blocker | php artisan serve --port=8001 --no-reload melaporkan server berjalan, tetapi request HTTP dan browser ke server agent timeout. Server agent sudah dihentikan agar port dapat dipakai terminal normal. HTTP kernel berhasil, akses jaringan browser belum terverifikasi. |
| K. Folder terlindungi | Folder .docs/ dan .planet_shoes-planning/ tidak diubah. |
| L. Status | Setup runtime/build dan tes terkait terverifikasi. Akses server melalui browser TERHAMBAT lingkungan agent; perlu terminal Windows biasa. |

## Jalankan dari terminal Windows biasa

```powershell
cd D:\planet_shoes\planet_shoes_purwokerto
$env:Path = "D:\planet_shoes\.runtime\php84;" + $env:Path
php artisan serve --host=127.0.0.1 --port=8001
```

Buka http://127.0.0.1:8001/. Environment cache temp dari proses agent tidak ditulis ke .env. Runtime dari terminal normal menggunakan cache standar Laravel.
