# Planet Shoes Full Revision, QA & Security Report

## 1. Ringkasan pekerjaan

Pekerjaan dilakukan pada branch `fix/planet-shoes-full-qa-security-shipping-email-order-status`, berawal dari `origin/main` commit `bf6bd1e`. Perbaikan mencakup alur detail/verifikasi pembayaran, isolasi cabang admin, kestabilan fixture shipping, interaksi galeri grayscale pada perangkat sentuh, dan smoke test CMS. Implementasi terakhir sebelum laporan ini adalah `986a343`; laporan dan bukti visual ditambahkan sebagai commit dokumentasi sesudahnya.

Tidak ada perubahan pada website production, database production, email nyata, ataupun pesanan/pembayaran nyata.

## 2. Commit dan branch

| Commit | Perubahan |
|---|---|
| `43f7811` | Membuat fixture ETA Instant deterministik |
| `4a06bfc` | Menolak akses cabang untuk admin operasional tanpa cabang |
| `83fdeda` | Memperbaiki detail pesanan dan workflow verifikasi pembayaran |
| `4bd4dab` | Menambahkan interaksi reveal warna galeri untuk layar sentuh |
| `c66df30` | Menggunakan sentinel branch valid dan memperbaiki fixture test terdampak |
| `986a343` | Smoke test 31 halaman utama CMS |

Branch tersebut dibuat dari `origin/main` (`bf6bd1e`) dan tidak melakukan commit ke `main`.

## 3. File yang diubah

**Aplikasi:** `app/Http/Controllers/Admin/OperationsController.php`, `app/Http/Controllers/Admin/PaymentController.php`, `app/Http/Controllers/Storefront/OrderStatusController.php`, `app/Models/User.php`, `app/Services/Branch/BranchScope.php`, `routes/admin.php`, `resources/css/interactions.css`, `resources/js/home-interactions.js`, `resources/views/admin/payments/index.blade.php`, `resources/views/admin/payments/show.blade.php`, dan `resources/views/orders/detail.blade.php`.

**Test:** `tests/Feature/AdminAccessTest.php`, `AdminMenuSmokeTest.php`, `AdminShipmentListingTest.php`, `AdminStrictRoleSeparationTest.php`, `AdminSystemTest.php`, `BiteshipJntCargoAndEtaTest.php`, `BiteshipOriginRecoveryTest.php`, `ComplaintTicketTest.php`, `ManualPaymentWorkflowTest.php`, `PaymentAmountContractTest.php`, serta `tests/Frontend/instagram-gallery.test.mjs`.

**Bukti dan laporan:** file ini dan gambar di `docs/QA/full-revision-evidence/`.

`package-lock.json` memiliki perubahan lokal pengguna sebelum pekerjaan ini; file tersebut tidak di-stage, tidak di-commit, dan tetap dipertahankan.

## 4. Pembayaran dan timeline pesanan

Halaman detail pelanggan membedakan status pembayaran dari status pesanan, menggunakan snapshot transaksi dan data database untuk item, alamat, ongkir, diskon, total, serta histori. Fallback timeline tidak lagi menganggap semua pembayaran sebagai “Menunggu pembayaran” ketika bukti sudah dikirim untuk verifikasi. Riwayat tidak ditulis ulang untuk transaksi lama.

## 5. Bukti pembayaran admin

CMS memiliki detail pembayaran dan pencarian/filter yang relevan. Bukti ditayangkan melalui endpoint privat terotorisasi dengan pembatasan cabang, bukan URL storage publik; preview gambar, lightbox/zoom dan unduh tetap melewati otorisasi. Upload bukti tidak otomatis mengubah pembayaran menjadi lunas. Workflow persetujuan dan penolakan mempertahankan alasan penolakan untuk pelanggan.

## 6. J&T Cargo

Test Biteship memverifikasi pemetaan courier/service dan rate J&T Cargo saat memenuhi syarat. Test menggunakan HTTP fake; koneksi/rate live dari Biteship tidak diuji karena memerlukan kredensial dan layanan eksternal.

