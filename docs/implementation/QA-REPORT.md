# QA REPORT — Planet Shoes Purwokerto

**Tanggal QA:** 2026-12-31
**Branch:** `feature/planet-shoes-full-implementation`
**Environment:** PHP 8.4.28, Laravel 13, MySQL 8.4 (`planet_shoes_testing`), PHPUnit 12.5.50, Node v22+, Vite 7.3.8.

## 1. Ringkasan Automated Testing

| Suite | Command | Hasil |
|---|---|---|
| **Baseline PHPUnit (Fase 1)** | `php vendor/bin/phpunit --no-progress` | **648/648 lulus** (545.741 assertions) |
| **Full Regression PHPUnit (Fase 7)** | `php vendor/bin/phpunit --no-progress` | **668/671 lulus** (545.928 assertions), 3 temuan regresi |
| **Re-run pasca-fix (Fase 7)** | `php vendor/bin/phpunit AdminRegressionTest OrderNotificationEmailTest PaymentWebhookReconciliationTest ManualPaymentWorkflowTest` | **30/30 lulus** (245 assertions) — seluruh 3 temuan teratasi |
| **Frontend Unit & Contract Tests** | `npm test` | **239/239 lulus** (0 gagal) |
| **Vite Production Build** | `npm run build` | **Exit 0** (56 modul transformed) |
| **Code Style (Laravel Pint)** | `php vendor/bin/pint --test` | **0 pelanggaran** pada seluruh file baru & yang diubah (2 file pre-existing tidak disentuh: `ProductController.php`, `ProductVariant.php`) |

## 2. Cakupan Skenario End-to-End (A–H)

| Skenario | Test File | Status |
|---|---|---|
| **A** — Pembayaran QRIS statis resmi (`ID1023269523933`, `A01`), upload bukti private, approval admin, commit stok 1x | `ManualPaymentWorkflowTest::test_scenario_a_qris_upload_admin_approval_and_single_stock_commit` | Lulus |
| **B** — Pembayaran transfer bank BCA (`3580631168`), BNI (`1230184464`), BRI 1 (`6830-0101-1743-537`), BRI 2 (`0077-0114-9746-500`) | `ManualPaymentWorkflowTest::test_scenario_b_all_four_bank_transfer_methods_work` | Lulus |
| **C** — Penolakan bukti dengan alasan, histori bukti lama utuh, deadline baru 12 jam, ganti metode & upload ulang | `ManualPaymentWorkflowTest::test_scenario_c_rejection_preserves_history_grants_12h_and_allows_method_switch` | Lulus |
| **D** — Reminder jam ke-6 & jam ke-10, auto-expire jam ke-12, pelepasan reservasi stok | `ManualPaymentWorkflowTest::test_scenario_d_and_e_reminders_expiry_and_under_review_protection` | Lulus |
| **E** — Upload sebelum deadline (`under_review`) tidak otomatis expire melewati jam ke-12 | `ManualPaymentWorkflowTest::test_scenario_d_and_e_reminders_expiry_and_under_review_protection` | Lulus |
| **F** — Stok terakhir / pencegahan overselling & stok negatif, idempotensi commit stok | `StockReservationAndAuditTest` (7/7 lulus) | Lulus |
| **G** — Kegagalan API Biteship menjaga order tetap `paid`, log API aman, retry idempoten, origin per cabang, unknown webhook event | `BiteshipHardeningTest` (3/3 lulus) | Lulus |
| **H** — Pengaduan inherit `branch_id`, isolasi lintas cabang, catatan WA, retur & penukaran dengan reservasi stok pengganti & inspeksi sebelum restock | `ComplaintReturnExchangeTest` (3/3 lulus) | Lulus |
| **RBAC & Security** — Login/logout audit log, CRUD admin khusus Super Admin, anti self-lockout, isolasi bukti & retur lintas cabang, CMS QRIS/rekening Super Admin only | `RbacAndAuditSecurityTest` (3/3 lulus), `ManualPaymentWorkflowTest`, `ComplaintReturnExchangeTest`, `AdminStrictRoleSeparationTest`, `BranchIsolationTest` | Lulus |

## 3. Bug & Regresi yang Ditemukan dan Diperbaiki

1. **Bug kritis `ComplaintService::create()`** tidak mengisi `branch_id` sehingga tiket pengaduan tidak terisolasi ke cabang pemilik order → **Diperbaiki**.
2. **Bug `OrderStatusController::uploadProof()`** menghapus bukti pembayaran sebelumnya dan tidak menyimpan histori → **Diperbaiki** dengan tabel `payment_proofs` dan private storage UUID.
3. **Bug `CheckoutService`** tidak melakukan reservasi stok atomik sehingga stok terakhir rawan overselling → **Diperbaiki** dengan `quantity_reserved`, `stock_reservations`, dan `lockForUpdate()`.
4. **Regresi kontrak `resources/views/orders/show.blade.php`** menghapus baris keterangan QRIS DOIT historis → **Dipulihkan** (`npm test` 239/239 lulus).
5. **Regresi `AdminRegressionTest`** jumlah link sidebar berubah 19 → 21 (`Metode Pembayaran`, `Retur & Penukaran`) dan `ROLE_SERVICE` mendapat `admin.returns.index` → **Diperbarui**.
6. **Regresi `OrderNotificationEmailTest`** alasan penolakan email tercampur kalimat tambahan → **Diperbaiki** agar alasan dikirim murni.
7. **Regresi `PaymentWebhookReconciliationTest`** attempt `pending` yang sudah lewat `expires_at` tertandai `cancelled` bukan `expired` saat attempt baru dibuat → **Diperbaiki**.

## 4. Batasan Verifikasi Lokal

- **Biteship Live API** & **Brevo Live Email** diuji menggunakan mock/sandbox (`Http::fake()`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync` sesuai `phpunit.xml`) agar tidak membakar kuota produksi atau membuat pengiriman nyata.
- **Browser Visual / Responsive QA**: Di lingkungan tanpa server Playwright live interaktif, kontrak responsif dan aksesibilitas divalidasi melalui 239 test frontend (`tests/Frontend/*.test.mjs`, termasuk `responsive-qa`, `accessibility-wcag`, `mobile-p1`, `discount-percent`, `header-icon-alignment`). Pengujian visual langsung tetap disarankan setelah owner melakukan deploy staging/production.
- **Full PHPUnit Re-run**: Setelah perbaikan 3 kegagalan, keempat file terdampak sudah di-re-run dan lulus 30/30. Jalankan ulang `php vendor/bin/phpunit` sekali lagi di CI/staging sebelum cutover production.
