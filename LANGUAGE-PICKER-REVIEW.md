# Perbaikan pemilih bahasa — 13 Desember 2026

| Bagian | Hasil |
| --- | --- |
| A. Permintaan | Perbaiki tombol translate yang ditunjukkan pada screenshot pengguna dan fungsi Indonesia/English. |
| B. Audit | Bentuk tombol sebelumnya kotak dengan chevron tambahan. Pada pengujian viewport 390 px, pemindahan fokus otomatis saat klik membuat opsi bahasa menutup sebelum dipilih. Tautan Semua produk dengan panah dan variasi pemisah jumlah koleksi belum seluruhnya diterjemahkan. |
| C. Implementasi | Tampilan kapsul putih, ikon berasio persegi, label ID/EN dan area klik minimal 44 px. Klik mempertahankan fokus pada tombol; tombol panah keyboard tetap memindahkan fokus ke pilihan. Terjemahan tautan kategori, pemisah jumlah koleksi, dan singular product/item diperbaiki. |
| D. File | resources/css/language.css; resources/js/language.js; resources/views/partials/header.blade.php; tests/Frontend/language.test.mjs; laporan ini. |
| E. Database | Tidak berubah. |
| F. Testing | npm test: 22 lulus. npm run test:smoke: 1 lulus. git diff --check lulus. Browser: ID → English di beranda, pindah ke kategori tetap English, kembali ID; viewport 390 px membuka dropdown yang tetap terlihat, memilih English dan kembali ID. |
| G. Build | npm run build berhasil, 14 modul. |
| H. Keamanan | Tanpa API terjemahan eksternal/dependency baru. URL, input pengguna, nama merek, dan data akun tidak dikirim. Preferensi bahasa tetap menggunakan penyimpanan lokal yang sudah tersedia. |
| I. Git | Branch frontend/import-storefront. Commit dan hasil push dilaporkan di chat; tanpa force push atau merge main. |
| J. Batas | Pengujian visual menggunakan pratinjau Blade dan bundle lokal dengan pemetaan tautan antarlaman untuk diagnostik. Tulisan yang sudah menyatu dalam gambar banner tidak diubah otomatis; perbaikan terjemahan mencakup teks antarmuka. |
| K. Folder terlindungi | Folder .docs/ dan .planet_shoes-planning/ tidak diubah. |
| L. Status | SELESAI DAN TERVERIFIKASI. |
