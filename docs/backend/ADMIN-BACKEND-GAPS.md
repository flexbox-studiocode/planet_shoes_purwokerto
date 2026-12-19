# Backend yang belum tersedia — Planet Shoes Admin

Tanggal audit: 19 Desember 2026 (main cfa8670)
Cakupan: 31 frame Figma Admin dan Tablet, section 25:7018.

Catatan ini dibuat berdasarkan migration, model, service, route, dan controller Laravel pada branch admin. Nama tabel baru yang disebutkan adalah usulan kontrak data, belum merupakan skema yang diterapkan.

## Daftar kebutuhan backend

| No | Modul | Frame | Status | Backend yang masih dibutuhkan |
|---|---|---|---|---|
| 1 | Akun pelanggan | 13, 14, 23 | Sebagian | Registrasi, autentikasi, profil, pemulihan password customer, guard terpisah, customers dan orders.customer_id nullable sudah tersedia. Alamat tersimpan, kebijakan verifikasi email, pengelolaan status akun oleh admin dan linkage order guest lama masih perlu keputusan/tindak lanjut. Guest checkout tetap didukung. |
| 2 | Event | 15, 16 | Belum ada | CRUD event, jadwal mulai/selesai, lokasi, terjemahan, banner, dokumentasi, status kegiatan dan publikasi ke storefront. |
| 3 | Pengaduan dan support ticket | 02, 17, 18, 25, 26 | Di luar scope tim (3127e60) | Jika kembali disetujui, diperlukan tiket terkait pelanggan/pesanan, kategori, assignment admin, status, percakapan, catatan internal, draft/pengiriman balasan, histori dan pembatasan akses. |
| 4 | Membership | 29 | Sebagian (atribut dasar) | customers sudah mempunyai membership_status, membership_starts_at, membership_ends_at dan membership_points. Pendaftaran member, ID member, pengelolaan, eligibility, benefit dan daftar admin yang terhubung masih belum ada. |
| 5 | Diskon membership | 30 | Belum ada | Konfigurasi benefit, persentase/nominal, maksimum diskon, minimum pembelian, periode, kuota global/per member, validasi checkout dan ledger penggunaan. |
| 6 | Hadiah aksesoris membership | 31 | Belum ada | Program hadiah, hubungan dengan SKU aksesoris, kuota/kelayakan, klaim per member, pengurangan stok atomik, histori dan penyerahan. |
| 7 | Inventory per cabang | 04, 08, 09 | Sebagian | Stok saat ini global per SKU. Diperlukan relasi cabang–varian, transfer cabang, batas minimum per SKU/cabang, dan penyesuaian berdasarkan cabang. |
| 8 | Reservasi inventori | 02, 08, 09, 11 | Sebagian | Stok direservasi saat checkout sesuai kebijakan yang disetujui, dilepas setelah pembayaran kedaluwarsa/pembatalan, dan dikonversi menjadi pengurangan stok saat pembayaran berhasil. |
| 9 | Katalog bilingual dan metadata brand | 04, 05, 06, 07 | Sebagian | Nama/deskripsi Indonesia–English untuk produk/kategori/brand, deskripsi dan sumber referensi brand, status publikasi yang lebih rinci sesuai desain, serta validasi asal logo. |
| 10 | Voucher lanjutan | 19, 20 | Sebagian | Maksimum diskon persentase, batas penggunaan per pelanggan, aturan stacking/eksklusivitas yang disetujui dan histori penggunaan per pelanggan. Voucher saat ini mendukung tipe persentase/nominal, minimum belanja, periode dan batas total. |
| 11 | Payment gateway DOIT.id | 12, 24 | Integrasi belum selesai | Implementasi pembuatan pembayaran QRIS/Virtual Account, verifikasi signature webhook, pemetaan status, validasi nominal, idempotensi event, rekonsiliasi provider dan pengujian sandbox. Transfer manual dan mock testing sudah ada. |
| 12 | Pengiriman otomatis | 11, 24 | Integrasi belum selesai | Provider kurir/agregator, tarif dan estimasi riil, origin yang diverifikasi, layanan kurir, tracking/nomor resi otomatis serta sinkronisasi status. Input resi manual dan shipment listing sudah tersedia dan telah diuji. |
| 13 | Pembayaran kedaluwarsa, pembatalan, refund dan retur | 11, 12, 22 | Sebagian | Kebijakan expiry/cancel/refund/return, proses pengembalian dana terotorisasi, penanganan stok, histori refund dan laporan rekonsiliasi. Transisi status pesanan dan status pembayaran tersedia. |
| 14 | CMS konten website | 21 | Sebagian | Konten hero bilingual, label CTA dinamis, footer, profil editorial, Instagram, bahasa konten, draft/publikasi yang terhubung penuh ke storefront. Banner aktif dan flag produk unggulan sudah terintegrasi. |
| 15 | Pengaturan toko | 23 | Sebagian | Penyimpanan identitas toko global, preferensi bahasa, zona waktu, opsi checkout dan pengaturan storefront/admin yang dapat diubah melalui panel. Data cabang memiliki CRUD. |
| 16 | Konfigurasi integrasi terkelola | 24 | Sebagian | Pengaturan provider dan metode pembayaran/pengiriman sesuai izin, mode sandbox/production, penyimpanan rahasia yang aman, aktivasi dan pemeriksaan koneksi resmi. Saat ini panel hanya membaca konfigurasi/status. |
| 17 | Pengelolaan role admin | 25 | Sebagian | Manajemen penugasan role admin, perubahan status/akses, audit perubahan role, dan akses pelanggan/pesanan berbasis tiket untuk Admin Layanan. Middleware per ability dan empat role sudah tersedia. |
| 18 | Pemulihan kata sandi admin | 01 | Sebagian | Alur permintaan reset, validasi token, pengiriman link melalui layanan resmi dan reset kata sandi. Login admin dan tabel token reset sudah tersedia. |
| 19 | Audit log menyeluruh | 02, 25, 26 | Sebagian | Audit trail katalog, harga, publikasi, role, konfigurasi, event, pengaduan dan membership. Log inventory, order status, dan payment notification sudah tersedia. |
| 20 | Dashboard dan laporan lanjutan | 02, 22 | Sebagian | Agregat tiket/member, metrik terkait refund/retur, rekonsiliasi provider dan laporan per cabang jika skema stok cabang sudah disetujui. Laporan transaksi lunas dan CSV dasar sudah tersedia. |

