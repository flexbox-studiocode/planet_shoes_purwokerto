# PR 80 staging verification

Public staging was blocked before HTTP. See the local staging follow-up below for the separate dummy-data run.

## Revision and environment

- PR 80 was already merged at the start of this run. Its source branch is fix/customer-pages-responsive-audit at ee2ca53.
- The fetched main revision d8e792e contains the PR 80 merge 54e28b2 and the subsequent security changes from PR 79. The source branch at ee2ca53 lacks the shared AI transport and email and checkout hardening from PR 79. Verify a staging build containing both sets of changes before interpreting the results.
- The repository identifies https://test.planetshoes.id as the Coolify staging origin. The deployed revision could not be verified. No merge, deployment, provider traffic, payment, mail or customer mutation was initiated by this check.

## Staging evidence

The host resolved. Normal certificate verification remained enabled. No HTTP status was available for either /up or /katalog. Requests were restricted to the documented staging origin. No credentials, cookies or customer records were collected.

| Client | Observation |
| --- | --- |
| Chrome with Playwright | ERR_SSL_VERSION_OR_CIPHER_MISMATCH on both paths |
| Firefox with Playwright | SSL_ERROR_UNKNOWN on both paths |
| WebKit with Playwright | SSL connect error on both paths |
| Node HTTPS | TLS handshake failure on /up |
| Windows curl | Schannel handshake error on / |

The evidence locates the failure before the HTTP response. It does not identify the faulty component. No authenticated Coolify session or staging shell was available to inspect the domain mapping, certificate and application logs. A successful static preview would not establish the status of the Laravel deployment.

| Requested check | Staging result | Evidence still required |
| --- | --- | --- |
| Five AI clients | Blocked | Confirm the deployed revision, PHP cURL, staging DNS resolution, proxy policy and TLS results for each configured sandbox connection. Record only provider and outcome. |
| Browser rendering | Blocked | Confirm actual storefront and admin pages load and display synthetic product labels as text. Verify the dummy search value remains intact in the admin field. |
| Parallel checkout and email change, OTP delivery | Blocked | Confirm a staging-only database, mock payments, fake shipping and controlled test inbox. With synthetic accounts verify one order per cart, one accepted email change, delivery to the winning address and successful verification. Record counts only. |

## Supplementary local results

At ee2ca53, node --test tests/Frontend/responsive-qa.test.mjs passed 9 of 9 tests. The command node --test tests/Browser/responsive-qa.mjs passed 2 of 2 suites across Chrome, Firefox and WebKit in 45.1 seconds. These exercises use the local preview and synthetic layout fixtures. They do not cover staging HTML, outbound AI connectivity, concurrency over HTTP or OTP delivery. No application regression was confirmed by these local checks.

Resume with the correct staging URL and authorized access to the isolated staging service and controlled mail sink. Restore the HTTPS path first and record the deployed SHA. Keep production excluded.

## Pengujian lanjutan di staging lokal

Staging publik masih gagal saat negosiasi TLS. Pengujian berikut memakai instance Laravel lokal yang terisolasi. PR #80 sudah digabung sebelum sesi ini. Untuk menyertakan kolom kata sandi dan transaksi dari PR #79, pengujian integrasi menggunakan snapshot main d8e792e ditambah perubahan JavaScript 00f8b5e. Hash file JavaScript di kedua worktree sama. Commit perbaikan di-push ke branch asal PR #80. Tidak ada merge baru atau deploy ke produksi.

### Lingkungan dan data

- PHP 8.4 dengan cURL, dua server HTTP independen di loopback, MySQL 8.4 khusus QA, sesi dan antrean database, aset Vite hasil build, serta Mailpit untuk SMTP dan pembacaan kotak masuk lokal.
- Laravel memakai APP_ENV=local karena penyedia pengiriman tiruan hanya diizinkan dalam mode local atau testing. PHPUnit memakai skema testing lain pada instance MySQL yang sama. Ini tidak mereplikasi reverse proxy atau beberapa node di staging publik.
- Seluruh pelanggan, admin, wilayah, produk, dan alamat merupakan data sintetis. Brevo dan pembayaran eksternal dinonaktifkan. Tidak ada kredensial, jawaban OTP, cookie atau tautan pesanan dalam laporan ini.

### Koneksi klien AI

Pemeriksaan memakai endpoint HTTPS bawaan masing-masing klien. Untuk setiap host, proses lokal mengambil opsi cURL dari ChatbotHttp, memeriksa pemetaan DNS, lalu membuka koneksi dengan CURLOPT_CONNECT_ONLY. Nama TLS asli dan verifikasi sertifikat tetap aktif. CA menggunakan berkas trust lokal khusus proses pengujian. Opsi proxy aplikasi diperiksa dengan konfigurasi lokal. Tidak ada permintaan API terautentikasi, penggunaan token, atau inferensi model.

