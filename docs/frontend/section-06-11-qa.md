# Fase 3 — Section 06–11 storefront mobile

Tindak lanjut sembilan referensi variasi frontend mobile tercatat pada [laporan Tahap 4](phase-04-qa.md).

Basis: `origin/main` pada `c17333d`, setelah integrasi PR #25 dan #26.

## Inventaris desain

Seluruh 65 frame mobile berukuran 390px dibaca satu per satu melalui metadata, design context, dan screenshot Figma MCP pada file Planet Shoes. Referensi desain:

- [06 · Mobile — Alur utama](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-11938&m=dev), 20 frame.
- [07 · Mobile — Katalog dan panel filter](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15058&m=dev), delapan frame.
- [08 · Mobile — Akun dan layanan](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15975&m=dev), 20 frame.
- [09 · Mobile — Kondisi khusus](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18448&m=dev), enam frame.
- [10 · Mobile — Menu ID dan EN](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19017&m=dev), enam frame.
- [11 · Mobile — Alternatif akun dan layanan](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19286&m=dev), lima frame.

## Implementasi frontend

- Header mobile, ikon Figma, footer dua kolom, navigasi bawah, panel menu samping ID/EN, panel filter 326px, kategori grid dan layout produk/keranjang/pembayaran diselaraskan dengan struktur mobile. Panel menggunakan dialog native, dapat ditutup dengan Escape dan mengembalikan fokus. Filter yang sama dipakai di desktop.
- Layout home utama dan alternatif menggunakan route yang sama, dengan parameter `tampilan=ringkas`. Kedua versi tetap menggunakan data katalog nyata dan koleksi existing.
- Layout akun mobile menjadi vertikal dengan panel bantuan sesudah konten. Form alamat, pesanan, profil, autentikasi, event, brand dan pengaduan memakai fitur existing.
- State pembayaran terverifikasi dapat membuka rincian tracking meskipun resi belum tercatat. Tampilan menggunakan payment status, histori pesanan, item, dan data shipment Laravel yang tersedia.
- Desktop tetap memakai struktur Section 01–04 yang sudah disetujui; layout checkout satu kolom pada tablet sempit mencegah overflow. Section 11 memuat referensi alternatif yang bertentangan dengan komposisi Section 08/10. Route akun dan layanan menggunakan layout bersama; leaf alternatif yang berbeda ditandai BLOCKED.
- Jumlah produk, teks operasional, data produk, foto, ketersediaan, dan pilihan kurir mengikuti data aktual. Gambar produk tanpa media tetap kosong sesuai kontrak. Penyesuaian visual tidak mencakup perubahan model, migrasi, controller, service, atau aturan bisnis.

## Matriks cakupan

PASS berarti struktur frontend dan interaksi yang tersedia memiliki hasil QA lokal yang berhasil. BLOCKED berarti fitur/varian yang diminta masih memiliki perbedaan desain, keterbatasan bisnis, data, atau integrasi. Bukti screenshot menggunakan fixture isolated sehingga detail produk, alamat, jumlah produk dan panjang konten berbeda dari mockup. Perbandingan visual dilakukan terhadap struktur, spacing, ikon dan state; fidelitas pixel-perfect seluruh halaman dan validasi provider produksi belum terpenuhi.

