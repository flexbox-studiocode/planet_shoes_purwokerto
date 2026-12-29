# Review penyederhanaan admin produk

Branch: `feat/admin-products-clearer-workflow`

## Masalah dan perubahan

Daftar sebelumnya mengulang jumlah produk pada empat kartu besar dan tab status,
sementara seluruh filter tampil sebelum produk. Formulir juga menampilkan
pengaturan teknis, pratinjau, dan beberapa tombol simpan sekaligus.

- Jumlah total berada di judul; status dipilih melalui satu kelompok tab.
- Pencarian selalu terlihat. Kategori, brand, stok, urutan, dan jumlah per halaman
  berada di panel **Filter & urutan**. Panel otomatis terbuka ketika filter aktif;
  menghapus filter tetap mempertahankan status dan mode tampilan.
- Produk tanpa stok mendapat tautan pemeriksaan. Kartu mobile menggunakan foto
  di kiri dan informasi di kanan, dengan aksi Ubah dan Arsipkan yang terpisah.
- Navigasi mobile lebih ringkas, dengan akses keluar tetap tersedia saat menu dibuka.
- Formulir memiliki empat bagian: informasi, foto, harga/stok, dan publikasi.
  Tautan, SEO, urutan katalog, dan pratinjau disembunyikan dalam panel opsional.
- Publikasi tampil sebelum pratinjau. Satu tombol utama menyesuaikan pilihan:
  **Simpan draft**, **Simpan & tampilkan**, atau **Simpan ke arsip**.
- Satu variasi dapat langsung diisi. Pembuat kombinasi dan pengisian harga/stok
  sekaligus dapat dibuka jika dibutuhkan. Di layar sempit, setiap variasi menjadi
  kelompok input berlabel tanpa perlu menggeser tabel ke samping.
- Foto tambahan dan variasi tambahan pada halaman edit tetap disimpan melalui
  aksi masing-masing; keterangan menjelaskan kapan penyimpanan terjadi.

## Pemeriksaan

- 212 tes frontend lulus; build produksi lulus setelah diselaraskan dengan
  `main` terbaru (`e016a76`).
- 42 tes backend terkait admin produk lulus (317 assertions).
- Browser: daftar kartu, daftar tabel, tambah, dan edit diperiksa pada lebar
  320, 390, 768, 1024, dan 1440 px. Tidak ditemukan overflow halaman atau aksen oren
  pada elemen yang dirender; kuning tetap menjadi aksen utama.
- Filter stok dan urutan diterapkan lalu bertahan setelah navigasi.
- Empat kombinasi warna/ukuran dibuat, harga/stok diterapkan bersama, dan draft
  berhasil disimpan. Harga/stok kemudian diubah dan produk ditampilkan.
- Draft tanpa variasi berhasil disimpan. Menu mobile tetap menyediakan logout.
- Semua perubahan data browser memakai database SQLite QA terpisah dan produk
  sintetis; database toko tidak digunakan.

## Review lokal

Jalankan aplikasi Laravel dengan konfigurasi lingkungan lokal. Pada sesi demo
ini server QA berjalan di `http://127.0.0.1:4183/admin/products`.
File build tetap dihasilkan oleh `npm run build`; aset lokal yang belum dilacak
Git tidak disertakan dalam commit.

Perubahan ini hanya mencakup antarmuka produk dan penanda konteks di layout admin.
Skema database, aturan otorisasi, audit inventori, dan endpoint simpan tetap sama.
Teman reviewer dapat membandingkan branch dengan `main`, mencoba alur di atas,
lalu melakukan merge setelah review.