## 7. Instant

Test menghitung kelayakan Instant berdasarkan cabang, koordinat, radius, dan jam operasi dengan waktu test deterministik. Test CMS konfigurasi Instant juga termasuk dalam suite penuh. Ketersediaan aktual bergantung pada konfigurasi cabang dan waktu operasional di deployment.

## 8. Email Brevo

Test service Brevo dan job transactional lulus menggunakan HTTP fake. Ini memverifikasi payload, penanganan respons/error, dan alur queue tanpa mengirim email nyata. Penerimaan email QA melalui akun Brevo tidak diverifikasi.

## 9. Grayscale responsif

Galeri tetap grayscale pada perangkat sentuh sampai gambar dipilih; tap pertama mengungkap warna tanpa menavigasi, sementara aktivasi keyboard tetap dapat digunakan. Test frontend dan browser mobile memverifikasi perilaku tersebut.

## 10. QA frontend

`npm test`: **241/241 lulus**. `npm run build`: **berhasil**, Vite menyelesaikan build produksi. Browser lokal worktree merespons HTTP 200. Screenshot mobile menunjukkan state sebelum/sesudah tap; cookie banner masih terlihat pada capture dan menutupi sebagian konten.

## 11. QA backend

Suite PHPUnit serial penuh: **678 test, 546.045 assertions, lulus**. Eksekusi serial dipakai karena test menggunakan database MySQL bersama dan `RefreshDatabase`.

## 12. QA CMS

Test CMS pada suite mencakup pembayaran/verifikasi, pemisahan role dan cabang, daftar pengiriman, katalog/inventori, support/complaint, Instant, serta operasi terkait. `AdminMenuSmokeTest` berhasil membuka **31/31 halaman utama CMS** dengan akun super-admin. Kelas yang sebelumnya gagal setelah hardening kini lulus. Route GET detail/form yang membutuhkan identifier serta semua tindakan CRUD belum seluruhnya dilalui manual melalui browser.

## 13. QA integrasi

Test integrasi Biteship/J&T Cargo, Instant, DOIT amount contract, dan Brevo menggunakan fake/stub lokal. Ini menguji kontrak aplikasi, bukan ketersediaan atau penerimaan layanan pihak ketiga secara live. Tidak ada pembayaran, shipment, atau email riil yang dibuat.

## 14. Security assessment

Review sebelumnya menemukan bahwa user operasional tanpa `branch_id` dapat menerima scope tidak terbatas. Perbaikannya membatasi user tersebut ke sentinel branch yang tidak ada serta mempertahankan penolakan otorisasi. Regression test isolasi cabang lulus. Scan Semgrep pada tujuh file aplikasi yang berubah tidak menghasilkan temuan. `composer audit` tidak menemukan advisori; `npm audit --omit=dev` menemukan **0 vulnerabilities**.

Semgrep yang dijalankan terbatas pada file aplikasi yang berubah. OWASP ZAP tidak tersedia di environment dan tidak dijalankan. Tidak dilakukan exploit/destructive testing, scan production, atau pengujian dengan data nyata.

## 15. Temuan, severity, dan remediation

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | 🟠 HIGH | `app/Services/Branch/BranchScope.php` | 61-63 | User operasional tanpa cabang sebelumnya dapat menerima scope lintas cabang; kini diberi scope sentinel `0` dan akses tetap ditolak oleh pemeriksaan otorisasi. Regression test lulus. | 9/10 |

Temuan tersebut **sudah diperbaiki**. Scan Semgrep saat ini tidak melaporkan temuan tambahan. Penilaian ini terbatas pada pemeriksaan yang disebutkan dan bukan klaim bahwa aplikasi aman 100%.

## 16. Hasil test PASS / FAIL / BLOCKED

