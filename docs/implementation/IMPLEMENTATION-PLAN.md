# IMPLEMENTATION PLAN — Planet Shoes Purwokerto

Seluruh pengerjaan dilakukan secara berurutan pada satu branch: **`feature/planet-shoes-full-implementation`** (berbasis `origin/main` @ `d97f51d`, yang sudah mencakup `feature/brand-address-map-instant-delivery` @ `63da3b1`). Setiap unit perubahan diuji, di-commit, dan di-push ke remote secara berkala. Tidak ada deployment production.

## Tahapan Eksekusi

### Fase 1 — Audit dan Baseline ✅ (Tahap ini)
- Verifikasi branch, worktree, environment, dan test suite baseline.
- Audit arsitektur, database, fitur (24 area), integrasi (DOIT.id, Biteship, Brevo), dan keamanan awal.
- Dokumen: `AUDIT-REPORT.md`, `TECHNICAL-BACKLOG.md`, `DATABASE-BASELINE.md`, `IMPLEMENTATION-PLAN.md`.

### Fase 2 — Fondasi Transaksi dan Inventori
- Perluas `OrderStatus`, `PaymentStatus`, `InventoryMovementType` (additive).
- Migration additive: `inventories.quantity_reserved`, `stock_reservations`, `orders.payment_deadline_at` / `expired_at` / `stock_committed_at`, `audit_logs`.
- Bangun `StockReservationService` (atomic reserve, commit idempoten tepat 1x, release saat cancel/expire).
- Bangun `AuditLogService` dan integrasikan pada aksi order, pembayaran, dan inventori.
- Integrasikan reservasi stok ke `CheckoutService`, release ke `OrderCancellationService`, dan commit ke `PaymentService`.
- Perbarui `CartService` agar menghitung stok tersedia sebagai `max(0, quantity_on_hand - quantity_reserved)`.
- Feature tests: stok terakhir/overselling, idempotensi commit stok, cancel release, audit log.

### Fase 3 — Pembayaran Manual (QRIS Statis + 4 Rekening Bank Pusat)
- Simpan file asli QRIS Planet Shoes (908x1280 JPEG dari owner, untouched) ke `public/assets/qris-planet-shoes-official.jpg`.
- Migration: `payment_methods`, `payment_proofs`, kolom tambahan pada `payments`.
- Seeder idempoten `PaymentMethodSeeder`: `manual_qris` (NMID `ID1023269523933`, A01), `manual_bca` (`3580631168`), `manual_bni` (`1230184464`), `manual_bri_1` (`6830-0101-1743-537`), `manual_bri_2` (`0077-0114-9746-500`), atas nama `Reno Satriyo Pambudi`.
- Checkout & halaman order: pilih metode, tampilkan QRIS asli atau rekening tujuan dengan tombol salin, instruksi jelas, upload bukti ke private storage dengan UUID.
- Histori bukti pembayaran (`payment_proofs`): tidak pernah menghapus bukti lama saat upload ulang.
- Verifikasi Admin: approve (cek nominal, status valid, idempoten, commit stok tepat 1x), reject (alasan wajib, deadline 12 jam baru, izinkan ganti metode, payment attempt baru hanya 1 aktif per order).
- Scheduler `payments:process-lifecycle`: reminder jam ke-6 dan ke-10 (email Brevo + notifikasi in-app), auto-expire jam ke-12 kecuali `under_review`. Rekonsiliasi manual untuk pembayaran masuk setelah expired.
- CMS Super Admin `/admin/payment-methods` (403 untuk admin cabang) + audit log.
- Pertahankan dukungan DOIT.id historis untuk lookup & rekonsiliasi.

### Fase 4 — Biteship dan Pengiriman
- Verifikasi & perkuat origin cabang (`purwokerto`: `-7.416791134734331, 109.24327861071106`; `purbalingga`: `-7.390294135230141, 109.36816395089798`), instant delivery Purwokerto aktif / Purbalingga nonaktif.
- Tambah `shipment_api_logs` (redacted request/response) dan `destination_snapshot` / `actual_shipping_cost` pada `shipments`.
- Tambah tombol retry shipment idempoten & tampilan log API aman di halaman Admin Shipments/Orders.
- Perjelas penanganan unknown webhook event pada `ShippingWebhookController`.

### Fase 5 — Pengaduan, Retur, dan Penukaran
- Perbaiki `ComplaintService::create()` mengisi `branch_id` + `order_item_id`, branch-scope `supportUsers()`.
- Tambah dukungan catatan konsultasi WhatsApp terstruktur + nomor WA CS pusat yang dikelola CMS.
- Bangun `return_policies`, `return_requests`, `return_items`, `return_inspections` & `ReturnExchangeService`:
  - Prioritas kebijakan: hukum/hak konsumen → pusat → kategori → cabang → inspeksi fisik.
  - Alur: pengajuan → review Admin → setuju/tolak → instruksi kirim balik → diterima cabang → inspeksi fisik → selesai.
  - Penukaran: pilih varian pengganti, cek & reservasi stok pengganti, hitung selisih harga, pengiriman pengganti, histori.
  - Barang retur tidak masuk stok tersedia sebelum inspeksi disetujui.
  - Refund hanya dicatat manual oleh Admin (tidak ada auto-refund storefront).

### Fase 6 — CMS, Keamanan, dan Laporan
- Kelola akun Admin & role cabang untuk Super Admin (`/admin/settings/roles`).
- Audit log viewer di Admin (`/admin/settings/activity`) terintegrasi dengan `audit_logs` + logging login/logout.
- Perketat `User::belongsToBranch()` & audit semua endpoint lintas cabang.
- Perluas Dashboard Keuangan & Operasional + Laporan (breakdown metode/status pembayaran, cabang, shipment bermasalah, pengaduan/retur/penukaran, stok).
- Security test suite: IDOR, branch isolation, CSRF, XSS, SQLi, mass assignment, file upload, privilege escalation.

### Fase 7 — Full QA Lokal
- Feature/integration tests Skenario A–H untuk 4 role (Customer, Super Admin, Admin Purwokerto, Admin Purbalingga).
- Browser & responsive check (mobile kecil, mobile standar, tablet, laptop, desktop) + Vite build + Laravel Pint.
- Perbaiki semua bug blocker/critical/regression dan uji ulang.

### Fase 8 — Finalisasi dan Handover
- Source code review menyeluruh.
- Buat 11 dokumen handover wajib di `docs/implementation/`.
- Pastikan working tree bersih, seluruh commit ter-push ke `feature/planet-shoes-full-implementation`.
- Susun laporan final 18 poin sesuai spesifikasi prompt.
