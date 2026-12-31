# DATABASE BASELINE — Planet Shoes Purwokerto

**Engine:** MySQL 8.4 (lokal via `lerd-mysql`) / SQLite in-memory (test suite PHPUnit jika dikonfigurasi).
**Jumlah migration baseline:** 45 file (`0001_01_01_000000` s.d. `2026_12_31_000005`).

## Kelompok Tabel Existing

### Inti Sistem & Multi-Cabang
- `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`
- `branches` (sudah memiliki `code`, `latitude`, `longitude`, `instant_delivery_*`, koordinat resmi Purwokerto `-7.416791134734331, 109.24327861071106` & Purbalingga `-7.390294135230141, 109.36816395089798`).

### Katalog & Inventori
- `categories` (hierarki `parent_id`, global)
- `brands` (global)
- `products` (`branch_id`, `softDeletes`/trash, `sort_slot`)
- `product_variants` (`branch_id`, `weight_grams`, unique SKU per cabang)
- `product_images` (`is_active`, color metadata)
- `inventories` (`branch_id`, unique `product_variant_id`, `quantity_on_hand` — **belum ada `quantity_reserved`**)
- `inventory_movements` (`branch_id`, audit delta stok)

### Pelanggan, Wilayah & Membership
- `customers`, `customer_password_reset_tokens`, `customer_addresses` (dengan koordinat GPS + metadata lokasi)
- `customer_email_verifications` (OTP + delivery status), `customer_deletion_requests`, `customer_notifications`
- `provinces`, `regencies`, `districts`, `villages`
- `membership_applications`, `membership_histories`, `member_benefit_programs`, `member_benefit_claims`
- `loyalty_settings`, `loyalty_points_entries`

### Transaksi, Pembayaran & Pengiriman
- `carts` (`branch_id`, `customer_id`), `cart_items`
- `promotions` (`branch_id`, `applies_to_all_branches`, kuota atomik), `promotion_usages`
- `orders` (`branch_id`, `branch_code`, `order_number`, `access_token`, `shipping_rate_snapshot`, `policy_*`)
- `order_items` (`product_variant_id`, snapshot harga/nama/SKU/size/color)
- `order_status_histories`
- `payments` (`branch_id`, `provider`, `method`, `provider_reference`, `amount`, `status`, `instructions`, `metadata`, `proof_path`, `expires_at`, `approved_by`, `approved_at`, `rejection_reason`)
- `payment_notifications` (unique `provider_event_id`)
- `shipments` (`branch_id`, `origin_snapshot`, `biteship_order_id`, `tracking_id`, `waybill_id`, `creation_status`, `creation_attempts`, `handover_proof_*`)
- `shipment_tracking_histories`
- `shipping_webhook_events`

### Konten, Pengaduan, Ulasan & AI
- `banners` (`branch_id`), `events` (`branch_id`), `event_images`, `certificates`, `reviews` (`softDeletes`, `customer_id`)
- `complaints` (`branch_id` nullable — **bug: belum diisi saat create**), `complaint_messages`, `complaint_attachments`
- `chatbot_settings`, `chatbot_knowledge_entries`, `chatbot_conversations`, `chatbot_messages`

## Perubahan Skema Terencana (Additive Only)

| Fase | Tabel / Kolom Baru | Tujuan |
|---|---|---|
| Fase 2 | `inventories.quantity_reserved` (unsignedInteger default 0) | Pelacakan stok yang sedang direservasi secara atomik. |
| Fase 2 | `stock_reservations` | Reservasi stok per order & variant (`status`: `reserved`, `committed`, `released`, `expired`, `expires_at`, `committed_at`, `released_at`). |
| Fase 2 | `orders.payment_deadline_at`, `orders.expired_at`, `orders.stock_committed_at` | Batas bayar 12 jam, waktu expire, dan jaminan commit stok tepat 1x. |
| Fase 2 | `audit_logs` | Ledger audit terpusat immutable lintas modul (actor, role, branch_id, action, auditable, old/new redacted, ip, user_agent, source). |
| Fase 3 | `payment_methods` | Konfigurasi metode pembayaran manual pusat (`manual_qris`, `manual_bca`, `manual_bni`, `manual_bri_1`, `manual_bri_2`), dikelola Super Admin. |
| Fase 3 | `payment_proofs` | Histori lengkap setiap upload bukti transfer (`status`: `submitted`, `approved`, `rejected`, `storage_path`, `mime_type`, `original_filename`, `size`, `reviewed_by`, `reviewed_at`, `rejection_reason`). |
| Fase 3 | Kolom pada `payments`: `payment_method_id`, `method_snapshot` (JSON), `reminder_6h_sent_at`, `reminder_10h_sent_at`, `rejected_at`, `late_payment_flag`, `reconciled_by`, `reconciled_at`, `reconciliation_note` | Snapshot rekening historis, tracking reminder, dan rekonsiliasi manual pembayaran terlambat. |
| Fase 4 | `shipment_api_logs` & kolom `shipping_actual_cost`, `destination_snapshot` pada `shipments` | Histori request/response Biteship aman (redacted) dan snapshot biaya aktual serta alamat tujuan. |
| Fase 5 | `complaints.order_item_id`, `complaints.whatsapp_consultation_notes`, `complaints.last_whatsapp_contact_at`; tabel `return_policies`, `return_requests`, `return_items`, `return_inspections` | Retur/penukaran lengkap berbasis kebijakan berjenjang, inspeksi fisik, reservasi stok pengganti, dan pencatatan refund manual admin. |
| Fase 6 | `settings` (jika perlu untuk nomor WA CS pusat / konfigurasi operasional global) atau perluasan konfigurasi yang ada | Penyimpanan pengaturan pusat yang dikelola Super Admin dengan audit log. |
