# Konsolidasi satu folder proyek — 13 Desember 2026

| Bagian | Hasil |
| --- | --- |
| A. Permintaan | Pindahkan perubahan lama yang belum ada dan sisakan satu folder proyek aktif. |
| B. Audit | Source D:\planet_shoes\planet_shoes, target D:\planet_shoes\planet_shoes_purwokerto. Working tree target awal bersih. Seluruh 106 aset lama identik menurut SHA256 dengan target; tidak ada aset tertinggal atau konflik nama. Source lama memiliki enam file tracked berubah serta file untracked. |
| C. Implementasi | Mempertahankan implementasi modular dan halaman terpisah pada target. Memindahkan perilaku navbar sticky dan bayangan saat scroll dari source lama, dengan scroll listener pasif dan requestAnimationFrame. README menjelaskan satu folder aktif dan dua terminal Laravel/Vite di port 8001. Folder lama dihapus setelah cadangan lengkap dan pemeriksaan ulang sumber berhasil. |
| D. File | resources/css/navigation.css; resources/js/motion.js; README.md; laporan ini. Cadangan lokal berada di D:\planet_shoes\.runtime\legacy-backups\planet_shoes-before-consolidation-20261213.zip. |
| E. Database | Tidak berubah. Environment lama tidak menimpa target. Produk contoh lama tidak dimasukkan kembali ke katalog yang menunggu database. |
| F. Testing | npm test: 22 lulus; npm run test:smoke: 1 lulus; git diff --check lulus. Browser memperlihatkan navbar tetap terlihat dan bayangan muncul saat beranda berada pada bagian kategori. Pratinjau visual menggunakan Blade dan bundle lokal. Semua entry ZIP diverifikasi menurut ukuran dan SHA256 terhadap source; sumber diperiksa ulang sebelum cleanup. Folder lama sudah tidak ada; artisan target tetap ada. |
| G. Build | npm run build berhasil, 14 modul. |
| H. Keamanan | Cadangan lengkap 6523 file, 78232358 byte sebelum kompresi, termasuk riwayat Git dan konfigurasi lokal. ZIP SHA256: 4276c4e3504026eb9fabddcac286cbb8d7b52d3217ec1c3b12acc144d17cd791. Arsip bersifat lokal, tidak masuk Git dan tidak diunggah. Target cleanup dicek persis D:\planet_shoes\planet_shoes, bukan direktori induk atau target aktif. |
| I. Git | Branch frontend/import-storefront. Commit dan hasil push dilaporkan di chat; tidak menggabungkan main atau menimpa riwayat. |
| J. Batas | CIM untuk inventaris proses PHP tidak tersedia; tidak ada proses yang dihentikan secara paksa. Folder lama berhasil dihapus tanpa error. Dua script download Figma lama dengan URL sementara, konfigurasi runtime lama, dan source monolit lama disimpan dalam ZIP untuk pemulihan, bukan dijalankan pada target. |
| K. Folder terlindungi | Folder .docs/ dan .planet_shoes-planning/ tidak diubah. |
| L. Status | SELESAI DAN TERVERIFIKASI untuk konsolidasi lokal. |

## Pemetaan source lama

| Source lama | Implementasi yang dipertahankan |
| --- | --- |
| public/app.js: manifest gambar, banner HP, brand/kategori | resources/js/storefront.js dan HomeController target; seluruh 106 aset tersedia identik. |
| public/app.js: reveal dan gerakan antarmuka | resources/js/motion.js; dukungan reduced motion tetap dipertahankan. |
| public/styles.css: navbar tetap terlihat dan bayangan scroll | resources/css/navigation.css dan resources/js/motion.js, dipindahkan pada konsolidasi ini. |
| public/app.js dan public/styles.css lainnya | Target telah memakai resources/js dan resources/css lewat Vite; source monolit tidak disalin sebagai entrypoint kedua. |
| routes/web.php: registrasi aset otomatis | HomeController target sudah menangani manifest; route multipage target dipertahankan. |
| composer.json: autoload App | Sudah tersedia pada fondasi Laravel target. |
| app/.gitignore | Placeholder source lama; target sudah mempunyai implementasi app. |
| download-current-figma-assets.ps1 dan download-figma-assets.ps1 | Dipertahankan dalam arsip lokal; URL ekspor sementara dan path proyek lama tidak dipakai lagi. |
