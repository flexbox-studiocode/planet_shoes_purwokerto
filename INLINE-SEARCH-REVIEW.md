# Pencarian tanpa menutupi halaman — 13 Desember 2026

| Bagian | Hasil |
| --- | --- |
| A. Permintaan | Kotak pencarian pada screenshot tidak boleh menutupi layar. |
| B. Audit | Pencarian sebelumnya memakai dialog.showModal(), menempatkan formulir di tengah dan menggelapkan seluruh halaman. |
| C. Implementasi | Memindahkan formulir ke baris dalam aliran header. Panel mendorong konten ke bawah, tanpa backdrop, modal, atau focus trap. Ikon pencarian menjadi tombol buka/tutup dengan aria-expanded. Tombol ×, Escape, dan klik di luar menutup panel. Fokus input/penutupan menggunakan preventScroll. Form GET tetap menuju katalog. |
| D. File | resources/views/partials/header.blade.php, partials/dialogs.blade.php; resources/css/navigation.css; resources/js/storefront.js; tests/Feature/HomeTest.php; laporan ini. |
| E. Database | Tidak berubah. Data produk tetap menunggu database. |
| F. Testing | npm test: 22 lulus; npm run test:smoke: 1 lulus. PHPUnit bootstrap TEMP: 6 test, 58 assertion lulus; Pint --test feature test dan git diff --check lulus. Browser HTTP aktual: membuka pencarian dari /masuk tanpa backdrop; mengirim Nike running menuju /katalog?q=Nike+running; viewport 390 px memperlihatkan panel di bawah navbar; Escape menutup panel. Test DOM memastikan form pencarian GET berada di header dan tidak berada di dialog. |
| G. Build | npm run build berhasil, 14 modul. |
| H. Keamanan | Tidak ada dependency/API eksternal atau pengiriman data akun. Query pencarian diproses sebagai parameter URL; tujuan form tetap /katalog. |
| I. Git | Branch frontend/import-storefront. Commit dan status push dilaporkan di chat. Tanpa force push atau merge main. |
| J. Batas | Dialog bantuan akun dan panduan ukuran tetap menjalankan fungsi masing-masing. Perubahan ini khusus pencarian navbar yang ditunjukkan pengguna. |
| K. Folder terlindungi | Folder .docs/ dan .planet_shoes-planning/ tidak diubah. |
| L. Status | SELESAI DAN TERVERIFIKASI. |
