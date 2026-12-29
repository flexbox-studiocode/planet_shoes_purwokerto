# Hasil QA lokal Planet Shoes

Empat masalah tampilan dan navigasi awal serta dua temuan lanjutan (QA28-11 dan QA28-12) diperbaiki dan diuji ulang. Kedua suite regresi browser lama kini lulus penuh pada ketiga mesin. Status rilis menyeluruh masih BLOCKED karena layanan eksternal belum diuji terhadap sandbox penyedia. Pemeriksaan memakai MySQL terpisah di loopback, PHP 8.4, browser Playwright dan aset hasil build Vite. Skema planet_shoes_testing untuk PHPUnit, planet_shoes_browser_qa untuk browser. Pembayaran dan pengiriman menggunakan simulasi atau fixture tanpa transaksi nyata.

## Temuan dan bukti

Langkah reproduksi, dugaan awal yang dikonfirmasi, harapan dan akar penyebab ada di [audit](audit.md). Setiap pasangan tangkapan layar memakai mesin dan dimensi yang sama.

| ID | Hasil uji ulang | Sebelum | Sesudah |
| --- | --- | --- | --- |
| QA28-01 P2 | PASS. Pembungkus admin-table-scroll membatasi gulir ke tabel. Lebar 787 menjadi 768 pada 768 × 1024. Tiga mesin, termasuk 1024 dan dua orientasi matriks. | [Firefox](admin-before.png) | [Firefox](admin-after.png) |
| QA28-02 P2 | PASS. Kutipan bisa membungkus saat font gagal. Firefox 409 menjadi 390 px pada 390 × 780. Lebar 360, 390 dan 430 dengan dan tanpa font diuji di tiga mesin. | [Firefox](about-before.png) | [Firefox](about-after.png) |
| QA28-09 P2 | PASS. Tinggi panel memperhitungkan header, area aman dan peluncur. Pada 320 × 568 bagian atas panel berpindah dari 128 ke 174 px. Pada 844 × 390 dari 12 ke 118 px. Uji status aktif sintetis di tiga mesin pada 320, 360, 390, 768, 844 dan 1280. | [Potret](chat-320-before.png), [lanskap](chat-844-before.png) | [Potret](chat-320-after.png), [lanskap](chat-844-after.png) |
| QA28-10 P2 | PASS. Tautan Hadiah aksesori kembali di halaman Membership. Jumlah tautan 0 menjadi 1 pada 48 kombinasi. Klik membuka judul Hadiah aksesoris member di setiap mesin. PHPUnit menguji akses tanpa login, penolakan peran produk, otorisasi admin dan penyimpanan program. | [Chromium](member-before.png) | [Chromium](member-after.png) |
| QA28-11 P2 | PASS. Tautan Kelola ulasan produk dikembalikan ke header /admin/complaints dengan penjagaan izin manage-reviews. PHPUnit menguji pengalihan tamu, penolakan 403 peran produk, serta akses admin layanan dan super admin. e2e-layout-regressions mengklik tautan dan memeriksa lebar /admin/reviews pada tiga mesin. | [Chromium](complaints-before.png) | [Chromium](complaints-after.png) |
| QA28-12 P3 | PASS. Kolom .catalog-sidebar dan .catalog-results dikunci ke kolom grid 1 dan 2 pada min-width 761px sehingga kartu /katalog tidak sempat menyempit ke kolom 180px saat resize melewati 760px. responsive-qa lulus 2/2 pada Chromium, Firefox dan WebKit. | Log responsive-qa (WebKit 768×1024: scrollW=69 > clientW=29/22) | responsive-qa 2/2 PASS (3 mesin) |

QA28-03 sampai QA28-08 lulus pengujian ulang terarah. Judul serta tujuan dua dialog diverifikasi pada HTML aktual. Server preview menyediakan modul kebijakan sandi. Skenario bahasa memeriksa keranjang satu item, login wajib, pendaftaran baru menuju verifikasi, checkout akun terverifikasi dan profil. Tes cookie memeriksa visibilitas dan pointer. Tes bantuan menunggu status dan akhir animasi, lalu membedakan respons aktif dari jalur bantuan saat offline.

## Cakupan dan arti hasil

