# Admin Flow — Planet Shoes Purwokerto

## 1. Prinsip
Satu Admin Console terpusat untuk kedua cabang. Admin mengelola katalog, stok global, order, pembayaran, promosi, ulasan, data cabang, dan laporan. Tidak ada akun admin khusus per cabang.

## 2. Alur login
```mermaid
flowchart TD
 A[Login Admin] --> B{Kredensial valid?}
 B -- Tidak --> C[Pesan error aman]
 C --> A
 B -- Ya --> D[Dashboard]
 D --> E[Produk]
 D --> F[Stok]
 D --> G[Pesanan]
 D --> H[Pembayaran]
 D --> I[Pengiriman]
 D --> J[Banner/Voucher]
 D --> K[Ulasan]
 D --> L[Cabang]
 D --> M[Laporan]
```

## 3. Dashboard
Tampilkan ringkasan penjualan, order berdasarkan status, pembayaran yang memerlukan tindakan, dan stok rendah bila ambang ditetapkan. Angka harus berasal dari query database, bukan dummy yang tampak nyata.

## 4. Katalog
Admin membuat/mengubah produk, kategori, merek bila digunakan, varian/SKU, harga, deskripsi, gambar, dan status publikasi. Produk yang telah direferensikan order historis tidak dihapus destruktif. Validasi file gambar.

## 5. Stok global
Admin melihat stok per varian dan melakukan penyesuaian dengan alasan. Catat nilai sebelum/sesudah, delta, admin, waktu, dan referensi. Perubahan dilakukan dalam transaksi. Tidak ada stok per cabang.

## 6. Pesanan
Admin mencari order, membuka detail, memeriksa pembayaran/alamat/item, memproses pesanan sesuai transisi status, dan mencatat resi setelah pengiriman ke kurir. Setiap perubahan status tercatat. Admin tidak boleh mengubah pembayaran gateway menjadi paid tanpa verifikasi.

## 7. Transfer manual
Admin membuka antrean, memeriksa bukti, nominal, waktu, dan rekening tujuan. Admin menyetujui atau menolak dengan alasan. Simpan pelaku dan waktu keputusan. File bukti hanya dapat diakses admin berwenang.

## 8. DOIT.id
Admin melihat metode, reference provider, nominal, status, waktu, dan ringkasan event aman. Status otomatis berasal dari webhook terverifikasi. Jangan menampilkan API secret atau payload sensitif. Koreksi/rekonsiliasi manual harus melalui prosedur audit.

## 9. Pengiriman
Gunakan satu origin pusat. Admin memilih/mencatat layanan dan memasukkan nomor resi. Resi ditampilkan ke pelanggan. Tracking otomatis tidak termasuk Paket 2.

## 10. Banner dan voucher
Admin membuat, mengubah, mengaktifkan, dan menonaktifkan banner. Voucher memiliki kode, tipe/nilai diskon, periode, kuota, minimum transaksi, batas penggunaan, dan status sesuai keputusan. Semua validasi voucher wajib dilakukan di server.

## 11. Ulasan
Admin melihat rating dan komentar serta memoderasi sesuai kebijakan yang ditetapkan. Foto ulasan tidak termasuk.

## 12. Informasi cabang
Kelola dua record: Purwokerto dan Purbalingga. Data dapat mencakup nama, alamat, WhatsApp, Google Maps, jam operasional, dan status tampil. Data resmi wajib diberikan klien. Ini bukan pembagian stok/order/admin.

## 13. Laporan
Pilih rentang tanggal, lihat ringkasan/detail, dan ekspor Excel. Definisi omzet, penjualan bersih, transaksi batal, refund, dan tanggal pengakuan penjualan harus disepakati agar angka tidak menyesatkan.

## 14. Hak akses minimum
| Area | Admin |
|---|---|
| Produk | Kelola |
| Stok global | Kelola |
| Order | Lihat/proses |
| Transfer manual | Verifikasi |
| Payment gateway | Lihat status |
| Resi | Input/update |
| Banner/voucher | Kelola |
| Ulasan | Moderasi sesuai kebijakan |
| Cabang | Kelola informasi |
| Laporan | Lihat/ekspor |

Gunakan session auth, hashing, rate limit login, middleware, Gate/Policy, CSRF, dan audit trail untuk tindakan kritis.