| Section | Node Figma | Referensi | Route/presentasi | Hasil | Bukti 390px | Hasil verifikasi dan sisa gap |
| --- | --- | --- | --- | --- | --- | --- |
| 06 | [25:11940](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-11940&m=dev) | 30 — Home · Indonesia · Mobile | `/` | PASS lokal | [Screenshot](section-06-11-qa/home-30-390.jpg) | Hero/favorite branch, category grid, header/footer/nav; banner asli dan data aktual. |
| 06 | [25:12346](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-12346&m=dev) | 31 — Katalog semua produk · Mobile | `/katalog` | PASS lokal | [Screenshot](section-06-11-qa/catalog-31-390.jpg) | Grid dua kolom, filter, sort, judul dan hitungan produk aktual. |
| 06 | [25:12594](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-12594&m=dev) | 32 — Detail produk & ukuran · Mobile | `/produk/{slug}` | BLOCKED | [Screenshot](section-06-11-qa/product-32-04-390.jpg) | Pilihan ukuran, galeri, dialog dan harga lulus; perbandingan tombol/tautan brand eksternal dan gambar khusus membutuhkan data/kontrak produk yang sesuai. |
| 06 | [25:12739](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-12739&m=dev) | 33 — Keranjang berisi · Mobile | `/keranjang` | PASS lokal | [Screenshot](section-06-11-qa/cart-33-05-390.jpg) | Tambah, ubah jumlah, refresh; harga dan stok dari database. |
| 06 | [25:12854](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-12854&m=dev) | 35 — Checkout · metode pembayaran · Mobile | `/pesanan/{token}` | BLOCKED | [Screenshot](section-06-11-qa/payment-35-08-390.jpg) | Pemilihan metode mock lulus; metode dan provider produksi belum terverifikasi. |
| 06 | [25:12984](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-12984&m=dev) | 01 — Home · sesuai dokumen · Mobile | `/?tampilan=ringkas` | PASS lokal | [Screenshot](section-06-11-qa/home-01-compact-390.jpg) | Layout alternatif mobile, carousel, koleksi nyata, navigasi kembali. |
| 06 | [25:13333](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-13333&m=dev) | 04 — Produk · stok & beli sekarang · Mobile | `/produk/{slug}` | PASS lokal | [Screenshot](section-06-11-qa/product-32-04-390.jpg) | Status varian tersedia, CTA dan alur tambah keranjang; harga/stok aktual. |
| 06 | [25:13478](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-13478&m=dev) | 05 — Keranjang · login wajib · Mobile | `/keranjang` | BLOCKED | [Screenshot](section-06-11-qa/cart-33-05-390.jpg) | Desain mewajibkan login; guest checkout pada kontrak saat ini dipertahankan. Tautan masuk tersedia. |
| 06 | [25:13592](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-13592&m=dev) | 07 — Checkout · pelanggan masuk · Mobile | `/checkout` | BLOCKED | [Screenshot](section-06-11-qa/checkout-07-signed-in-390.jpg) | Form pelanggan masuk, wilayah, layanan mock; ongkir provider produksi belum diuji. |
| 06 | [25:13770](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-13770&m=dev) | 09 — Menunggu verifikasi pembayaran · Mobile | `/pesanan/{token}` | BLOCKED | [Screenshot](section-06-11-qa/payment-09-pending-390.jpg) | Order mock benar-benar pending; verifikasi notifikasi provider produksi belum tersedia. |
| 06 | [25:13863](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-13863&m=dev) | 10 — Pembayaran terverifikasi · Mobile | `/pesanan/{token}` | BLOCKED | [Screenshot](section-06-11-qa/payment-10-no-resi-390.jpg) | Status paid dari fixture order; verifikasi pembayaran provider produksi belum diuji. |
| 06 | [25:13956](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-13956&m=dev) | 10 — Pembayaran berhasil · Mobile | `/pesanan/{token}` | BLOCKED | [Screenshot](section-06-11-qa/payment-10-tracked-390.jpg) | Sukses pembayaran dari fixture, detail/tracking; transaksi produksi tidak diuji. |
| 06 | [25:14058](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14058&m=dev) | 13 — Validasi · stok berubah · Mobile | `/keranjang` | PASS lokal | [Screenshot](section-06-11-qa/cart-13-stock-changed-390.jpg) | Stok fixture diubah ke nol, checkout terblokir, item dihapus, stok dipulihkan. |
| 06 | [25:14164](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14164&m=dev) | Tracking pesanan · Mobile | `/pesanan/{token}?lacak=1` | BLOCKED | [Screenshot](section-06-11-qa/tracking-with-resi-390.jpg) | Resi, histori dan produk nyata; peta perjalanan serta ETA provider tidak tersedia. |
| 06 | [25:14334](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14334&m=dev) | 27 — Pencarian tanpa hasil · Mobile | `/katalog?q=...` | PASS lokal | [Screenshot](section-06-11-qa/search-27-empty-390.jpg) | Empty state, reset dan navigasi katalog. |
| 06 | [25:14417](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14417&m=dev) | 28 — Keranjang kosong · Mobile | `/keranjang` | PASS lokal | [Screenshot](section-06-11-qa/cart-28-empty-390.jpg) | Keranjang kosong server, CTA katalog. |
| 06 | [25:14492](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14492&m=dev) | 26 — Pencarian produk · Mobile | `/katalog?q=...` | BLOCKED | [Screenshot](section-06-11-qa/search-26-390.jpg) | Hasil, sort dan pencarian aktual; favorit/wishlist belum memiliki kontrak. |
| 06 | [25:14585](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14585&m=dev) | 25 — Panduan ukuran · Mobile | `/panduan-ukuran` | PASS lokal | [Screenshot](section-06-11-qa/size-25-390.jpg) | Dialog ukuran, tabel referensi, kembali ke produk; ukuran tiap model mengikuti data varian. |
| 06 | [25:14728](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14728&m=dev) | 34 — Checkout · pengiriman · Mobile | `/checkout` | BLOCKED | [Screenshot](section-06-11-qa/checkout-34-guest-390.jpg) | Alamat, pilihan ongkir dan checkout guest dengan provider mock; produksi belum terverifikasi. |
| 06 | [25:14929](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-14929&m=dev) | 08 — Pembayaran langsung di website · Mobile | `/pesanan/{token}` | BLOCKED | [Screenshot](section-06-11-qa/payment-35-08-390.jpg) | Shared pemilihan pembayaran dan status asli; provider produksi belum terverifikasi. |
| 07 | [25:15059](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15059&m=dev) | Kategori Lifestyle · Mobile | `/katalog?category=Lifestyle` | PASS lokal | [Screenshot](section-06-11-qa/07-category-lifestyle-390.jpg) | Filter kategori berdasarkan data; empty state apabila kategori kosong. |
| 07 | [25:15197](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15197&m=dev) | Kategori Running · Mobile | `/katalog?category=Running` | PASS lokal | [Screenshot](section-06-11-qa/07-category-running-390.jpg) | Kategori, hitungan, urutkan dan produk data aktual. |
| 07 | [25:15366](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15366&m=dev) | Kategori Aksesoris · Mobile | `/katalog?category=Aksesoris` | PASS lokal | [Screenshot](section-06-11-qa/07-category-accessories-390.jpg) | Kategori dan data produk aktual. |
| 07 | [25:15507](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15507&m=dev) | Brand Adidas · Mobile | `/brand?brand=Adidas` | PASS lokal | [Screenshot](section-06-11-qa/07-brand-390.jpg) | Hero brand, logo aset Figma, tab dan sort koleksi aktual. |
| 07 | [25:15696](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15696&m=dev) | Panel filter · Lifestyle | `/katalog?category=Lifestyle` | PASS lokal | [Screenshot](section-06-11-qa/07-filter-lifestyle-390.jpg) | Panel 326px, kategori terpilih, filter dan tutup. |
| 07 | [25:15765](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15765&m=dev) | Panel filter · Running | `/katalog?category=Running` | PASS lokal | [Screenshot](section-06-11-qa/07-filter-running-390.jpg) | Panel sama, kategori terpilih. |
| 07 | [25:15835](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15835&m=dev) | Panel filter · Aksesoris | `/katalog?category=Aksesoris` | PASS lokal | [Screenshot](section-06-11-qa/07-filter-accessories-390.jpg) | Panel sama, kategori terpilih. |
| 07 | [25:15905](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15905&m=dev) | Panel filter · Semua produk | `/katalog` | PASS lokal | [Screenshot](section-06-11-qa/07-filter-all-390.jpg) | Semua filter nyata, bukan data produk mock dari Figma. |
| 08 | [25:15976](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-15976&m=dev) | 36 — Masuk akun · Mobile | `/masuk` | PASS lokal | [Screenshot](section-06-11-qa/08-login-390.jpg) | Form masuk, reset, autentikasi fixture. |
| 08 | [25:16069](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-16069&m=dev) | 37 — Akun · pesanan saya · Mobile | `/akun#pesanan` | PASS lokal | [Screenshot](section-06-11-qa/08-account-orders-390.jpg) | Order milik pelanggan fixture, filter status/pencarian. |
| 08 | [25:16244](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-16244&m=dev) | 38 — Profil toko · Mobile | `/tentang` | BLOCKED | [Screenshot](section-06-11-qa/08-profile-store-390.jpg) | Profil resmi Section 01 dipertahankan; komposisi/literal konten profil alternatif Figma berbeda. |
| 08 | [25:16349](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-16349&m=dev) | 39 — Daftar event · Mobile | `/kegiatan` | PASS lokal | [Screenshot](section-06-11-qa/08-events-390.jpg) | Kartu event dan detail data yang tersedia. |
| 08 | [25:16457](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-16457&m=dev) | 40 — Form pengaduan · Mobile | `/pengaduan` | BLOCKED | [Screenshot](section-06-11-qa/08-complaint-form-390.jpg) | Validasi draf dan tautan WhatsApp lulus; unggah/status tiket server belum tersedia. |
| 08 | [25:16569](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-16569&m=dev) | Akun — Profil saya · Mobile | `/akun#profil` | PASS lokal | [Screenshot](section-06-11-qa/08-account-profile-390.jpg) | Identitas pelanggan fixture dan navigasi akun; pengujian regresi Phase 2 mengubah profil. |
| 08 | [25:16718](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-16718&m=dev) | Akun — Alamat tersimpan · Mobile | `/akun#alamat` | PASS lokal | [Screenshot](section-06-11-qa/08-account-address-saved-390.jpg) | CRUD alamat, hierarki wilayah, refresh membuktikan persistensi DB QA. |
| 08 | [25:16885](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-16885&m=dev) | Akun — Member saya · Mobile | `/akun#member` | BLOCKED | [Screenshot](section-06-11-qa/08-member-390.jpg) | Info keanggotaan tersedia; aturan benefit, aktivitas & diskon lengkap belum tersedia. |
| 08 | [25:17054](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17054&m=dev) | Akun — Detail hadiah member · Mobile | `/akun#hadiah` | BLOCKED | [Screenshot](section-06-11-qa/08-member-gift-390.jpg) | Info hadiah dapat dibuka; stok/hak alokasi/kode pengambilan belum tersedia. |
| 08 | [25:17215](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17215&m=dev) | Akun — Pengaduan saya · Mobile | `/akun#pengaduan` | BLOCKED | [Screenshot](section-06-11-qa/08-account-complaints-390.jpg) | Draf dan modal lokal; tiket, unggah, balasan server belum tersedia. |
| 08 | [25:17365](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17365&m=dev) | Akun — Pengaturan akun · Mobile | `/akun#pengaturan` | BLOCKED | [Screenshot](section-06-11-qa/08-account-settings-390.jpg) | Preferensi lokal bertahan setelah refresh; layanan notifikasi server belum tersedia. |
| 08 | [25:17531](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17531&m=dev) | Akun — Keluar akun · Mobile | `/akun#keluar` | PASS lokal | [Screenshot](section-06-11-qa/08-account-logout-390.jpg) | Dialog/konfirmasi logout customer dan redirect. |
| 08 | [25:17654](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17654&m=dev) | 12 — Daftar akun · Mobile | `/daftar` | PASS lokal | [Screenshot](section-06-11-qa/08-register-390.jpg) | Form responsif, akses dari autentikasi; validasi dan persistensi register dicakup Laravel feature test. |
| 08 | [25:17748](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17748&m=dev) | 13 — Lupa kata sandi · Mobile | `/akun/lupa-kata-sandi` | PASS lokal | [Screenshot](section-06-11-qa/08-forgot-390.jpg) | Form reset nyata, submit dan konfirmasi lokal (mail array). |
| 08 | [25:17833](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17833&m=dev) | 14 — Tautan reset dikirim · Mobile | `/akun/lupa-kata-sandi` | BLOCKED | [Screenshot](section-06-11-qa/08-reset-confirmation-390.jpg) | Konfirmasi reset browser; pengantaran email produksi belum diverifikasi. |
| 08 | [25:17909](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-17909&m=dev) | 17 — Detail & status pesanan · Mobile | `/pesanan/{token}?detail=1` | PASS lokal | [Screenshot](section-06-11-qa/08-order-detail-390.jpg) | Data order, item, harga, riwayat fixture. |
| 08 | [25:18028](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18028&m=dev) | 18 — Akun · alamat tersimpan · Mobile | `/akun#alamat` | BLOCKED | [Screenshot](section-06-11-qa/08-account-address-saved-390.jpg) | CRUD telah lulus; alternatif ini berbeda dari layout akun bersama dan form wilayah wajib saat ini. |
| 08 | [25:18134](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18134&m=dev) | 22 — Detail event · Mobile | `/kegiatan/{slug}` | BLOCKED | [Screenshot](section-06-11-qa/08-event-detail-390.jpg) | Detail event tersedia; pendaftaran event/aturan izin belum diverifikasi. |
| 08 | [25:18245](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18245&m=dev) | 24 — Status pengaduan · Mobile | `/pengaduan (draf)` | BLOCKED | [Screenshot](section-06-11-qa/08-complaint-status-390.jpg) | Ringkasan draf dan edit lulus; status dari admin belum tersedia. |
| 08 | [25:18339](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18339&m=dev) | 15 — Pengaduan & kontak resmi · Mobile | `/pengaduan` | BLOCKED | [Screenshot](section-06-11-qa/08-complaint-form-390.jpg) | Saluran WhatsApp nyata; fitur tiket/unggah belum tersedia. |
| 09 | [25:18450](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18450&m=dev) | 16 — Profil toko · data Instagram · Mobile | `/tentang` | BLOCKED | [Screenshot](section-06-11-qa/09-profile-instagram-390.jpg) | Konten profil resmi yang sudah disetujui; alternatif komposisi Figma berbeda. |
| 09 | [25:18562](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18562&m=dev) | 17 — Kontak & WhatsApp resmi · Mobile | `/kontak` | PASS lokal | [Screenshot](section-06-11-qa/09-contact-390.jpg) | Kontak resmi dan tautan WhatsApp; pesan eksternal tidak dikirim saat QA. |
| 09 | [25:18655](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18655&m=dev) | 18 — Login sebelum checkout · Mobile | `/checkout/masuk` | PASS lokal | [Screenshot](section-06-11-qa/09-checkout-login-390.jpg) | Masuk opsional sebelum checkout, redirect intended; guest tetap diizinkan. |
| 09 | [25:18748](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18748&m=dev) | 19 — Pembayaran gagal · Mobile | `/pesanan/{token}` | BLOCKED | [Screenshot](section-06-11-qa/09-payment-failed-390.jpg) | State gagal fixture aktual, provider/retry pembayaran produksi belum terverifikasi. |
| 09 | [25:18832](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18832&m=dev) | 20 — Pembayaran kedaluwarsa · Mobile | `/pesanan/{token}` | BLOCKED | [Screenshot](section-06-11-qa/09-payment-expired-390.jpg) | State kedaluwarsa fixture aktual; integrasi provider belum terverifikasi. |
| 09 | [25:18917](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-18917&m=dev) | 21 — Lacak pengiriman · Mobile | `/pesanan/{token}?lacak=1` | BLOCKED | [Screenshot](section-06-11-qa/09-shipping-tracking-390.jpg) | Status/resi/histori tersedia; data live kurir, ETA atau peta belum tersedia. |
| 10 | [25:19018](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19018&m=dev) | ID · Menu samping | `Shared dialog` | PASS lokal | [Screenshot](section-06-11-qa/10-id-menu-390.jpg) | Menu ID, buka/tutup, fokus, pilihan bahasa. |
| 10 | [25:19058](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19058&m=dev) | ID · Menu samping — Kategori | `Shared dialog + Kategori` | PASS lokal | [Screenshot](section-06-11-qa/10-id-categories-390.jpg) | Ekspansi kategori, navigasi aktual, collapse grup. |
| 10 | [25:19107](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19107&m=dev) | ID · Menu samping — Cabang | `Shared dialog + Cabang` | PASS lokal | [Screenshot](section-06-11-qa/10-id-branches-390.jpg) | Ekspansi cabang, tautan aktual/ubah preferensi. |
| 10 | [25:19152](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19152&m=dev) | EN · Menu samping | `Shared dialog + EN` | PASS lokal | [Screenshot](section-06-11-qa/10-en-menu-390.jpg) | Switch EN, label dan state menu. |
| 10 | [25:19192](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19192&m=dev) | EN · Menu samping — Categories | `Shared dialog + Categories` | PASS lokal | [Screenshot](section-06-11-qa/10-en-categories-390.jpg) | Label All Products dan menu Categories. |
| 10 | [25:19241](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19241&m=dev) | EN · Menu samping — Branches | `Shared dialog + Branches` | PASS lokal | [Screenshot](section-06-11-qa/10-en-branches-390.jpg) | Label Branches, daftar cabang dan tautan. |
| 11 | [25:19288](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19288&m=dev) | 36 — Masuk akun · Mobile | `/masuk` | BLOCKED | [Screenshot](section-06-11-qa/08-login-390.jpg) | Desain alternatif form-first/header berbeda; layout utama Section 08/10 dipertahankan. |
| 11 | [25:19375](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19375&m=dev) | 37 — Akun · pesanan saya · Mobile | `/akun#pesanan` | BLOCKED | [Screenshot](section-06-11-qa/08-account-orders-390.jpg) | Varian tanpa navigasi akun berbeda dari layout akun bersama Section 08. |
| 11 | [25:19476](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19476&m=dev) | 38 — Profil toko · Mobile | `/tentang` | BLOCKED | [Screenshot](section-06-11-qa/08-profile-store-390.jpg) | Konten profil dan header alternatif berbeda; memakai layout utama. |
| 11 | [25:19576](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19576&m=dev) | 39 — Daftar event · Mobile | `/kegiatan` | BLOCKED | [Screenshot](section-06-11-qa/08-events-390.jpg) | Varian header alternatif dibanding Section 10; fungsi event memakai route yang sama. |
| 11 | [25:19676](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-19676&m=dev) | 40 — Form pengaduan · Mobile | `/pengaduan` | BLOCKED | [Screenshot](section-06-11-qa/08-complaint-form-390.jpg) | Varian header berbeda; draf/WhatsApp berlaku; tiket belum tersedia. |

