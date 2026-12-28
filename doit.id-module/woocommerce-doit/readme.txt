=== doit.id untuk WooCommerce ===
Contributors: doitid
Tags: payment gateway, qris, virtual account, indonesia
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Terima QRIS, Virtual Account, dan transfer bank di toko WooCommerce Anda lewat doit.id.

== Description ==

Pelanggan memilih doit.id di checkout, diarahkan ke halaman bayar doit.id (QRIS, Virtual Account 8 bank, atau transfer bank), dan pesanan otomatis berubah menjadi "Processing" begitu pembayaran masuk, lewat webhook yang ditandatangani. Tidak ada data kartu atau rekening yang lewat toko Anda.

Panduan lengkap: https://doit.id/docs/#woocommerce

== Installation ==

1. Plugin > Tambah Baru > Unggah Plugin > pilih doit-woocommerce.zip > Aktifkan.
2. WooCommerce > Pengaturan > Pembayaran > doit.id: isi API key dan signing secret (portal doit.id, menu Developer). Mulai dengan mode test.
3. Salin "Webhook URL" yang tampil di halaman pengaturan itu ke webhook URL aplikasi Anda di portal doit.id.
4. Mata uang toko harus IDR.
5. Uji: buat pesanan di mode test, lalu tekan "Simulasikan lunas" di portal; pesanan berubah menjadi Processing.

== Changelog ==

= 1.0.0 =
* Rilis pertama: gateway klasik dan Checkout Blocks, webhook payment.paid/payment.expired, pengecekan status di halaman terima kasih, HPOS.
