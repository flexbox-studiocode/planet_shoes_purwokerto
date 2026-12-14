# Pergantian bahasa langsung — 13 Desember 2026

| Bagian | Hasil |
| --- | --- |
| A. Permintaan | Ikuti perilaku bahasa smktelkom-pwt.sch.id: langsung ID ↔ EN, tanpa pilihan dropdown dan tanpa terasa berpindah halaman. |
| B. Audit | Screenshot pengguna menunjukkan dropdown dua bahasa. Referensi diperiksa melalui browser: tombol Switch to English berubah menjadi Switch to Indonesian dan tetap pada URL yang sama. |
| C. Implementasi | Mengganti dropdown dengan satu tombol yang mengubah bahasa langsung. URL/history tidak dimutasi, tidak ada submit atau reload. Posisi viewport dipertahankan selama perubahan teks. Preferensi bahasa tetap disimpan; status perubahan dan tujuan tombol tersedia bagi pembaca layar. CSS dan handler dropdown yang tidak diperlukan dibuang. |
| D. File | resources/views/partials/header.blade.php; resources/js/language.js; resources/css/language.css; tests/Feature/HomeTest.php; laporan ini. |
| E. Database | Tidak berubah. |
| F. Testing | npm test: 22 lulus; npm run test:smoke: 1 lulus. PHPUnit bootstrap TEMP: 6 test, 56 assertion lulus. Pint --test feature test dan git diff --check lulus. Browser menguji HTTP Laravel aktual http://127.0.0.1:8001/#kategori pada desktop dan viewport 390 px: EN → ID → EN, URL tetap dan halaman berada pada kategori. Pengujian HP terakhir mengembalikan bahasa Indonesia. Test struktur HTML memeriksa tombol bahasa, pencarian, akun, keranjang, serta memastikan main/footer berada di luar header. |
| G. Build | npm run build berhasil, 14 modul. |
| H. Keamanan | Tidak ada API eksternal, dependency baru, pengiriman input pengguna, atau perubahan autentikasi. |
| I. Git | Branch frontend/import-storefront. Hash commit dan hasil push dilaporkan di chat. Tidak mengubah main atau force push. |
| J. Batas | Tulisan yang menyatu dalam gambar kampanye tetap bagian dari aset asli. Pergantian bahasa mencakup teks antarmuka. Panjang teks berbeda dapat sedikit mengubah tinggi elemen; pergantian tidak membuka halaman lain. |
| K. Folder terlindungi | Folder .docs/ dan .planet_shoes-planning/ tidak diubah. |
| L. Status | SELESAI DAN TERVERIFIKASI. |