Total 65/65 referensi terpetakan; 34 PASS lokal, 31 BLOCKED, nol FAIL pada lingkup pengujian yang selesai, dan nol frame tanpa referensi. Verdict keseluruhan CONDITIONAL PASS untuk frontend lokal.

## Bukti QA

| Suite | Lingkup viewport | Hasil | Bukti |
| --- | --- | --- | --- |
| Core Chromium | 320, 360, 390, 430, 768, 1024, 1200, 1280, 1440, 1920 | 190 pemeriksaan layout/state; 8 grup interaksi | [JSON](section-06-11-qa/core-chromium.json) |
| Core Firefox | 390, 768, 1200 | 54 pemeriksaan; 7 grup | [JSON](section-06-11-qa/core-firefox.json) |
| Core WebKit | 390, 768, 1200 | 54 pemeriksaan; 7 grup | [JSON](section-06-11-qa/core-webkit.json) |
| Services Chromium | 10 lebar yang sama; panel 390px | 302 pemeriksaan; 5 grup | [JSON](section-06-11-qa/services-chromium.json) |
| Services Firefox | 390, 768, 1200; panel 390px | 99 pemeriksaan; 5 grup | [JSON](section-06-11-qa/services-firefox.json) |
| Services WebKit | 390, 768, 1200; panel 390px | 99 pemeriksaan; 5 grup | [JSON](section-06-11-qa/services-webkit.json) |
| Regresi Section 01 | 390 dan 1200 | 44 pemeriksaan browser | [JSON](section-06-11-qa/regression-section01.json) |
| Regresi Section 02–04 | 390 dan 1200 | 53 pemeriksaan; 7 grup interaksi | [JSON](section-06-11-qa/regression-section02-04.json) |
| Frontend | npm test | 74/74 lulus | Node test runner |
| Laravel | PHPUnit | 89/89 lulus, 542345 assertions | Isolated QA database |
| Production build | npm run build | Lulus | Vite |
| Preview/static | npm run build:vercel, npm run test:vercel, npm run test:smoke | Build lulus; 2/2 test lulus | Prerender dan Node test runner |

