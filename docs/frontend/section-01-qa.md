# Section 01 — Website pelanggan

Sumber desain [Figma Planet Shoes, section 25:108](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=25-108&m=dev). Metadata MCP berisi 18 frame langsung, yaitu 16 tampilan dan dua grup pendukung (25:545, 25:570). Seluruh 16 tampilan diperiksa melalui design context dan screenshot Figma.

Basis implementasi adalah `origin/main` pada `e5f86fd` (setelah PR #22 dan #23). Lingkup perubahan adalah tampilan storefront, pengolahan data frontend, dan endpoint GET/data presentasi minimal. Service pembayaran, shipping, checkout, inventory, promotion, mekanisme autentikasi, dan schema database tetap menggunakan implementasi sebelumnya.

## Keputusan fidelitas

- Home 25:110 dan 25:572 memiliki susunan yang berbeda. Satu route beranda menggunakan layout Clean Retail pada desktop mulai 1280px, layout revisi pada desktop/tablet 761–1279px, dan pengalaman mobile Clean Retail yang sudah ada sampai tahap Section 06. Carousel dan navigasi ke katalog, cabang, brand, kategori, event, profil toko, serta Instagram tetap dapat digunakan.
- Header mempertahankan navigasi Cabang dan dropdown yang sudah bekerja. Footer pada layout revisi mengikuti struktur kontak Figma, dengan tautan cabang dan keranjang yang tetap dapat digunakan. Jumlah brand/kategori statis dan tautan kebijakan yang belum memiliki halaman resmi tidak ditampilkan sebagai informasi baru.
- Katalog, jumlah, harga, varian, status order dan pembayaran mengikuti data dari sistem. Contoh nama produk, foto, harga, nomor resi, nomor pembayaran, dan jadwal di Figma hanya digunakan sebagai referensi visual. Foto yang belum tersedia pada data QA tidak digantikan dengan foto produk contoh Figma.
- Login sebelum checkout tersedia sebagai pilihan. Guest checkout tetap bekerja sesuai aturan yang disetujui sebelumnya.
- Tidak ada klaim kesetaraan pixel-by-pixel seluruh frame. Perbedaan data nyata, navigasi yang dipertahankan, dan fitur backend yang belum terintegrasi dicatat di bawah.

## Matriks cakupan (16 tampilan)

PASS menyatakan interaksi utama lokal pada lingkup frontend dan data yang tersedia berhasil. BLOCKED menyatakan masih terdapat persyaratan desain/integrasi yang melampaui kontrak yang telah tersedia atau membutuhkan keputusan tim.

| Frame | Node | Route / state | UI dan QA yang dilakukan | Status | Sisa gap / bukti |
|---|---|---|---|---|---|
| Clean Retail | 25:110 | / pada 1280px | Hero cabang, carousel, rail brand & kategori, katalog, konten dan footer | PASS lokal | Konten katalog dinamis; [1280px](section-01-qa/00-clean-retail.jpg) |
| 01 Home sesuai dokumen | 25:572 | / pada 1200px | Hero hitam, manfaat, chips kategori, produk baru, campaign, promo, event, profil | BLOCKED | Data terlaris belum tersedia; [1200px](section-01-qa/01-home.jpg) |
| 02 Profil toko | 25:923 | /tentang | Hero logo, kartu informasi, Instagram, FAQ | BLOCKED | Jam operasional belum terverifikasi; [screenshot](section-01-qa/02-profile.jpg) |
| 03 Kontak resmi | 25:1028 | /kontak | WhatsApp & Instagram, CTA pengaduan, tautan cabang aktual | PASS lokal | Jam buka menunggu konfirmasi toko; [screenshot](section-01-qa/03-contact.jpg) |
| 04 Detail produk & stok | 25:1117 | /produk/{slug} | Foto aktual, pilihan ukuran dan harga varian, stok, keranjang, beli sekarang, panduan ukuran | PASS lokal | Foto mengikuti katalog; [screenshot](section-01-qa/04-product.jpg) |
| 05 Keranjang login wajib | 25:1279 | /keranjang | Baris dan harga dari cart server, jumlah, hapus, summary, checkout, login opsional | BLOCKED | Login wajib akan mengubah aturan guest checkout; [screenshot](section-01-qa/05-cart.jpg) |
| 06 Login sebelum checkout | 25:1379 | /checkout/masuk | Form autentikasi guard customer dan redirect checkout, pilihan tetap sebagai tamu | BLOCKED | Login wajib tidak diaktifkan; [screenshot](section-01-qa/06-checkout-login.jpg) |
| 07 Alamat & pengiriman | 25:1459 | /checkout | Stepper, form, alamat perangkat jika ada, kartu ongkir, ringkasan dan submit aktual | BLOCKED | Provider pengiriman riil, penyimpanan alamat server, dan struktur wilayah; [screenshot](section-01-qa/07-checkout.jpg) |
| 08 Pembayaran | 25:1622 | /pesanan/{token} sebelum memilih metode | Alamat, pilihan metode aktif, summary, konfirmasi; mock lokal melewati route asli | BLOCKED | Provider aktif mengikuti konfigurasi yang sah; alamat order tidak dapat diedit melalui kontrak yang ada; [screenshot](section-01-qa/08-payment-method.jpg) |
| 09 Menunggu pembayaran | 25:1740 | /pesanan/{token} pending | Instruksi, batas waktu jika ada, status dan muat ulang, bukti manual bila tersedia | BLOCKED | Instruksi provider produksi dan verifikasi eksternal belum diuji; [screenshot](section-01-qa/09-pending.jpg) |
| 10 Pembayaran terverifikasi | 25:1818 | /pesanan/{token} paid | Status dari record order, item, total, detail dan lanjut belanja. Fixture QA berlabel simulasi | BLOCKED | Verifikasi pembayaran produksi belum diuji; [screenshot](section-01-qa/10-paid.jpg) |
| 11 Pembayaran gagal | 25:1898 | /pesanan/{token} failed | State dan total dari record, periksa status, bantuan | BLOCKED | Notifikasi gateway produksi belum diuji; [screenshot](section-01-qa/11-failed.jpg) |
| 12 Pembayaran kedaluwarsa | 25:1969 | /pesanan/{token} expired | State dari record, periksa keranjang, bantuan | BLOCKED | Notifikasi kedaluwarsa provider produksi belum diuji; [screenshot](section-01-qa/12-expired.jpg) |
| 13 Stok berubah | 25:2041 | /keranjang dengan stok berubah | Peringatan baris yang tidak tersedia atau jumlah melebihi stok, review, penghapusan persisten, checkout ditahan | PASS lokal | [screenshot](section-01-qa/13-stock-change.jpg), [hasil QA](section-01-qa/stock-change.json) |
| 14 Lacak pengiriman | 25:2134 | /pesanan/{token}?lacak=1 | Resi dari shipment, timeline histori order, salin resi, alamat, bantuan | BLOCKED | Timeline scan kurir dan estimasi langsung belum tersedia; [screenshot](section-01-qa/14-tracking.jpg) |
| 15 Pengaduan | 25:2221 | /pengaduan | Form validasi dan draf pesan WhatsApp, bantuan, tautan akun | BLOCKED | Backend tiket, balasan server dan unggahan lampiran belum tersedia; [screenshot](section-01-qa/15-complaint.jpg) |

## Database dan keamanan QA

Pengujian dijalankan pada instance MySQL lokal port 33316, schema `planet_shoes_testing` (PHPUnit) dan `planet_shoes_browser_qa` (Playwright). Target diperiksa sebelum mutasi; fixture jelas berlabel QA. Pengujian checkout dan payment menggunakan mock development yang telah tersedia, dan tidak mengirim transaksi ke provider produksi atau pesan pelanggan. Draf WhatsApp diperiksa tanpa membuka tautan eksternal.

Pengujian perubahan stok menggunakan item keranjang pengujian yang jumlahnya lebih besar dari stok saat ini. Browser menampilkan peringatan, tidak menampilkan CTA checkout, dan penghapusan menggunakan route yang sudah tersedia. Record cart QA diperiksa kembali setelah penghapusan. PHPUnit juga menguji stok nol dengan InventoryService dan row tetap dapat dihapus.

Pemeriksaan database setelah seluruh percobaan dan retry menunjukkan 11 order dari flow browser QA dengan status `pending_payment`, pembayaran `pending`, provider `mock`, dan record payment `pending`. Fixture paid, failed, dan expired terpisah sengaja disiapkan hanya dalam database uji untuk menguji tampilan kondisi tersebut.

## Menjalankan kembali

- `npm run build`, `npm test`.
- Di database testing terisolasi: `php vendor/bin/phpunit`.
- Jalankan `tests/Browser/section-one-seed.php` hanya pada schema browser QA yang telah dimigrasikan, menggunakan environment testing. Script memeriksa database dan port.
- Jalankan Laravel di localhost dengan provider ongkir mock dan payment mock untuk QA. Aktifkan Playwright yang sesuai dengan browser yang dipasang.
- Set `STOREFRONT_QA_URL`, `STOREFRONT_QA_OUTPUT`, dan `STOREFRONT_QA_PRODUCT` ke produk fixture aktif dengan stok. Jalankan `node tests/Browser/storefront-section-one.mjs`. Opsi `STOREFRONT_QA_ENGINE`, `STOREFRONT_QA_WIDTHS`, `PLAYWRIGHT_MODULE`, dan executable browser dapat digunakan untuk instalasi lokal. Gunakan `STOREFRONT_QA_HOME_ONLY=1` untuk regresi kedua layout home.

## Hasil QA

Build produksi dan 61 pengujian frontend berhasil. Suite Laravel menggunakan database testing dan menghasilkan 45 pengujian berhasil (368 assertion). Sintaks PHP dan JavaScript yang dimodifikasi diperiksa; pemeriksaan Pint awal menandai style/line ending pada beberapa file lama, dan file pengujian baru diformat.

| Browser | Lebar viewport yang diuji | Pemeriksaan layout/state | Hasil |
|---|---|---:|---|
| Chromium | 320, 360, 390, 430, 768, 1024, 1200, 1280, 1440, 1920 | 164 | [PASS](section-01-qa/chromium.json) |
| Firefox | 390, 1200, 1280 | 59 | [PASS](section-01-qa/firefox.json) |
| WebKit | 390, 1200, 1280 | 59 | [PASS](section-01-qa/webkit.json) |

Total 282 pemeriksaan. Browser menjalankan interaksi pointer asli: carousel, navigasi, form draf pengaduan, pilih ukuran, tambah keranjang, perubahan kuantitas dan refresh, login checkout opsional, checkout mock, pemilihan pembayaran mock, tampilan status serta pelacakan. Keyboard Enter/Escape pada panduan ukuran dan salin resi Chromium juga diverifikasi. Asersi layout memeriksa document width dan gambar yang selesai dimuat; setiap browser selesai tanpa page error pada percobaan final.

Temuan yang dikoreksi selama QA meliputi data varian JavaScript yang hilang, keranjang yang sebelumnya bergantung pada data lokal, baris stok tidak tersedia yang tidak memiliki jalur penghapusan, overflow stepper pada 320px, dan dua varian beranda yang sebelumnya tampil sekaligus. Percy/pixel-diff otomatis dan pengujian perangkat fisik tidak dilakukan.

Pemeriksaan awal PR #24 memperlihatkan Netlify Preview berhasil dan Vercel gagal. Kegagalan direproduksi pada `npm run build:vercel`, karena prerender statis memiliki renderer Blade terpisah yang belum menangani template autentikasi. Prerender sekarang menggunakan renderer preview yang sama. Route kontak/pengaduan, CSS Section 01, header guest, dan keranjang kosong tersedia pada output statis. Form autentikasi statis menjelaskan bahwa login dan pendaftaran membutuhkan aplikasi Laravel. Smoke test HTTP sebelumnya masih mengharapkan banner “Info katalog” yang sudah dihapus pada main; ekspektasinya diselaraskan dengan empty state katalog yang disetujui. Setelah perbaikan, `npm run build:vercel`, `npm run test:vercel`, `npm run test:smoke`, dan `npm test` berhasil secara lokal.

Status kesiapan: CONDITIONAL PASS untuk frontend lokal. Aktivasi provider produksi, kontrak tiket, data terlaris, aturan login wajib, dan persistensi alamat masih menunggu dukungan backend atau keputusan tim. Tidak ada migrasi baru.

### Rekonsiliasi main terbaru

Setelah PR #24 di-merge, remote `main` ditulis ulang ke `467036e` (berbasis `e5f86fd` dan pekerjaan backend baru). Revisi Section 01 dipadukan dengan commit tersebut melalui merge biasa pada branch fitur. API cart JSON dari backend dan alamat pelanggan yang tersimpan dalam database kini digunakan oleh tampilan Section 01. Ini menggantikan blocker penyimpanan alamat perangkat pada audit awal. Migrasi dan importer wilayah yang ditambahkan tim dijalankan hanya pada database QA terisolasi. Pengujian setelah rekonsiliasi menghasilkan 73 tes frontend dan 88 tes Laravel (542.335 assertion) berhasil, serta build dan smoke test lokal berhasil.