## Relasi data yang perlu dirancang

| Domain | Data yang diperlukan (usulan) | Hubungan dengan tabel yang sudah ada |
|---|---|---|
| Pelanggan | customer_addresses dan aturan linkage order guest lama | customers dan orders.customer_id nullable sudah tersedia |
| Event | events, event_media, translasi | users sebagai editor/penerbit |
| Support (jika scope tim kembali disetujui) | support_tickets, ticket_messages, ticket_history, attachments | customers, orders, users |
| Membership | members, member_benefits, member_benefit_usages | customers, orders, promotions atau aturan pricing yang disetujui |
| Aksesoris | member_reward_programs, member_reward_claims | members, product_variants, inventories, inventory_movements |
| Inventori cabang | branch inventory dan inventory reservations | branches, product_variants, inventories, inventory_movements, orders |
| Katalog/CMS | translations, website_content, store_settings | products, categories, brands, banners, branches |
| Voucher | aturan maksimum diskon, eligibility dan usage per pelanggan | promotions, promotion_usages, orders, customers |
| Refund | refunds/return records, refund events | orders, payments, inventory_movements, payment_notifications |
| Audit | activity_logs append-only | users, entitas/admin action yang terkait |

## Blocker konfigurasi dan keputusan bisnis

- DOIT.id: kredensial merchant, dokumentasi API/webhook dan akses sandbox resmi.
- Pengiriman: provider, kredensial, asal pengiriman serta daftar kurir/layanan yang diizinkan.
- Inventori: pemilik stok per cabang, aturan reservasi, transfer dan pelepasan stok.
- Pesanan/pembayaran: periode expiry, cancellation, refund, retur dan restocking.
- Cabang: alamat, kontak, jam, koordinat dan URL Maps yang dikonfirmasi pemilik.
- Membership: syarat pendaftaran, kelayakan benefit, kuota, aturan diskon gabungan dan klaim hadiah.
- Akun pelanggan: hubungan pesanan guest lama, aturan akses data pribadi dan kebijakan checkout.
- Database: konfigurasi MySQL lingkungan staging/produksi perlu diverifikasi dengan pengujian aman. QA 19 Desember menggunakan MySQL 8.4.3 terisolasi. Database bisnis planet_shoes dan staging/produksi belum tersedia pada mesin QA.

## Referensi implementasi

- [Coverage matrix 31 frame](../admin-qa/COVERAGE.md)
- [Milestone backend dan blocker yang sudah terdokumentasi](IMPLEMENTATION-PROGRESS.md)
- [Migration katalog](../../database/migrations/2026_01_01_000001_create_catalog_tables.php)
- [Migration inventori](../../database/migrations/2026_01_01_000002_create_inventory_tables.php)
- [Migration cart dan promosi](../../database/migrations/2026_01_01_000003_create_cart_and_promotion_tables.php)
- [Migration pesanan](../../database/migrations/2026_01_01_000004_create_order_tables.php)
- [Admin module controller](../../app/Http/Controllers/Admin/OperationsController.php)
- [Payment gateway](../../app/Services/Payment/DoitPaymentGateway.php)
- [Shipping adapter](../../app/Services/Shipping/ShippingService.php)

Seluruh kebutuhan di atas dicatat untuk implementasi backend lanjutan. Keputusan yang berlaku saat ini adalah mempertahankan skema database dan kontrak bisnis yang sudah ada. Perubahan skema atau aktivasi eksternal menunggu keputusan yang diperlukan.
