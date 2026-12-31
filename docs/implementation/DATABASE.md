# DATABASE GUIDE — Planet Shoes Purwokerto

## Ringkasan Migration Baru (Additive)

Seluruh perubahan skema pada branch `feature/planet-shoes-full-implementation` bersifat **additive** (tidak mengubah atau menghapus migration lama):

1. `2027_01_01_000001_create_stock_reservations_and_audit_logs.php`
   - Menambah `inventories.quantity_reserved` (unsigned integer default `0`).
   - Menambah `orders.payment_deadline_at`, `orders.expired_at`, `orders.stock_committed_at`.
   - Membuat tabel `stock_reservations` (order/exchange reservation lifecycle).
   - Membuat tabel `audit_logs` (immutable audit ledger lintas modul).
2. `2027_01_01_000002_create_manual_payment_methods_and_proofs.php`
   - Membuat tabel `payment_methods` (konfigurasi terpusat QRIS + 4 rekening bank).
   - Membuat tabel `payment_proofs` (histori bukti pembayaran, tidak pernah menghapus bukti lama).
   - Menambah kolom pada `payments`: `payment_method_id`, `method_snapshot`, `reminder_6h_sent_at`, `reminder_10h_sent_at`, `rejected_at`, `late_payment_flag`, `reconciled_by`, `reconciled_at`, `reconciliation_note`.
3. `2027_01_01_000003_add_shipment_api_logs_and_snapshots.php`
   - Menambah `shipments.destination_snapshot` dan `shipments.actual_shipping_cost`.
   - Membuat tabel `shipment_api_logs` (riwayat request/response Biteship ter-redaksi).
4. `2027_01_01_000004_create_returns_exchanges_and_store_settings.php`
   - Membuat tabel `store_settings` (mis. `support_whatsapp_number`).
   - Menambah `complaints.order_item_id`, `complaints.whatsapp_consultation_notes`, `complaints.last_whatsapp_contact_at`.
   - Membuat tabel `return_policies`, `return_requests`, `return_items`, `return_inspections`.

## Invarian Data & Konsistensi

- **Stok tersedia (`availableQuantity`)**: `max(0, quantity_on_hand - quantity_reserved)`.
- **Stok fisik tidak boleh `< 0`** dan tidak boleh `< quantity_reserved`.
- **Commit stok order**: Dilindungi oleh `orders.stock_committed_at` + pengecekan ledger `inventory_movements` di dalam `DB::transaction()` + `lockForUpdate()`.
- **Snapshot historis**: `payments.method_snapshot`, `shipments.origin_snapshot`, dan `shipments.destination_snapshot` tidak berubah ketika admin mengedit rekening bank, koordinat cabang, atau pelanggan mengedit alamat tersimpan.
- **Histori bukti pembayaran**: Setiap unggahan membuat baris baru di `payment_proofs` dengan UUID filename pada disk `local` private.
- **Isolasi cabang**: Setiap tabel operasional (`products`, `product_variants`, `inventories`, `inventory_movements`, `orders`, `payments`, `payment_proofs`, `shipments`, `shipment_api_logs`, `stock_reservations`, `complaints`, `return_requests`, `audit_logs`) memiliki `branch_id` dan di-index untuk query scoping cepat.

## Rollback

Setiap migration memiliki `down()` yang aman untuk rollback skema saat pengujian lokal. Di production, selalu lakukan backup database penuh sebelum menjalankan `php artisan migrate` (lihat [BACKUP-RESTORE.md](BACKUP-RESTORE.md)).