| Klien | DNS dan pemetaan IP | Verifikasi TLS | Byte permintaan HTTP |
| --- | --- | --- | --- |
| OpenAI | Lulus | Lulus | 0 |
| Gemini | Lulus | Lulus | 0 |
| Claude | Lulus | Lulus | 0 |
| DeepSeek | Lulus | Lulus | 0 |
| OpenAI Compatible, endpoint bawaan OpenRouter | Lulus | Lulus | 0 |

Kelima koneksi menghasilkan kode cURL 0 dan verifikasi sertifikat 0. Angka ini membuktikan konektivitas dari komputer QA. Kredensial penyedia, kuota, pengaturan proxy hosting dan jaringan container publik masih di luar cakupan.

### Browser dan perbaikan

Playwright membuka halaman Laravel yang sebenarnya di Chromium, Firefox dan WebKit dengan aset lokal dan JavaScript aktif. Label produk dummy berisi karakter khusus terlihat sebagai teks di halaman produk dan tabel Admin. Nilai filter produk serta pencarian pesanan dengan tanda baca tetap utuh. Profil pelanggan dapat dibuka pada lebar 390 dan 1366 piksel tanpa overflow horizontal dokumen. Pengujian hanya mencakup konteks dan tampilan yang disebutkan.

| Langkah | Sebelum | Sesudah |
| --- | --- | --- |
| Ubah email, isi kata sandi dummy lalu tekan Batal | Email dipulihkan tetapi kata sandi tetap terisi di ketiga mesin browser. Tes regresi gagal 3 dari 3. | Email dipulihkan dan panjang nilai kata sandi 0 di ketiga mesin. Tes regresi lulus 3 dari 3. |

Handler reset di resources/js/account-hub.js kini mengosongkan kolom current_password dalam formulir profil bila kolom itu tersedia. Formulir lama tanpa kolom ini tetap dapat dibatalkan. Jalankan node --test tests/Browser/profile-reset.mjs untuk mengulang tes dengan fixture terisolasi. Fixture memuat modul yang sama dengan halaman Laravel. Pengujian penuh juga diulang melalui login pelanggan serta Admin di aplikasi lokal. Skrip browser memilih cabang toko sebelum mengisi formulir agar dialog kunjungan pertama tidak menutup kolom login.

### Checkout paralel dan OTP Mailpit

Gunakan keranjang berisi satu item dan akun terpisah untuk setiap pasangan. Dua klien HTTP menyalin sesi login dan token CSRF yang sama, menunggu di titik sinkronisasi lalu mengirim ke dua proses PHP berbeda. Pengujian mengikuti middleware HTTP, validasi, transaksi, dan antrean Laravel. Satu upaya persiapan login memperoleh HTTP 429 sebelum pengiriman pasangan. Pengujian dilanjutkan setelah jendela pembatasan berakhir tanpa menonaktifkan pembatasan.

| Skenario | Hasil dari 10 pasang per skenario |
| --- | --- |
| Checkout bersamaan dengan keranjang, alamat dan token yang sama | 10 pesanan untuk 10 pelanggan unik, satu baris berjumlah satu per pesanan. Semua keranjang kosong sesudahnya. Semua tarif simulasi. Tidak ada pembayaran. |
| Dua pengajuan email berbeda untuk akun yang sama | 10 pengalihan ke verifikasi dan 10 respons validasi 422 di kolom email. |
| Antrean database → SMTP → Mailpit → verifikasi HTTP | 10 email OTP, masing-masing satu untuk tujuan yang diterima dan nol untuk tujuan yang ditolak. Kode dari Mailpit diajukan ke formulir verifikasi. MySQL mengonfirmasi 10 alamat baru terverifikasi dan 10 kode terpakai. Antrean kosong, nol job gagal. |

Kedua respons checkout bisa berupa HTTP 302. Hasil ditentukan lewat tujuan pengalihan dan jumlah pesanan tersimpan. Pengujian ini mencakup dua permintaan serentak per putaran. Pengiriman OTP ke penyedia email publik, beban berkepanjangan dan transaksi uang asli berada di luar cakupan.

### Regresi

- npm run build berhasil. npm test lulus 182 dari 182 tes.
- node --test tests/Browser/responsive-qa.mjs lulus dua tes lintas mesin.
- PHPUnit lulus 332 tes dengan 543841 assertion. Pengujian ulang terarah untuk batas keamanan, OTP dan checkout lulus 35 tes dengan 227 assertion.
- Pengujian integrasi di atas berlaku untuk snapshot gabungan yang sudah ada pada main dengan perbaikan reset. Branch asal PR #80 sendiri belum memuat backend dari PR #79. Laporan ini tidak menandakan kelulusan staging publik atau izin rilis produksi.
