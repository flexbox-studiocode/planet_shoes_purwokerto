# CHANGELOG — `feature/planet-shoes-full-implementation`

Semua perubahan berada pada satu branch `feature/planet-shoes-full-implementation` (berbasis `origin/main` @ `d97f51d`).

## Fase 1 — Audit dan Baseline
- Audit menyeluruh arsitektur, database, 24 area fitur, integrasi eksternal (DOIT.id, Biteship, Brevo), dan keamanan awal.
- Dokumentasi: `AUDIT-REPORT.md`, `TECHNICAL-BACKLOG.md`, `DATABASE-BASELINE.md`, `IMPLEMENTATION-PLAN.md`.

## Fase 2 — Fondasi Transaksi dan Inventori
- Perluasan enum `OrderStatus` (`payment_under_review`, `payment_rejected`, `paid`, `expired`), `PaymentStatus` (`under_review`, `rejected`), dan `InventoryMovementType` (`order_reservation`, `order_reservation_release`, `return_restock`, `exchange_reservation`, `exchange_deduction`, `exchange_release`).
- Pembaruan `StatusPresentation` untuk seluruh status baru.
- Migration `2027_01_01_000001_create_stock_reservations_and_audit_logs`: `inventories.quantity_reserved`, `orders.payment_deadline_at`, `orders.expired_at`, `orders.stock_committed_at`, tabel `stock_reservations`, dan tabel `audit_logs`.
- Implementasi reservasi stok atomik (`reserveForOrder`, `reserveForExchange`, `commitExchangeReservation`, `releaseReservation`, `releaseReservationsForOrder`) dan idempotent stock commit di `InventoryService`.
- Implementasi `AuditLogService` dengan redaksi otomatis field sensitif.
- Integrasi ke `CheckoutService` (deadline 12 jam + reservasi atomik), `CartService` (stok tersedia = on-hand − reserved), dan `OrderCancellationService` (pelepasan reservasi + audit log).

## Fase 3 — Pembayaran Manual & QRIS Statis
- Penambahan asset QRIS resmi asli tanpa crop/kompresi: `public/assets/qris-planet-shoes-official.jpg` (908×1280 JPEG, NMID `ID1023269523933`, Terminal `A01`).
- Migration `2027_01_01_000002_create_manual_payment_methods_and_proofs`: tabel `payment_methods`, `payment_proofs`, dan kolom snapshot/reminder/rekonsiliasi pada `payments`.
- Seeder idempoten `PaymentMethodSeeder` (QRIS + BCA + BNI + BRI 1 + BRI 2 a.n. `Reno Satriyo Pambudi`) didaftarkan di `DatabaseSeeder`.
- `PaymentService`: single active payment attempt, immutable `method_snapshot`, upload bukti ke disk private `local` dengan UUID filename & MIME check asli (histori bukti tidak pernah dihapus), approval idempoten dengan verifikasi nominal + commit stok 1x, rejection dengan alasan wajib + deadline baru 12 jam + izin ganti metode, serta rekonsiliasi manual pembayaran terlambat.
- Command & scheduler `payments:process-lifecycle` (setiap 15 menit): reminder jam ke-6 dan ke-10, auto-expire jam ke-12 kecuali status `under_review`.
- CMS Super Admin `/admin/payment-methods` (`PaymentMethodController`), HTTP `403` untuk admin cabang.
- Pembaruan tampilan checkout/status order (`resources/views/orders/show.blade.php`) dengan QRIS resmi, tombol salin rekening, instruksi jelas, dan histori bukti; pembaruan `resources/views/admin/payments/index.blade.php`.
- Integrasi historis DOIT.id dipertahankan untuk lookup & rekonsiliasi.

## Fase 4 — Biteship & Pengiriman
- Migration `2027_01_01_000003_add_shipment_api_logs_and_snapshots`: `shipments.destination_snapshot`, `shipments.actual_shipping_cost`, dan tabel `shipment_api_logs`.
- Logging API Biteship aman (redacted) di `BiteshipShipmentService`, snapshot origin & destination lengkap, dan penyimpanan biaya aktual (`actual_shipping_cost`).
- Endpoint & UI retry idempoten (`admin.orders.shipment.retry`) serta sinkronisasi tracking (`admin.shipments.sync`).
- Penanganan eksplisit `unknown_event` pada `ShippingWebhookController`.

## Fase 5 — Pengaduan, Retur, dan Penukaran
- Perbaikan bug kritis `ComplaintService::create()` agar mengisi `branch_id` dari order/cabang aktif serta menyimpan `order_item_id`.
- Branch-scoping `ComplaintController::supportUsers()` dan penambahan catatan konsultasi WhatsApp manual terstruktur.
- Migration `2027_01_01_000004_create_returns_exchanges_and_store_settings`: `store_settings`, perluasan `complaints`, tabel `return_policies`, `return_requests`, `return_items`, `return_inspections`.
- Implementasi `ReturnExchangeService`: resolusi kebijakan prioritas (hukum → pusat → kategori → cabang → inspeksi), reservasi stok pengganti, selisih harga, restock hanya setelah inspeksi fisik disetujui (`is_resellable && restock_approved`), dan pencatatan refund manual Admin (tanpa auto-refund storefront).
- Routes & UI customer (`/akun/retur`) dan admin (`/admin/returns`, `/admin/returns/policies`).

## Fase 6 — CMS, Keamanan, dan Laporan
- Audit log login & logout admin (`Admin\AuthController`).
- CRUD kelola akun Admin & hak akses cabang untuk Super Admin (`/admin/settings/roles`) dengan pencegahan self-lockout dan audit log.
- Integrasi `audit_logs` ke halaman log aktivitas (`/admin/settings/activity`).
- Perluasan Dashboard (`under_review`, `rejected`, `expired`, `shipmentsFailed`, `openComplaints`, `openReturns`, `reservedUnits`) dan Laporan (`paymentCounts`, `branchBreakdown` untuk Super Admin).

## Fase 7 — Full QA Lokal
- Penambahan feature test suites: `StockReservationAndAuditTest`, `ManualPaymentWorkflowTest`, `BiteshipHardeningTest`, `ComplaintReturnExchangeTest`, `RbacAndAuditSecurityTest`.
- Pembaruan `CheckoutFlowTest` untuk memvalidasi reservasi stok 2/5 (available 3) saat checkout.
- Perbaikan baris metadata DOIT QRIS pada `resources/views/orders/show.blade.php` agar tetap kompatibel dengan kontrak frontend.
