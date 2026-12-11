# Product Requirements Document (PRD)
## Planet Shoes Purwokerto — Paket 2

## 1. Ringkasan
Website e-commerce untuk menampilkan katalog sepatu olahraga, menerima pesanan online, memproses pembayaran, mengelola stok global, promosi, ulasan, dan informasi cabang Purwokerto serta Purbalingga.

## 2. Tujuan
1. Menyediakan kanal penjualan online resmi.
2. Memudahkan pelanggan mencari produk dan informasi toko.
3. Menyediakan keranjang, checkout, pembayaran, dan status pesanan.
4. Memudahkan admin mengelola katalog, stok, order, promo, dan laporan.

## 3. Aktor
- **Pengunjung/pelanggan:** menjelajah produk dan membuat pesanan tanpa akun pada baseline Paket 2.
- **Admin:** mengelola seluruh operasional dari satu panel terpusat.
- **Manajemen:** menggunakan laporan; role dashboard khusus belum ditetapkan.

## 4. Ruang lingkup Paket 2

### Termasuk
- Katalog produk tanpa batas dan bantuan input produk awal.
- Desain khusus responsif.
- Informasi dua cabang, dua Google Maps, tombol WhatsApp.
- Keranjang dan pemesanan online.
- Riwayat/status pesanan.
- Kalkulasi ongkir otomatis hingga kecamatan melalui provider yang disetujui.
- Admin memasukkan nomor resi dan pelanggan dapat melihatnya.
- Transfer bank manual dengan upload bukti.
- Pembayaran otomatis QRIS dan Virtual Account; e-wallet melalui QRIS/kanal merchant yang tersedia.
- DOIT.id sebagai gateway terpilih.
- Pengelolaan stok otomatis dengan satu stok global.
- Voucher dan banner dinamis.
- Rating bintang dan komentar.
- Laporan penjualan dan ekspor Excel.
- Pelatihan admin, tiga revisi desain, garansi 60 hari sesuai proposal.

### Tidak termasuk
- Stok terpisah per cabang.
- Origin pengiriman terpisah per cabang.
- Operasional multi-cabang penuh.
- Admin terpisah per cabang.
- Tracking kurir otomatis dan notifikasi otomatis WhatsApp/email.
- Akun pelanggan, wishlist/favorites, loyalty points.
- Flash sale, bundle, foto ulasan, bulk shipping labels, dan fitur Paket 3 lainnya.

## 5. Aturan cabang
- Dua cabang ditampilkan sebagai identitas/informasi toko.
- Pengunjung dapat memilih cabang preferensi untuk konteks informasi/browsing.
- Pilihan cabang tidak mengubah stok, harga, admin, atau origin pengiriman.
- Produk dan stok bersifat global.
- Admin mengelola dua profil cabang dari satu panel.
- Local Delivery radius 10 km per cabang pernah dibahas, tetapi belum terkonfirmasi sebagai bagian Paket 2. Jangan implementasikan sebelum ada persetujuan perubahan scope, biaya, dan operasional.

## 6. Kebutuhan fungsional
| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-01 | Melihat katalog produk aktif | Must |
| FR-02 | Mencari/filter produk | Should |
| FR-03 | Melihat detail dan varian | Must |
| FR-04 | Melihat dua profil cabang | Must |
| FR-05 | Memilih preferensi cabang informasi | Should |
| FR-06 | Menambah/mengubah item keranjang | Must |
| FR-07 | Menghitung subtotal, diskon, ongkir, total | Must |
| FR-08 | Checkout dengan data penerima dan alamat | Must |
| FR-09 | Memilih layanan ongkir dari provider disetujui | Must |
| FR-10 | Membuat order dengan nomor unik | Must |
| FR-11 | Membayar via DOIT.id atau transfer manual | Must |
| FR-12 | Memproses webhook pembayaran terverifikasi | Must |
| FR-13 | Admin memverifikasi transfer manual | Must |
| FR-14 | Menyimpan histori status order | Must |
| FR-15 | Admin mengelola produk dan varian | Must |
| FR-16 | Admin mengelola stok global | Must |
| FR-17 | Admin mengelola banner dan voucher | Must |
| FR-18 | Admin mengelola ulasan | Must |
| FR-19 | Admin memasukkan nomor resi | Must |
| FR-20 | Laporan dan ekspor Excel | Must |