| Area | Status | Bukti |
|---|---|---|
| PHPUnit seluruh suite | **PASS** | 678 test, 546.045 assertions |
| Frontend | **PASS** | 241/241 test |
| Build produksi | **PASS** | `npm run build` selesai |
| Payment/detail/proof workflow | **PASS** | Feature tests termasuk `ManualPaymentWorkflowTest` dan full suite |
| Branch isolation | **PASS** | `AdminStrictRoleSeparationTest` dan full suite |
| Halaman utama CMS | **PASS** | `AdminMenuSmokeTest`: 31/31 route |
| Shipping/Instant/Brevo kontrak aplikasi | **PASS** | Test dengan HTTP fake |
| Composer/npm dependency audit | **PASS** | Tidak ada advisori; 0 npm vulnerabilities produksi |
| Semgrep | **PASS** | 0 temuan pada 7 file aplikasi yang dipindai |
| Temuan HIGH branch scope | **PASS - fixed** | Perbaikan dan regression test |
| Penetration test ZAP | **BLOCKED** | ZAP tidak tersedia; tidak dijalankan |
| Pengiriman email Brevo nyata | **BLOCKED** | Tidak ada persetujuan/kredensial untuk mengirim email |
| Rate shipping provider live | **BLOCKED** | Memerlukan kredensial dan layanan eksternal |
| Browser click-through semua detail/form/action CMS | **BLOCKED** | Smoke test halaman utama lulus; semua route detail dan tindakan belum dijalankan manual |
| Temuan test yang belum terselesaikan | **FAIL: none** | Suite penuh lulus |

Kegagalan sebelumnya diperbaiki tanpa melonggarkan isolasi cabang: sentinel negatif diganti karena kolom database unsigned, fixture admin/support diberi cabang dan data yang sesuai, waktu operasi Instant dibuat deterministik, dan test DOIT mengaktifkan opt-in khusus test.

## 17. Screenshot bukti

Gambar berikut berasal dari browser lokal worktree, bukan production. State mobile pertama grayscale; setelah tap, gambar aktif berwarna. Screenshot desktop adalah capture konteks storefront dan tidak membuktikan workflow pembayaran.

![Galeri mobile sebelum tap pertama](full-revision-evidence/touch-grayscale-before-mobile.png)

![Galeri mobile setelah tap pertama](full-revision-evidence/touch-grayscale-after-first-tap-mobile.png)

![Storefront desktop lokal](full-revision-evidence/storefront-desktop-full-page.png)

Belum ada screenshot browser khusus halaman admin detail bukti pembayaran; alur tersebut diverifikasi melalui feature tests.

## 18. Risiko yang belum terselesaikan

- Integrasi live Biteship, J&T Cargo, Instant dan Brevo belum diverifikasi.
- OWASP ZAP/DAST dan pengujian manual menyeluruh terhadap seluruh menu CMS belum dilakukan.
- Domain `planet_shoes_purwokerto.test` pada environment tercatat menunjuk ke project path lain; worktree ini tersedia melalui domain worktree khusus yang merespons HTTP 200. Validasi browser memakai environment lokal worktree, bukan production.
- Data katalog pada screenshot desktop lokal tidak terisi; screenshot tersebut hanya konteks tampilan.

## 19. Rekomendasi deployment

Jalankan regression suite pada staging dengan database salinan yang aman, verifikasi konfigurasi branch dan role, lakukan smoke test seluruh menu CMS, dan uji Biteship/Brevo dengan akun serta penerima QA yang telah disetujui. Periksa konfigurasi private storage dan akses bukti, backup database staging, lalu ikuti prosedur release/migrasi normal. Jangan mengaktifkan integrasi live atau mengirim email/pesanan sampai pemilik sistem menyetujui kredensial dan penerima pengujian.

## 20. Batas perubahan

Branch ini belum di-merge dan tidak mengubah `main`. Tidak ada database production yang dihapus/di-reset, deployment, pembelian, pembayaran, shipment, ataupun email nyata. Branch siap untuk push dan Pull Request menuju `main`; merge tetap keputusan maintainer.