Pemeriksaan browser core dan services mencapai total 798 pemeriksaan layout/state, di luar regresi 97 pemeriksaan Section 01 dan 02–04. Pengujian menggunakan pointer asli Playwright, viewport resize, seleksi native, keyboard Escape, submit form, reload, dan validasi hasil. Screenshot penuh diambil pada 390px; dialog diambil pada tinggi 844px. Uji final tambahan memastikan aset centang filter dapat didekode, label EN All Products/Branches muncul, dan Escape menutup drawer pada ketiga engine. Empat screenshot panel filter utama diambil kembali setelah koreksi aset; screenshot lain merekam pengujian suite yang dilaksanakan sebelumnya.

Perbandingan sebelum dan sesudah:

| Halaman | Sebelum | Sesudah |
| --- | --- | --- |
| Home | [Sebelum](section-06-11-qa/before/home.jpg) | [Sesudah](section-06-11-qa/home-30-390.jpg) |
| Katalog | [Sebelum](section-06-11-qa/before/catalog.jpg) | [Sesudah](section-06-11-qa/catalog-31-390.jpg) |
| Produk | [Sebelum](section-06-11-qa/before/product.jpg) | [Sesudah](section-06-11-qa/product-32-04-390.jpg) |
| Pencarian | [Sebelum](section-06-11-qa/before/search.jpg) | [Sesudah](section-06-11-qa/search-26-390.jpg) |
| Empty search | [Sebelum](section-06-11-qa/before/search-empty.jpg) | [Sesudah](section-06-11-qa/search-27-empty-390.jpg) |
| Keranjang kosong | [Sebelum](section-06-11-qa/before/cart-empty.jpg) | [Sesudah](section-06-11-qa/cart-28-empty-390.jpg) |
| Panduan ukuran | [Sebelum](section-06-11-qa/before/size.jpg) | [Sesudah](section-06-11-qa/size-25-390.jpg) |
| Pembayaran | [Sebelum](section-06-11-qa/before/paid.jpg) | [Sesudah](section-06-11-qa/payment-10-tracked-390.jpg) |
| Tracking | [Sebelum](section-06-11-qa/before/tracking.jpg) | [Sesudah](section-06-11-qa/tracking-with-resi-390.jpg) |

