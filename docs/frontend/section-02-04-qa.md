# Fase 2 — Section 02–04 storefront

Sumber desain: [Section 02 — Katalog dan alur belanja](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-2322&m=dev), [Section 03 — Akun pengguna](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-5634&m=dev), dan [Section 04 — Komponen dan referensi](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-6923&m=dev).

Inventaris: 27 tampilan pada Section 02, delapan pada Section 03, dan satu komponen pengurutan pada Section 04. Sebanyak 36 referensi dibaca secara individual melalui Figma MCP (design context dan screenshot). Empat frame pendukung Section 02 (25:2327, 25:2332, 25:2376, 25:2379) dan simbol kalender 25:7010 adalah logo, input, serta ikon yang digunakan sebagai referensi komponen. Tidak diperlukan route terpisah untuk state atau komponen.

Basis pengembangan: `6114d66` (rekonsiliasi Section 01 dengan `origin/main` `467036e`, PR #25). Fase ini mempertahankan business rule, service pembayaran, shipping, cart, inventory, autentikasi, dan schema database dari tim. Perubahan server terbatas pada data presentasi katalog (agregat kuantitas order dibayar yang tidak dibatalkan), pembacaan event terbit, route GET panduan ukuran/detail event, metadata SEO, serta koreksi link reset password pelanggan yang sebelumnya menghasilkan HTTP 500.

## Keputusan desain

- Katalog memakai kolom filter dan kartu tiga kolom sesuai frame desktop. Pilihan filter, jumlah produk, foto tersedia, varian, harga, diskon, dan penjualan berasal dari data aktual. Istilah kategori mengikuti kategori yang tersedia di database; filter navigasi Running/Lifestyle tetap kompatibel.
- Semua urutan Figma tersedia, termasuk Terlaris yang menggunakan agregat nyata. Brand punya katalog terpilih, tab kategori, serta pengurutan dengan direktori brand tetap dapat diakses.
- Halaman pencarian, panduan ukuran dan ringkasan status pengaduan menggunakan tampilan tersendiri pada route yang sesuai. Tabel ukuran menyebutkan bahwa konversi adalah contoh referensi. Favorit belum memiliki kontrak yang disetujui.
- Tampilan keranjang, checkout, status pembayaran, detail produk, dan halaman profil toko berbagi route dengan Section 01. Konten resmi yang sudah disetujui pada Section 01 serta navigasi Cabang, keranjang, pengelolaan akun, dan guest checkout tetap tersedia.
- Footer Section 02–04 mengikuti latar gelap polos Figma. Sejumlah tautan tambahan yang sudah berfungsi tetap ditampilkan. Foto produk aktual tanpa file tersedia tidak digantikan dengan contoh produk dari desain.
- Status pembayaran dan pelacakan berasal dari order serta riwayat yang tersedia. State tiket, kode hadiah, dan manfaat membership yang belum terverifikasi ditampilkan dengan informasi yang sesuai kondisi sistem.
- Ukuran referensi desktop Section 02 adalah 1200px dan Section 03 adalah 1280px. Komponen pengurutan diuji dalam katalog. Perbandingan screenshot manual dilakukan pada tampilan yang diuji; tidak ada pengukuran kesetaraan pixel-by-pixel. Konten data dinamis, layout adaptif, dan fitur yang dipertahankan dapat menyebabkan perbedaan visual dari contoh desain.

## Matriks cakupan

PASS lokal berarti interaksi utama yang tersedia diverifikasi pada lingkungan QA, termasuk fixture database jika berlaku. BLOCKED berarti desain mencakup integrasi atau informasi yang belum tersedia/terverifikasi. Bukti mock dan fixture tidak membuktikan kesiapan layanan produksi.

| Frame | Node | Route / state | Verifikasi dan integrasi | Status | Bukti / gap |
|---|---|---|---|---|---|
| 02.01 Katalog | 25:2383 | /katalog | Filter kategori, brand, ukuran, warna, harga, chip, reset, sort, produk database | PASS lokal | [Desktop](section-02-04-qa/02-01-catalog-1200.jpg), [mobile](section-02-04-qa/02-01-catalog-390.jpg); gambar mengikuti data |
| 02.02 Lifestyle | 25:2678 | /katalog?category=Lifestyle | Filter kategori dan empty state pada database QA | PASS lokal | [Desktop](section-02-04-qa/02-02-lifestyle-1200.jpg); tidak ada fixture koleksi Lifestyle |
| 02.03 Running | 25:2866 | /katalog?category=Running | Pemetaan kategori dan produk database | PASS lokal | [Desktop](section-02-04-qa/02-03-running-1200.jpg) |
| 02.04 Aksesoris | 25:3086 | /katalog?category=Aksesoris | Filter dan produk database | PASS lokal | [Desktop](section-02-04-qa/02-04-accessories-1200.jpg) |
| 02.05 Detail produk | 25:3278 | /produk/{slug} | Ukuran, foto, stok, harga varian, tambah keranjang, panduan ukuran | PASS lokal | [Regresi](section-02-04-qa/regression-04-product.jpg) |
| 02.06 Keranjang berisi | 25:3430 | /keranjang | Kuantitas, harga cart server, refresh, checkout | PASS lokal | [Regresi](section-02-04-qa/regression-05-cart.jpg) |
| 02.07 Pengiriman | 25:3535 | /checkout | Alamat, kalkulasi ongkir mock, alur guest yang sudah didukung; alamat akun di database | BLOCKED | [Regresi](section-02-04-qa/regression-07-checkout.jpg); provider shipping produksi belum diverifikasi |
| 02.08 Metode pembayaran | 25:3691 | /pesanan/{token} | Metode aktif backend, persetujuan, pembayaran mock | BLOCKED | [Regresi](section-02-04-qa/regression-08-payment-method.jpg); provider produksi belum diverifikasi |
| 02.09 Menunggu pembayaran | 25:3810 | /pesanan/{token} | Status dari pembayaran mock dan order fixture | BLOCKED | [Regresi](section-02-04-qa/regression-09-pending.jpg); instruksi provider produksi belum diuji |
| 02.10 Pembayaran berhasil | 25:3892 | /pesanan/{token} | Status dibayar dari fixture QA | BLOCKED | [Regresi](section-02-04-qa/regression-10-paid.jpg); webhook produksi belum diuji |
| 02. Tracking pesanan | 25:3980 | /pesanan/{token}?lacak=1 | Nomor resi, histori order, salin resi | BLOCKED | [Regresi](section-02-04-qa/regression-14-tracking.jpg); pelacakan langsung kurir dan peta belum tersedia |
| 02.11 Masuk akun | 25:4135 | /masuk | Login browser, autentikasi customer, guest CTA | PASS lokal | [Desktop](section-02-04-qa/02-12-login-1200.jpg) |
| 02.12 Daftar akun | 25:4217 | /daftar | Registrasi pointer di browser QA, sesi customer dan validasi melalui suite Laravel | PASS lokal | [Desktop](section-02-04-qa/02-13-register-1200.jpg) |
| 02.13 Lupa kata sandi | 25:4298 | /akun/lupa-kata-sandi | Submit browser, token, mailer array, route reset pelanggan | PASS lokal | [Desktop](section-02-04-qa/02-14-forgot-1200.jpg) |
| 02.14 Tautan reset dikirim | 25:4369 | /akun/lupa-kata-sandi (flash status) | Konfirmasi netral, tombol kembali/kirim ulang, token QA | PASS lokal | [Desktop](section-02-04-qa/02-15-reset-confirmation-1200.jpg); pengiriman email produksi belum diuji |
| 02.17 Detail & status pesanan | 25:4432 | /pesanan/{token}?detail=1 | Ringkasan, alamat, timeline dan link pelacakan aktual | PASS lokal | [Desktop](section-02-04-qa/02-16-order-detail-1200.jpg) |
| 02.18 Alamat tersimpan | 25:4538 | /akun#alamat | Wilayah API, tambah, refresh, ubah, hapus alamat database QA | PASS lokal | [Desktop](section-02-04-qa/03-03-addresses-1200.jpg) |
| 02.19 Profil toko | 25:4630 | /tentang | Struktur profil dan FAQ dari Section 01; navigasi katalog/kontak/cabang | PASS lokal | [Regresi](section-02-04-qa/regression-02-profile.jpg); konten resmi Section 01 dipertahankan |
| 02.20 Brand Adidas | 25:4725 | /brand?brand=Adidas | Default koleksi Adidas, direktori, pencarian dan koleksi brand fixture, sort | PASS lokal | [Brand QA](section-02-04-qa/02-19-brand-1200.jpg); produk mengikuti database |
| 02.21 Daftar event | 25:4923 | /kegiatan | Event terbit dari database | PASS lokal | [Desktop](section-02-04-qa/02-20-events-1200.jpg) |
| 02.22 Detail event | 25:5015 | /kegiatan/{slug} | Klik detail event terbit, bantuan, status publikasi; fallback Sunday dari desain | PASS lokal | [Event QA](section-02-04-qa/02-21-event-detail-1200.jpg), [konsep](section-02-04-qa/02-21-event-concept-1200.jpg); pendaftaran belum dibuka |
| 02.23 Form pengaduan | 25:5113 | /pengaduan | Validasi form, siapkan draf, edit, link WhatsApp | PASS lokal | [Desktop](section-02-04-qa/02-22-complaint-1200.jpg); unggah dan kirim melalui WhatsApp |
| 02.24 Status pengaduan | 25:5212 | /pengaduan (state draf) | Ringkasan draf, topik, isi, status lokal, kembali edit | BLOCKED | [Desktop](section-02-04-qa/02-23-complaint-local-status-1200.jpg); tiket dan status admin belum tersedia |
| 02.25 Panduan ukuran | 25:5293 | /panduan-ukuran | Link dialog, tabel referensi, kembali ke produk | PASS lokal | [Desktop](section-02-04-qa/02-24-size-guide-1200.jpg); ukuran resmi tiap model perlu dikonfirmasi |
| 02.26 Pencarian produk | 25:5422 | /katalog?q=... | Hasil aktual, kata kunci, kartu, hapus pencarian | BLOCKED | [Desktop](section-02-04-qa/02-25-search-1200.jpg); ikon favorit memerlukan kontrak wishlist |
| 02.27 Pencarian tanpa hasil | 25:5502 | /katalog?q=... | Empty state, kata kunci, kembali katalog | PASS lokal | [Desktop](section-02-04-qa/02-26-empty-search-1200.jpg) |
| 02.28 Keranjang kosong | 25:5572 | /keranjang | Empty state server dan CTA katalog | PASS lokal | [Regresi](section-02-04-qa/regression-cart-empty-1200.jpg) |
| 03.01 Profil saya | 25:5635 | /akun#profil | Profil nyata, keamanan, member; perubahan profil melalui browser dan reload | PASS lokal | [Desktop](section-02-04-qa/03-01-profile-1200.jpg), [mobile](section-02-04-qa/03-01-profile-390.jpg); tanggal lahir dan bahasa lokal sesuai kontrak |
| 03.02 Pesanan saya | 25:5791 | /akun#pesanan | Tampilan histori yang terkait customer; authorization dari Laravel | PASS lokal | [Desktop](section-02-04-qa/03-02-orders-1200.jpg) |
| 03.03 Alamat tersimpan | 25:5957 | /akun#alamat | Wilayah bertingkat dan CRUD browser, refresh dari database | PASS lokal | [Desktop](section-02-04-qa/03-03-addresses-1200.jpg) |
| 03.04 Member saya | 25:6129 | /akun#member | Status, poin, tanggal dari akun | BLOCKED | [Desktop](section-02-04-qa/03-04-member-1200.jpg); kontrak diskon, benefit history dan hadiah belum lengkap |
| 03.05 Detail hadiah | 25:6303 | /akun#hadiah | Informasi hadiah dengan state belum tersedia | BLOCKED | [Desktop](section-02-04-qa/03-05-gift-1200.jpg); alokasi dan kode pengambilan belum tersedia |
| 03.06 Pengaduan | 25:6469 | /akun#pengaduan | Simpan draf, modal, reload dan tautan resmi WhatsApp | BLOCKED | [Desktop](section-02-04-qa/03-06-complaints-1200.jpg), [draf](section-02-04-qa/03-06-draft-detail-1200.jpg); tiket, upload dan balasan admin belum tersedia |
| 03.07 Pengaturan | 25:6624 | /akun#pengaturan | Toggle/persistensi preferensi perangkat, ubah password melalui Laravel test | BLOCKED | [Desktop](section-02-04-qa/03-07-settings-1200.jpg); preferensi notifikasi server belum didukung |
| 03.08 Keluar | 25:6795 | /akun#keluar | Batal dan logout browser, guard customer | PASS lokal | [Desktop](section-02-04-qa/03-08-logout-1200.jpg) |
| 04.01 Urutkan produk | 25:6924 | /katalog dan /brand (select) | Termahal, termurah, terlaris, terbaru, diskon; pilihan bertahan saat refresh | PASS lokal | [Desktop](section-02-04-qa/04-01-sort-1200.jpg) |

Cakupan keseluruhan 36/36 referensi tampilan. Keputusan kesiapan: CONDITIONAL PASS untuk lingkup frontend lokal; kesiapan produksi dan fidelitas pixel-perfect penuh belum dinyatakan.

## QA dan keamanan data

Database QA yang diverifikasi: `planet_shoes_testing` untuk PHPUnit dan `planet_shoes_browser_qa` untuk browser pada MySQL lokal port 33316. Data wilayah dan migrasi tim tersedia pada database terisolasi. Fixture produk, event, pelanggan, order, dan resi dibuat untuk pengujian lokal. Tidak ada email, pesan WhatsApp, payment, maupun permintaan shipping sungguhan. Mailer array dan provider mock digunakan. Tidak ada migrasi baru atau perubahan data bisnis.

Defek yang diperbaiki selama QA:

| ID | Prioritas | Temuan | Koreksi |
|---|---|---|---|
| FE2-01 | P1 | Reset kata sandi pelanggan HTTP 500, Laravel memakai route `password.reset` yang tidak ada | Notification pelanggan menggunakan route `customer.password.reset`; regression test dengan mailer array |
| FE2-02 | P2 | Header pelanggan terautentikasi overflow pada 320px | Shortcut logout disembunyikan pada layar maksimum 360px; logout tetap tersedia dari menu akun |
| FE2-03 | P2 | Tombol Beli Sekarang pada grid brand empat kolom terpotong | Ukuran tombol, gap dan grid diatur agar kedua aksi tetap terlihat |
| FE2-04 | P1 | Edit alamat berpotensi disubmit saat dropdown wilayah masih memuat | Tombol submit diberi disabled dan form aria-busy selama pengisian wilayah |
| FE2-05 | P1 | Data pengaduan contoh dan status Diterima muncul tanpa tiket backend | Draf lokal, status transparan, serta tautan WhatsApp yang dipersiapkan tanpa pengiriman otomatis |
| FE2-06 | P2 | Manfaat dan kode hadiah contoh dapat terlihat seolah sudah diperoleh | Status dan poin dari akun aktual, informasi benefit belum terverifikasi |

## Reproduksi QA

- Gunakan aplikasi Laravel lokal dan database khusus QA, dengan fixture slug produk, event, customer, dan order sebagaimana script browser.
- `node tests/Browser/storefront-section-two.mjs` dengan `STOREFRONT_QA_URL`, `STOREFRONT_QA_OUTPUT`, `STOREFRONT_QA_PRODUCT`, `STOREFRONT_QA_EMAIL`, `STOREFRONT_QA_PASSWORD`; opsi engine, lebar viewport, executable, dan modul Playwright tersedia.
- `node tests/Browser/storefront-section-one.mjs` untuk regresi checkout dan Section 01.
- `npm run build`, `npm test`, `npm run build:vercel`, `npm run test:vercel`, `npm run test:smoke`, serta suite PHPUnit dengan target database testing yang telah diverifikasi.

## Hasil QA lokal

| Pemeriksaan | Hasil |
|---|---|
| Build Vite | PASS |
| Suite frontend Node | 74/74 PASS |
| Suite Laravel | 89/89 PASS, 542.345 assertion |
| Prerender Vercel dan smoke test prerender | PASS |
| Smoke test HTTP preview | PASS |
| Chromium | 253 pemeriksaan layout/state pada 320, 360, 390, 430, 768, 1024, 1200, 1280, 1440, 1920px; [hasil](section-02-04-qa/chromium.json) |
| Firefox | 53 pemeriksaan pada 390 dan 1200px; [hasil](section-02-04-qa/firefox.json) |
| WebKit | 78 pemeriksaan pada 390, 1200 dan 1280px; [hasil](section-02-04-qa/webkit.json) |
| Regresi Section 01 Chromium | 44 pemeriksaan pada 390 dan 1200px; [hasil](section-02-04-qa/section-01-regression.json) |

Total 384 pemeriksaan browser Fase 2 dan 44 regresi Section 01. Lima pemeriksaan tambahan memverifikasi fokus state pengaduan pada 1200/390px, registrasi browser, perubahan profil yang bertahan setelah refresh, dan logout ([hasil tambahan](section-02-04-qa/supplemental.json)). Tujuh rangkaian interaksi pointer dijalankan pada masing-masing engine, termasuk filter/urutan, pencarian, brand, panduan ukuran, event dan pesanan, draf pengaduan publik, login/reset/alamat, serta navigasi akun dan logout. Asersi memeriksa lebar dokumen, gambar yang selesai dimuat, hasil interaksi, dan error JavaScript. Percobaan awal WebKit mencatat satu error import modul saat transisi halaman cepat. Setelah menunggu pemuatan halaman pada perpindahan route, pengujian ulang selesai tanpa error halaman. Bukti 1280px akun tersedia pada berkas `03-*-1280.jpg` (WebKit).

Bukti ini berasal dari lingkungan QA terisolasi. Pengujian perangkat fisik, verifikasi provider produksi, regresi visual otomatis berbasis pixel-diff, dan pengiriman email produksi belum dilaksanakan.