| Kelompok | Status | Bukti dan batas |
| --- | --- | --- |
| Laravel dan integrasi | PASS | [426 kasus dan nama kelas](laravel.csv), 544.308 assertion, 0 gagal, 0 dilewati. MySQL 8.4, PHP 8.4 dengan GD dan APP_URL=http://planet_shoes_purwokerto.test untuk EmailLinkAuditTest. |
| Frontend | PASS | 212 tes Node (212/212), build Vite, preview HTTP 1/1, prerender Vercel 1/1. |
| Playwright | PASS | e2e-layout-regressions 3/3 lintas mesin (termasuk /admin/complaints ke /admin/reviews), responsive-qa 2/2 lintas mesin, auth-preview 3/3 lintas mesin, branch-picker 1/1, chatbot-popup-ui 8/8 lokal (0 dilewati), storefront-language 2/2 dengan halaman statis dan database. Portal AI offline menampilkan tautan WhatsApp. Simulator status aktif membuka panel tanpa mengirim permintaan percakapan AI. Pengukuran panel memakai browser dengan animasi dikurangi. |
| Responsif | PASS | [Matriks URL dan dimensi](matrix.csv). 107 URL atau kondisi × 16 dimensi × 3 mesin menghasilkan 5.136 pengukuran akhir. Chromium, Firefox dan WebKit di Windows. Ukuran potret dan lanskap memakai tinggi 1,6 atau 0,625 kali lebar yang dibulatkan. |
| Perjalanan pelanggan | PASS untuk langkah tercatat | Pilihan cabang dan persistensi, cookie, hero dan keyboard, pencarian, kategori, sortir, ukuran, kuantitas, keranjang 1 menjadi 2 lalu kosong, tamu diarahkan untuk login. Beralih ID ke EN lalu kembali, membuka Brand serta mundur dan maju dan memeriksa URL setelah tiap langkah. Pendaftaran uji menuju OTP, login akun terverifikasi, checkout, pilihan bahasa dan bagian profil. Status pesanan memakai fixture pending dan paid. Tautan checkout tamu menuju halaman login checkout. Akses langsung /checkout ketika tamu mengarah ke /masuk. |
| Perubahan admin | PASS untuk langkah tercatat | Login, filter dan halaman kedua produk, pencarian QA pagination melalui kolom q. Pembuatan brand QA melalui formulir, cek is_active=1 di MySQL, buka ulang daftar dan cek nama pada storefront. Pengaduan pelanggan kosong menghasilkan 422, data valid menghasilkan 201, admin membuka tiket yang sama dari daftar. |
| Interaksi lama | PASS | [344 pemeriksaan Chromium](interactions.csv) (token pesanan disamarkan sebagai [fixture]). Lulus 344/344 pada Chromium, Firefox dan WebKit (berurutan terhadap server lokal single-threaded) dengan 0 findings, 0 consoleErrors, 0 pageErrors, 0 deadLinks, 0 hitboxIssues dan 0 overflowIssues. Chromium dijalankan ulang setelah build ulang Vite terakhir. |
| Sidebar admin lama | PASS | admin-sidebar.mjs lulus penuh pada Chromium, Firefox dan WebKit (masing-masing 31/31 frame, 13/13 pemeriksaan, 0 error). Fixture tiket QA-BROWSER-1 dan event qa-audit-event di-seed, ekspektasi diselaraskan dengan Menu AI, skala logo 1024px (P2-03), gutter scrollbar WebKit, elemen pratinjau kosong tersembunyi, kolom pencarian produk terbaru, serta viewport scroll 1200×650. |
| Transaksi | PASS pada simulasi Laravel | Varian, stok berubah, baris keranjang terpilih, voucher, pesanan ganda, persetujuan manual, pembayaran tiruan dan webhook duplikat, pembatalan, akses pesanan lintas akun, keluhan dan ulasan. Periksa nama kasus di laravel.csv. |
| Administrasi server | PASS sesuai kasus Laravel | Hak akses, katalog dan foto, persediaan dan audit, perubahan status pesanan, tiket, keanggotaan, promosi, pengaturan, chatbot dan pembatasan permintaan. |
| Layanan luar | BLOCKED | OTP kotak surat eksternal, pembayaran dan pengiriman sandbox penyedia, respons layanan AI eksternal, serta konten Instagram langsung belum diverifikasi. |
| Sisa cakupan | NOT TESTED | Semua permutasi tombol dan modal, seluruh kombinasi sesi kedaluwarsa dan jaringan lambat, semua formulir tiap peran, semua ekspor, stok lintas cabang melalui UI, detail setiap keluhan, alur ulasan end-to-end di browser, perangkat fisik, Safari asli dan perbandingan seluruh frame Figma. |

Matriks memeriksa respons halaman yang dituju, teks isi, lebar dokumen dan galat JavaScript yang tertangkap pada saat sampling. Gambar dan media diblokir pada putaran pengukuran lebar untuk menekan beban server lokal. Uji visual terarah menggunakan aset normal kecuali simulasi kegagalan font. Ukuran diganti pada halaman yang sama, sehingga hasil tidak mengukur setiap pemuatan dingin. Dua rute yang sempat menghasilkan galat impor saat navigasi cepat diperiksa ulang dengan navigasi bersih. Pemeriksaan matriks tidak mengukur seluruh pergeseran layout, kliping internal, animasi atau keterlihatan setiap tombol. Fragmen URL mencatat kunjungan. Perpindahan panel yang terlihat diverifikasi terpisah di Chromium.

## Regresi historis