### Temuan dan koreksi

- P1 — Sidebar filter mobile lama tertutup dalam layout katalog. Form existing dipindah ke dialog native pada breakpoint 760px, lalu kembali ke kolom desktop saat resize. Filter, chip, sort, dan dismissal diuji ulang.
- P2 — Ikon header mobile tersembunyi karena aturan visibility aset global; ikon Figma disediakan dengan state loaded. Delapan ikon dan geometri header kembali diverifikasi.
- P2 — Hero awal di mobile berubah ke slide yang salah karena inisialisasi ulang memilih indeks nol; sinkronisasi layout dan slide diperbaiki.
- P2 — Checkout pada Firefox 768px overflow 2px; breakpoint workspace checkout disesuaikan. Retest Firefox dan WebKit lulus.
- P2 — Status tracking tanpa resi memiliki CTA yang tidak tersedia; penyajian riwayat pesanan dibuka dengan status paid yang sah; status shipment belum tercatat ditampilkan apa adanya.
- P2 — Aset centang filter awal tidak terbaca dalam visual. Path aset mengikuti konvensi import Vite dan preview; pengujian decode dan screenshot ulang lulus.
- P2 — Terjemahan global sempat mengubah kapitalisasi desktop. Label All Products dan Branches dicakup khusus menu mobile; 74 frontend tests lulus.
- QA retry — Login sebelum checkout memiliki redirect intended. Test menyesuaikan ekspektasi sesuai kontrak Laravel. Satu run WebKit juga mendeteksi race viewport dan module loading ketika build bersamaan. Retest tanpa rebuild di tengah run dan dengan menunggu elemen setelah resize lulus.

