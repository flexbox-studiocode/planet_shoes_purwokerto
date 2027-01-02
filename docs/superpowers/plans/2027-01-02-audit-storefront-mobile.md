# Rencana audit dan perbaikan storefront mobile Planet Shoes

Tujuan audit ini adalah memastikan pelanggan dapat menyelesaikan alur belanja dan pengelolaan akun di layar kecil. Setiap temuan yang bisa direproduksi diperbaiki dalam siklus yang sama, kemudian skenario terkait dijalankan ulang.

Baseline adalah `origin/main` di `c358e41`, yang sudah memuat PR #138. Audit memakai Laravel, hasil build Vite, SQLite dengan data sintetis, dan Playwright. Inventaris halaman bersumber dari `routes/web.php`. Integrasi pembayaran, ongkir, email, dan GPS diuji dengan data lokal atau respons simulasi.

## Matriks perangkat

- Jalankan sapuan halaman dan state pada Chromium dan WebKit di 320, 360, 390, dan 430 px. Cek potret pendek, lanskap 844 × 390, dan batas breakpoint 760/761 serta 940/941 px pada komponen terkait.
- Jalankan alur belanja utama pada kedua engine, dengan sentuhan, scroll, tombol Back, reload yang disengaja, dan dua tab. Periksa desktop 1366 × 900 untuk regresi shared CSS.
- Jalankan skenario terpilih dengan ID/EN, reduced motion, viewport pendek saat mengisi form, nama atau alamat panjang, teks tanpa spasi, gambar gagal, daftar kosong, dan respons lambat atau gagal.
- Perlakukan browser emulasi, perangkat fisik, dan layanan live sebagai cakupan berbeda. Laporkan hasil per skenario sebagai lulus, gagal, atau terhalang, dengan sebabnya.

## Skenario

| ID | Area | Skenario dan hasil yang harus dibuktikan |
| --- | --- | --- |
| M01 | Beranda dan header | Kunjungan baru, consent cookie, pilih Purwokerto/Purbalingga, ganti cabang, Back, dua tab berisi cabang berbeda, tutup menu dengan tombol dan Escape, pencarian, pergantian ID/EN, dan scroll. Header tetap muat dan pilihan cabang hanya memicu navigasi yang diperlukan. |
| M02 | Katalog dan pencarian | Kategori dan brand, pencarian dengan dan tanpa hasil, pencarian cepat berturut-turut, filter, reset, urut, drawer dan pagination saat tersedia. URL dan hasil konsisten, kontrol bisa disentuh, teks panjang tetap terbaca. |
| M03 | Detail produk dan ulasan | Multi-foto dan foto tunggal, geser gambar, zoom dan X, pilihan warna/ukuran, stok habis, jumlah, panduan ukuran, ulasan kosong/terisi, tambah ke keranjang, dan beli sekarang. Galeri, tombol aksi, dan informasi stok tetap di dalam layar. |
| M04 | Keranjang | Tamu dan pelanggan, kosong/berisi, pengubahan jumlah, pilih/hapus, perubahan stok, checkout dari item terpilih, dan pergantian cabang. Total, checkout, dan kontrol item bisa disentuh tanpa ditutupi tombol AI. |
| M05 | Checkout | Guard tamu, masuk, alamat tersimpan dan alamat baru, pilihan wilayah bertingkat, kolom wajib, kode pos, ongkir kosong/gagal/tersedia, ongkir berubah setelah alamat diubah, voucher valid/tidak valid, persetujuan, dan submit pesanan uji. Tombol pembayaran dan hasilnya terlihat, termasuk pada viewport pendek. |
| M06 | Order dan pembayaran | Status menunggu, dibayar, gagal, kedaluwarsa, batal, selesai dan pelacakan. Cek menu pembayaran, QRIS/transfer, bukti valid/tidak valid, konfirmasi batal, dan tampilan detail pesanan. Gunakan transaksi, gambar, dan pengiriman sintetis. |
| M07 | Autentikasi | Masuk valid/salah, daftar valid/invalid, lupa sandi, layar verifikasi/OTP, kembali ke checkout, sesi kedaluwarsa, dan logout. State error dan CTA tetap terbaca dan navigasi tidak terjebak. |
| M08 | Akun dan alamat | Profil, batal/simpan, picker tanggal, password, riwayat pesanan, filter, alamat kosong/tersimpan, tambah/edit/hapus/utama, GPS batal/izin/ditolak, serta peta. Dialog tetap bisa ditutup dan perubahan yang disimpan terlihat setelah reload. |
| M09 | Member, notifikasi, bantuan | Reguler/member, pendaftaran member dan dialog QRIS, daftar/badge notifikasi, baca satu/semua, preferensi, pengaduan dan retur kosong/terisi. Verifikasi panel saat konten panjang dan menu akun bersamaan dengan widget. |
| M10 | Halaman informasi dan AI | Cabang, Tentang, kontak, event daftar/detail/404, sertifikat, enam kebijakan, panduan ukuran, chatbot mini dan penuh, buka/tutup, input kosong/panjang, offline/online dengan respons simulasi, dan viewport saat input aktif. |

## Urutan audit dan perbaikan

1. Siapkan database uji dan fixture untuk dua cabang, pelanggan reguler/member, produk, alamat, notifikasi, dan status order. Catat SHA baseline dan hasil build.
2. Inventarisasi rute publik dan berautentikasi. Untuk setiap halaman, rekam status akhir, error JavaScript, gambar gagal, serta `scrollWidth` dibanding lebar viewport. Ukur posisi panel, tombol, dan dialog secara terpisah agar overflow di dalam dialog juga terdeteksi.
3. Jalankan interaksi M01–M10 dengan kontrol asli storefront. Bedakan scroll yang sengaja dirancang untuk carousel atau tabel dari konten yang terpotong. Periksa fokus untuk modal, penutupan overlay, akses ke aksi utama, dan state ketika form mendapat fokus.
4. Catat setiap temuan dengan rute, engine, viewport, data uji, langkah reproduksi, hasil aktual dan yang diharapkan, serta screenshot. Prioritaskan checkout atau kehilangan progres, aksi yang tidak bisa dipakai, konten terpotong, lalu masalah visual yang tidak menghambat.
5. Perbaiki komponen yang menjadi sumber bug dan ulangi reproduksi dengan data yang sama. Tambahkan tes regresi pada perilaku yang belum dilindungi. Simpan screenshot sebelum/sesudah jika hasil visual berubah.
6. Jalankan ulang sapuan browser dan alur berisiko, tes frontend, suite PHP terkait, build, dan `git diff --check`. Laporkan cakupan aktual, skenario terhalang, dan file yang berubah.

## Kriteria lulus

- Lebar dokumen tidak melebihi viewport lebih dari 1 CSS px. Panel dan aksi penting muat pada sumbu horizontal, dengan scroll internal saat isi melebihi tinggi layar.
- Aksi utama bisa dipicu lewat interaksi browser, status akhir sesuai alurnya, dan fokus kembali ke pemicu yang masih tersedia setelah dialog ditutup.
- Tidak ada gambar inti yang rusak, error JavaScript yang memutus alur, reload berulang, atau hilangnya data saat tindakan yang tidak semestinya terjadi.
- Perbandingan baseline dan perbaikan memakai fixture, engine, viewport, dan kondisi yang sama.
