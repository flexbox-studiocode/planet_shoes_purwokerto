# User Flow — Planet Shoes Purwokerto

## 1. Prinsip
Pelanggan menggunakan storefront tanpa akun pada baseline Paket 2. Pemilih cabang adalah preferensi informasi, bukan pemilih gudang. Semua stok bersifat global.

## 2. Alur utama
```mermaid
flowchart TD
 A[Beranda] --> B[Katalog / Pencarian]
 B --> C[Detail produk]
 C --> D{Varian dan stok tersedia?}
 D -- Tidak --> C
 D -- Ya --> E[Tambah ke keranjang]
 E --> F[Keranjang]
 F --> G[Checkout guest]
 G --> H[Isi penerima dan alamat]
 H --> I[Hitung ongkir]
 I --> J[Review total]
 J --> K[Buat order]
 K --> L{Metode pembayaran}
 L --> M[DOIT.id: QRIS / VA]
 L --> N[Transfer manual + bukti]
 M --> O[Webhook terverifikasi]
 N --> P[Menunggu verifikasi admin]
 O --> Q[Pesanan diproses]
 P --> Q
 Q --> R[Admin input resi]
 R --> S[Pelanggan melihat status/resi]
```

## 3. Beranda dan cabang
Pengunjung melihat banner, kategori, produk, promosi, dan informasi Purwokerto/Purbalingga. Dapat membuka Maps dan WhatsApp. Pemilihan cabang tidak memengaruhi stok, harga, order, atau origin pengiriman.

## 4. Katalog dan detail
Katalog menampilkan produk aktif dengan pagination. Pencarian/filter berjalan berdasarkan data server. Detail menampilkan foto, deskripsi, harga, dan varian. Ketersediaan dihitung dari stok global. Varian tidak aktif atau stok tidak cukup tidak dapat dipesan.

## 5. Keranjang
Pelanggan dapat mengubah jumlah atau menghapus item. Subtotal di keranjang bersifat indikatif. Saat checkout server memvalidasi ulang harga, produk, varian, voucher, dan stok.

## 6. Checkout guest
Data minimum: nama penerima, nomor telepon, alamat, wilayah administratif yang diperlukan provider ongkir, kode pos bila diperlukan, dan catatan opsional. Tidak meminta pembuatan akun pelanggan pada baseline.

## 7. Ongkir
Backend meminta tarif dari provider yang telah disetujui menggunakan satu origin pusat. Pelanggan memilih layanan. Simpan snapshot layanan dan tarif. Jika provider gagal, tampilkan error; jangan membuat ongkir fiktif atau mengasumsikan tarif. Provider, kurir, origin, dan fallback masih perlu dikonfirmasi.

## 8. Review dan order
Sebelum submit tampilkan item/varian, jumlah, subtotal, voucher, alamat, layanan, ongkir, dan total. Server menghitung ulang semuanya dan membuat nomor order unik. Data penting item/harga disimpan sebagai snapshot.

## 9. Pembayaran DOIT.id
Pelanggan memilih QRIS atau VA yang tersedia. Backend membuat transaksi ke DOIT.id dan menampilkan instruksi. Webhook terverifikasi memperbarui status. Halaman status membaca status server. E-wallet dipenuhi melalui QRIS; direct channel tidak ditampilkan sebelum merchant mengonfirmasi ketersediaannya.

## 10. Transfer manual
Pelanggan memilih transfer manual, melihat rekening resmi, melakukan transfer, lalu mengunggah bukti. Status menunggu verifikasi sampai admin mencocokkan bukti dan nominal. Admin menyetujui atau menolak dengan alasan.

## 11. Status order
Pelanggan perlu akses aman untuk melihat order tanpa akun, misalnya token akses acak yang kuat. Jangan gunakan nomor order berurutan sebagai satu-satunya autentikasi. Nomor resi ditampilkan setelah admin memasukkannya. Tidak ada tracking otomatis.

## 12. Ulasan
Rating bintang dan komentar termasuk Paket 2. Ketentuan apakah ulasan hanya untuk pembeli terverifikasi dan kebijakan moderasi perlu dikonfirmasi. Foto ulasan tidak termasuk.

## 13. Kondisi tepi
Tangani produk nonaktif di cart, harga berubah, stok habis saat checkout, voucher invalid/expired, ongkir gagal, DOIT timeout, webhook terlambat/duplikat, pembayaran expired, bukti transfer tidak valid, serta token status order tidak valid.