## Database dan batasan produksi

Aplikasi QA berjalan pada Laravel lokal dengan database `planet_shoes_browser_qa` di MySQL localhost port 33316; PHPUnit menggunakan `planet_shoes_testing` pada instance tersebut. Fixture stock-change hanya melakukan perubahan pada SKU QA dan dipulihkan setelah uji. CRUD alamat diuji melalui browser terhadap endpoint Laravel, termasuk reload, edit, dan hapus. User, order, produk, dan pembayaran fixture yang dipakai bukan data pelanggan produksi. Tidak ada transaksi pembayaran, permintaan pengiriman, komunikasi WhatsApp atau email aktual selama QA; email reset memakai mailer array.

Blocker belum selesai: provider pembayaran/ongkos kirim produksi, peta/ETA live, wishlist, alokasi hadiah dan aturan benefit member, status tiket/pengunggahan lampiran/pesan admin, preferensi notifikasi persisten di server, pendaftaran event, dan konflik variasi desain profil/login/akun. Retensi guest checkout merupakan aturan yang sudah berjalan dan memerlukan keputusan tim jika ingin diubah menjadi login wajib.

Pengujian ini mencakup browser desktop dengan emulasi viewport mobile dan ketiga engine; perangkat fisik, pengukuran pixel-diff otomatis berdasarkan mockup, dan transaksi provider produksi belum diuji.
