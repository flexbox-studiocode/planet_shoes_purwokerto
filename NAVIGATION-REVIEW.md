# Revisi navbar, brand, dan status katalog

| Bagian | Hasil |
|---|---|
| A. Ringkasan | Navbar mengikuti gambar pengguna; brand bisa digeser; produk contoh disembunyikan sampai database terhubung. |
| B. Audit awal | Branch frontend/import-storefront bersih dan telah mengikuti origin/frontend/import-storefront. Implementasi masih memakai empat produk contoh dan brand grid statis. |
| C. Implementasi | Dropdown kategori/cabang, ikon informasi belanja guest, penanda halaman aktif. Brand overflow dengan drag, swipe native, scrollbar dan keyboard. Array runtime produk dikosongkan; detail produk lama mengembalikan 404. Harga, stok, diskon, warna, dan foto produk contoh tidak ditampilkan. Empty state informatif. CSS status sold-out disiapkan abu-abu dengan badge hitam untuk data nyata kelak. |
| D. File berubah | Daftar lengkap di bawah. |
| E. Database | Tidak ada perubahan schema atau koneksi database. Katalog tetap belum terhubung. |
| F. Testing | npm test: 12/12 lulus. node --check untuk catalog.js, storefront.js, navigation.js lulus. php -l HomeController.php lulus pada PHP 8.2. Browser Edge: dropdown kategori terbuka; drag horizontal menggeser logo dari Specs sampai Puma; empty state tampil tanpa nama/harga/foto produk contoh. |
| G. Build | Vite/PHP 8.4/dependency Laravel belum tersedia; build produksi dan PHPUnit belum diverifikasi. |
| H. Keamanan | Tidak menambahkan login pelanggan, endpoint transaksi, secret, atau dependency. Data pengujian hanya di tests/Fixtures. Keranjang lama divalidasi terhadap katalog kosong sehingga item contoh tidak ditampilkan. |
| I. Git | Commit dan push ditujukan ke frontend/import-storefront. Tidak melakukan merge/push main. Hasil push dilaporkan di chat. |
| J. Blocker | Database produk belum terhubung. Review browser menggunakan render lokal karena pratinjau in-app tidak dapat terhubung. Swipe touch disediakan oleh overflow native; belum diuji pada perangkat fisik. |
| K. Folder terlindungi | Folder .docs/ dan .planet_shoes-planning/ tidak diubah. |
| L. Status | Implementasi lokal dan pengujian frontend selesai. Verifikasi runtime produksi TERHAMBAT dependency. |

Gambar hero, logo brand, kategori, dan elemen merek tetap dipakai. Penghapusan gambar mengacu pada foto produk contoh di katalog. Berkas sumber aset lokal tidak dihapus destruktif. Tidak menampilkan status stok habis sebelum tersedia data nyata dari database.

## File dibuat/diubah

- NAVIGATION-REVIEW.md
- README.md
- app/Http/Controllers/Storefront/HomeController.php
- resources/css/app.css
- resources/css/navigation.css
- resources/js/catalog.js
- resources/js/navigation.js
- resources/js/storefront.js
- resources/views/branches.blade.php
- resources/views/catalog.blade.php
- resources/views/home.blade.php
- resources/views/partials/dialogs.blade.php
- resources/views/partials/footer.blade.php
- resources/views/partials/header.blade.php
- resources/views/partials/notice.blade.php
- scripts/preview.mjs
- tests/Fixtures/catalog.mjs
- tests/Frontend/assets.test.mjs
- tests/Frontend/catalog.test.mjs
- tests/Frontend/preview.test.mjs
- tests/Smoke/preview-http.mjs
