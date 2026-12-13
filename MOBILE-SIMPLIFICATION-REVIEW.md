# Layout HP lebih sederhana - 13 Desember 2026

| Bagian | Hasil |
| --- | --- |
| A. Permintaan | Hapus navigasi bawah pada screenshot, sederhanakan layout HP, kecilkan pencarian. |
| B. Audit | Navigasi bawah menduplikasi menu atas, memakan ruang tetap, dan menjadi satu-satunya akses akun yang terlihat pada HP. Pencarian hampir memenuhi layar. |
| C. Implementasi | Hapus markup, CSS, dan pengaturan status navigasi bawah. Hilangkan padding bawah dan turunkan toast. Tambahkan akses akun di menu atas. Header HP 64 px dengan ikon 25 px dalam target sentuh 40 x 44 px. Popover pencarian HP maksimal 280 px dengan placeholder pendek. Form pencarian beranda menjadi satu baris sederhana di HP; filter kategori horizontal. |
| D. File | partials/header.blade.php, partials/footer.blade.php; CSS navigation, home, pages, interactions; JS storefront, account; laporan ini. |
| E. Database | Tidak berubah. |
| F. Testing | Browser Laravel 8001: viewport 390 x 645 menunjukkan navigasi bawah hilang, pencarian ringkas, Escape menutup, menu menampilkan akses akun; viewport 320 x 645 menunjukkan header dan menu tetap muat. Hasil tes otomatis dilaporkan di chat. |
| G. Build | Vite production build dijalankan setelah perubahan terakhir. |
| H. Keamanan | Tidak ada dependency atau layanan eksternal baru. |
| I. Git | Branch frontend/import-storefront. Commit/push dilaporkan di chat. |
| J. Batas | Form akun tetap mengikuti integrasi yang sudah tersedia. Produk tetap menunggu database. |
| K. Folder terlindungi | .docs/ dan .planet_shoes-planning/ tidak diubah. |
| L. Status | Implementasi dan pemeriksaan visual selesai. |