[PR #83](https://github.com/flexbox-studiocode/planet_shoes_purwokerto/pull/83) mencatat 95 halaman dan kondisi. Daftar asal 95 item belum ditemukan sehingga kesetaraan satu per satu BLOCKED. Matriks baru memuat URL, kueri, fragmen dan beberapa tampilan JSON. ID dan token sintetis disamarkan pada CSV.

| ID lama | Pemeriksaan | Status |
| --- | --- | --- |
| P0-01 | Hak akses dan persistensi hadiah, navigasi membership | PASS MySQL dan klik tiga mesin sesudah QA28-10 |
| P1-01 | Bubble peluncur | PASS aturan frontend dan responsive |
| P1-02 | Panel layar pendek | PASS sesudah QA28-09 pada dimensi yang diuji |
| P1-03 | Banner cookie dan dialog | PASS pengujian Playwright dan frontend |
| P1-04 | Gambar brand awal | PASS regresi sumber, visual seluruh aset NOT TESTED |
| P2-01 | Filter pesanan | PASS aturan CSS dan lebar halaman |
| P2-02 | Tabel tablet | PASS pada matriks sesudah QA28-01 |
| P2-03 | Logo sidebar tablet | PASS aturan CSS, pembandingan piksel BLOCKED |
| P2-04 | CTA cabang pada hero | PASS aturan CSS, pemeriksaan seluruh posisi pin NOT TESTED |
| P2-05 | Struktur detail produk saat hidrasi | PASS PHPUnit dan frontend, CLS historis NOT TESTED |
| P3-01 | Bilah operasi massal | PASS regresi frontend |
| P3-02 | Pesan duplikat keranjang kosong | PASS PHPUnit |
| P3-03 | Gambar cadangan checkout dan pesanan | PASS PHPUnit |
| P3-04 | Tanggal dashboard | PASS PHPUnit |
| P3-05 | Input tanggal WebKit | PASS regresi sumber, perangkat iOS NOT TESTED |
| P3-06 | Judul dan harga kartu katalog | PASS aturan frontend dan pengukuran lebar |

Tinjau juga P1-02 saat orientasi berubah dan layar sangat pendek. Skenario ini mengukur geometri panel dengan status lokal aktif dan offline. Pesan tidak dikirim ke penyedia eksternal.

Halaman reset menampilkan Repeat new password, sehingga tes lama yang mencari Repeat password perlu mengikuti label aktual. Pendaftaran fixture memakai kebijakan sandi terkini dan mengikuti pengalihan OTP. Registrasi dan login terverifikasi berjalan pada dua sesi berbeda. Tes chatbot lokal offline memeriksa bantuan WhatsApp tanpa membuka layanan luar. Kedua suite browser lama (`admin-sidebar.mjs` dan `animation-interaction-sweep.mjs`) kini telah lulus penuh pada ketiga mesin tanpa pengurangan cakupan tes maupun penyaringan error.

Cakupan regresi ini berasal dari QaRemediationTest dan qa-comprehensive-remediation.test.mjs. Bukti tambahan ada di matriks. Lingkungan testing memakai server loopback, penyedia pembayaran mock, gateway pembayaran nonaktif dan email array. Tidak ada pembayaran nyata. Tes lokal tidak mengukur kesiapan produksi atau operasional gudang.

## Cara mengulang perbaikan

Gunakan lingkungan testing lokal dan dua skema MySQL terpisah. Pastikan payment memakai mock, API pembayaran eksternal mati dan email memakai array. Jalankan migrasi dan seed bawaan pada skema browser kosong lalu jalankan php tests/Browser/seed.php. Skrip ini memiliki pemeriksaan nama database sebelum menyiapkan akun lokal. Bangun aset dengan npm run build dan nyalakan Laravel di loopback. Jalankan PHPUnit dengan DB_DATABASE khusus testing.

Gunakan variabel ADMIN_QA_URL, ADMIN_QA_EMAIL dan ADMIN_QA_PASSWORD seperti pada admin-sidebar.mjs. Jalankan node tests/Browser/e2e-layout-regressions.mjs untuk empat regresi halaman. Hasil akhir 3/3. Pengukuran sesudah resize menunggu font dan dua frame. Simulasi status chatbot tidak mengirim prompt. Langkah utama lainnya dapat diulang dengan npm test, npm run test:smoke, npm run test:vercel, node tests/Browser/responsive-qa.mjs dan node tests/Browser/storefront-language.mjs. Tes bahasa membutuhkan STOREFRONT_LANGUAGE_BASE. Token fixture pembayaran pending dan lunas masuk melalui STOREFRONT_QA_PENDING dan STOREFRONT_QA_PAID. Jalankan chatbot-popup-ui.mjs dengan UI_BASE_URL dan periksa jumlah tes yang dilewati.

Catatan alat lama. `admin-sidebar.mjs` dan `animation-interaction-sweep.mjs` sudah diselaraskan dan lulus penuh secara berurutan pada Chromium, Firefox dan WebKit terhadap server lokal single-threaded. Karena server `php -S` memproses satu koneksi pada satu waktu, jalankan setiap mesin secara berurutan dan tunggu `networkidle` sebelum berpindah rute atau setelah aksi keranjang yang memicu muat ulang halaman. Perintah untuk mengirim email asli, mengirim pesan sosial atau memproses pembayaran eksternal tidak dijalankan.