## 7. Kebutuhan nonfungsional
- Keamanan: HTTPS, CSRF, validasi server-side, hashing password, authorization, proteksi webhook.
- Integritas: transaksi database untuk order, pembayaran, dan stok.
- Kinerja: pagination, eager loading, indexing, optimasi gambar.
- Responsif: mobile, tablet, desktop.
- Aksesibilitas: label form, kontras, navigasi keyboard dasar, pesan error jelas.
- Pemeliharaan: modularisasi, migration, seeder, test.
- Audit: histori status order, pembayaran manual, dan pergerakan stok.

## 8. Aturan bisnis
1. Stok global per varian, bukan per cabang.
2. Server adalah sumber kebenaran harga, stok, diskon, ongkir, dan total.
3. Pembayaran otomatis hanya dianggap berhasil setelah verifikasi server-to-server.
4. Redirect browser bukan bukti pembayaran.
5. Webhook diproses idempotent.
6. Transfer manual berstatus menunggu sampai admin menyetujui nominal dan bukti.
7. Resi diinput admin; tidak ada tracking otomatis.
8. Checkout guest menjadi baseline karena akun pelanggan berada di luar Paket 2.
9. Kebijakan reservasi stok untuk order unpaid belum final. Rekomendasi teknis: reservasi sementara, finalisasi setelah pembayaran valid, dan release saat gagal/expired. Wajib mendapat persetujuan bisnis sebelum diterapkan.

## 9. Pembayaran
- DOIT.id adalah gateway terpilih.
- QRIS dan Virtual Account sesuai kanal yang aktif pada akun merchant.
- E-wallet dipenuhi melalui QRIS; direct e-wallet tidak boleh dijanjikan sebelum merchant mengonfirmasi kanal tersebut.
- Transfer manual tetap ada.
- Endpoint, field, signature, status, dan callback wajib mengikuti dokumentasi merchant DOIT.id; jangan dikarang.
- Tangani pending, success, failed, expired, cancelled, webhook duplikat, dan webhook terlambat.

## 10. Pengiriman
Paket 2 mencakup kalkulasi ongkir hingga kecamatan sesuai provider yang disepakati. Daftar kurir final, provider/aggregator, origin pusat, dan kredensial masih perlu dipastikan. Admin memasukkan resi. Jangan mengklaim tracking otomatis.

## 11. Kriteria penerimaan
- Pelanggan dapat mencari produk, memilih varian, memasukkan ke keranjang, dan checkout.
- Server memvalidasi ulang harga dan stok.
- Pembayaran otomatis hanya berubah paid setelah webhook terverifikasi.
- Transfer manual memerlukan approval admin.
- Admin dapat mengelola katalog, stok global, order, resi, banner, voucher, ulasan, cabang, dan laporan.
- Informasi dua cabang benar.
- Tidak ada stok/admin terpisah per cabang atau fitur Paket 3 yang aktif.

## 12. Konfirmasi terbuka
- Daftar bank VA aktif di akun DOIT.id.
- Status aktivasi live merchant dan kredensial.
- Provider ongkir, daftar kurir final, origin pusat.
- Masa berlaku pembayaran dan kebijakan order expired.
- Reservasi stok dan release.
- Refund, retur, pembatalan.
- Alamat, koordinat, jam operasional, kontak resmi cabang.
- Local Delivery 10 km dan login pelanggan hanya dapat ditambahkan melalui persetujuan scope.
