# Tahap 4 — Penyelesaian variasi frontend mobile

Basis `origin/main` pada `9246636`, setelah PR #27 di-merge dan perubahan autentikasi serta checkout oleh tim masuk ke main. Metadata Figma MCP mengonfirmasi file masih memiliki Section 01–11. Tahap ini menindaklanjuti sembilan referensi yang sebelumnya memiliki gap presentasi, khususnya Section 11. Desain diperiksa individual melalui design context dan screenshot. Interaksi prototype pada profil toko dan alamat juga diperiksa.

## Keputusan implementasi

- Variasi ringkas dapat dipilih melalui menu mobile pada halaman yang mendukungnya. Variasi Section 11 memakai header dua baris, pilihan bahasa ID/EN, search, cart dan empat tautan navigasi. Navigasi lengkap tetap dapat dibuka dari tautan Tampilan lengkap. Desktop kembali ke header dan layout yang sudah disetujui pada tahap sebelumnya.
- Login ringkas menggunakan form autentikasi yang sama, diikuti artwork akun. Pesanan ringkas menggunakan panel dan histori nyata pada route akun yang sama. Pencarian, filter semua status, detail dan bantuan tetap tersedia.
- Profil koleksi tersedia dengan header menu Section 10 atau header ringkas Section 11. Profil resmi Instagram memakai komposisi Section 09. Kontak, cabang, kategori, panduan ukuran dan pengaduan memakai tautan aktual. Jam buka belum terverifikasi.
- Alamat ringkas menggunakan daftar alamat server dan tombol Tambah alamat untuk membuka form yang sudah ada. Edit, jadikan utama, hapus dan validasi wilayah tetap memakai kontrak Laravel. Form kembali terlihat pada desktop.
- Pengaduan ringkas serta varian panel kontak kuning memakai form draf yang sama dan tautan WhatsApp yang sebenarnya. Status tiket dan unggahan melalui website masih belum tersedia.
- Perubahan terbatas pada Blade, CSS, JS, static preview, aset Figma dan pengujian. Tidak ada perubahan pada controller, route, service, migrasi atau model data. Perubahan terbaru checkout desa/kelurahan dan logout dari tim dipertahankan.

## Matriks sembilan frame

PASS lokal berarti interaksi utama dan presentasi yang tersedia di lingkungan QA berhasil; data fixture, aksi tambahan yang tetap didukung dan status aktif navigasi mengikuti aplikasi. BLOCKED menandai persyaratan desain atau integrasi yang masih tertunda. Pixel-perfect pada seluruh isi, khususnya data dinamis, belum dinyatakan.

| Referensi | Node | Presentasi | Hasil | Bukti 390px | Sisa gap |
| --- | --- | --- | --- | --- | --- |
| 11 Masuk akun | 25:19288 | `/masuk?tampilan=ringkas` | PASS lokal | [Sebelum](phase-04-qa/before/login.jpg), [sesudah](phase-04-qa/11-login-390.jpg) | Ingat saya, reveal password dan tombol akun asli dipertahankan, form nyata. |
| 11 Pesanan saya | 25:19375 | `/akun?tampilan=ringkas#pesanan` | PASS lokal | [Sebelum](phase-04-qa/before/orders.jpg), [sesudah](phase-04-qa/11-orders-390.jpg) | Histori asli, pencarian, semua filter dan aksi yang tersedia dipertahankan. |
| 11 Profil toko | 25:19476 | `/tentang?tampilan=ringkas` | PASS lokal | [Sebelum](phase-04-qa/before/about.jpg), [sesudah](phase-04-qa/11-about-390.jpg) | FAQ dan info toko mengikuti fakta serta workflow yang tersedia. |
| 11 Daftar event | 25:19576 | `/kegiatan?tampilan=ringkas` | PASS lokal | [Sebelum](phase-04-qa/before/events.jpg), [sesudah](phase-04-qa/11-events-390.jpg) | Event aktual mengikuti publikasi database; pendaftaran event belum terintegrasi. |
| 11 Form pengaduan | 25:19676 | `/pengaduan?tampilan=ringkas` | BLOCKED | [Sebelum](phase-04-qa/before/complaint.jpg), [sesudah](phase-04-qa/11-complaint-390.jpg) | Draf, edit dan tautan WhatsApp lulus; unggahan dan tiket server belum tersedia. |
| 08 Profil koleksi | 25:16244 | `/tentang?tampilan=profil` | PASS lokal | [Sebelum](phase-04-qa/before/about.jpg), [sesudah](phase-04-qa/08-about-390.jpg) | Varian memakai panel menu ID/EN Section 10. |
| 09 Profil data Instagram | 25:18450 | `/tentang` | BLOCKED | [Sebelum](phase-04-qa/before/about-instagram.jpg), [sesudah](phase-04-qa/09-about-instagram-390.jpg) | Jam operasional dan alamat rinci per cabang masih memerlukan konfirmasi resmi. |
| 08 Alamat tersimpan alternatif | 25:18028 | `/akun?tampilan=ringkas#alamat` | PASS lokal | [Sebelum](phase-04-qa/before/addresses.jpg), [sesudah](phase-04-qa/08-addresses-saved-390.jpg) | CRUD dan persistensi asli; navigasi akun lengkap tetap bisa digunakan. |
| 08 Pengaduan dan kontak resmi | 25:18339 | `/pengaduan?tampilan=kontak` | BLOCKED | [Sebelum](phase-04-qa/before/complaint-contact.jpg), [sesudah](phase-04-qa/08-complaint-contact-390.jpg) | Panel kuning, kontak resmi; backend tiket/lampiran belum tersedia. |

Enam referensi PASS lokal, tiga BLOCKED. Status keseluruhan CONDITIONAL PASS pada frontend lokal. Matriks tahap sebelumnya tetap menjadi catatan historis; integrasi lain yang belum tersedia tidak ditandai PASS secara otomatis.

## Defect register

| ID | Temuan | Koreksi |
| --- | --- | --- |
| P4-01 (P2) | Login ringkas belum memiliki komposisi form-first dan header dua baris. | State presentasi mobile melalui route yang sama; urutan DOM form mengikuti urutan visual. |
| P4-02 (P2) | Class `account-switch` dipakai untuk paragraf autentikasi dan tombol preferensi. Paragraf daftar akun menjadi selebar toggle. | Scope selector terhadap elemen paragraf/tombol yang sesuai. |
| P4-03 (P2) | Link logout baru di main tetap mengambil ruang header mobile sehingga navigasi overflow 4px pada viewport 320px. | Scope display anchor logout pada header mobile; logout tetap dapat dicapai melalui halaman akun. |
| P4-04 (P1) | Perubahan toast logout dari main memiliki kondisi Blade session yang belum ditangani renderer preview statis; route publik mengembalikan 500. | Renderer guest menghilangkan toast yang bergantung pada session Laravel. Preview dan prerender kembali lulus. |
| P4-05 (P2) | Profil, pesanan, alamat, event dan pengaduan alternatif sebelumnya menampilkan komposisi yang sama dengan desain utama. | Layout dengan query presentasi, komponen bersama, navigasi kembali dan breakpoint restore. |

## Lingkungan QA

Laravel dan Playwright dijalankan pada localhost dengan MySQL QA port 33316, database `planet_shoes_browser_qa` dan `planet_shoes_testing`. Migrasi existing dari main untuk kolom desa/kelurahan diaplikasikan pada database QA terisolasi. Provider pengiriman mock, pembayaran mock dan mailer array digunakan. Data alamat dibuat, dilihat setelah reload, diubah dan dihapus melalui UI/API asli. Tidak ada data bisnis atau transaksi eksternal yang dimutasi.

Percobaan regresi checkout awal mendeteksi penghitungan ongkir yang gagal diteruskan ke submit karena cache QA memakai driver array yang tidak persisten antar-request. Pemeriksaan feedback browser dan ShippingService menunjukkan penyebab tersebut. Instance QA diperbaiki menjadi cache file sesuai konfigurasi aplikasi, kemudian regresi diulang. Script regresi diperbarui mengisi field desa/kelurahan yang diwajibkan kontrak checkout terbaru.

Percobaan awal WebKit melaporkan request alamat yang dibatalkan saat perpindahan halaman. Retest menunggu initial network request sebelum navigasi ulang dan mempertahankan semua asersi interaksi/JS error. Ketiga engine menyelesaikan skenario utama tanpa page error.

## Hasil pengujian

| Suite | Hasil | Evidence |
| --- | --- | --- |
| Chromium | 108 pemeriksaan layout/state, 5 kelompok interaksi (320, 360, 390, 430, 760, 761, 768, 1024, 1200, 1280, 1440, 1920) | [JSON](phase-04-qa/chromium.json) |
| Firefox | 36 pemeriksaan, 5 kelompok interaksi (390, 760, 761, 1200) | [JSON](phase-04-qa/firefox.json) |
| WebKit | 36 pemeriksaan, 5 kelompok interaksi (390, 760, 761, 1200) | [JSON](phase-04-qa/webkit.json) |
| Retest final banner profil | 15 pemeriksaan pada Chromium, Firefox, WebKit (320, 390, 760, 761, 1200) | [JSON](phase-04-qa/profile-banner-final.json) |
| Retest screenshot final Chromium | 9 pemeriksaan 390px, 5 kelompok interaksi | [JSON](phase-04-qa/final-evidence-chromium.json) |
| Regresi Section 01 | 44 pemeriksaan browser Chromium (390, 1200), termasuk checkout mock | [JSON](phase-04-qa/regression-01.json) |
| Regresi Section 02–04 | 53 pemeriksaan Chromium, 7 kelompok interaksi | [JSON](phase-04-qa/regression-02-04.json) |
| Regresi Section 06–11 | 36 pemeriksaan Chromium, 7 kelompok interaksi (390, 1200), termasuk checkout mock | [JSON](phase-04-qa/regression-06-11.json) |
| Frontend | 74/74 lulus | `npm test` |
| Laravel | 89/89 lulus (542345 assertions) | `vendor/bin/phpunit` |
| Production build | Lulus | `npm run build` |
| Static preview dan prerender | Lulus | `npm run build:vercel`, `npm run test:vercel`, `npm run test:smoke` |

Pengujian menggunakan pointer asli Playwright, klik dan perubahan pilihan, resize, keyboard/fokus, navigasi kembali, autentikasi, data riwayat pesanan dan CRUD alamat pada database QA. Total 180 pemeriksaan layout/state utama, 24 pemeriksaan ulang final, dan 133 pemeriksaan regresi. Screenshot penuh diambil pada 390px dan desktop 1200px. Screenshot 390px diambil ulang setelah retest final, termasuk posisi scroll di awal halaman alamat tersimpan. Pengujian perangkat fisik dan layanan produksi belum dilakukan.
