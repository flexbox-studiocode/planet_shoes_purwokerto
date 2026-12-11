# Database Design — Planet Shoes Purwokerto

## 1. Prinsip
Rancangan konseptual MySQL 8.4 LTS, InnoDB. Ini bukan klaim migration sudah ada. Satu stok global, satu admin console, dua profil cabang. Uang memakai `DECIMAL`, stok integer, foreign key dan unique constraint, transaksi untuk operasi kritis.

## 2. Tabel yang direncanakan
| Tabel | Fungsi |
|---|---|
| `users`, `sessions`, `password_reset_tokens` | Admin dan session Laravel |
| `branches` | Profil dua cabang |
| `categories`, `brands` | Taksonomi katalog |
| `products`, `product_variants`, `product_images` | Katalog dan varian |
| `inventories` | Stok global per varian |
| `inventory_movements` | Audit pergerakan stok |
| `carts`, `cart_items` | Keranjang guest |
| `orders`, `order_items` | Pesanan dan snapshot item |
| `order_status_histories` | Histori status |
| `payments`, `payment_notifications` | Gateway/manual dan event |
| `shipments`, `shipping_rates` | Resi dan snapshot tarif |
| `promotions`, `promotion_usages`, `banners` | Voucher dan banner |
| `reviews` | Rating dan komentar |

## 3. Relasi konseptual
```mermaid
erDiagram
 CATEGORIES ||--o{ PRODUCTS : groups
 BRANDS ||--o{ PRODUCTS : labels
 PRODUCTS ||--o{ PRODUCT_VARIANTS : has
 PRODUCTS ||--o{ PRODUCT_IMAGES : displays
 PRODUCT_VARIANTS ||--|| INVENTORIES : global_stock
 PRODUCT_VARIANTS ||--o{ INVENTORY_MOVEMENTS : movements
 CARTS ||--o{ CART_ITEMS : contains
 ORDERS ||--o{ ORDER_ITEMS : contains
 ORDERS ||--o{ PAYMENTS : payments
 PAYMENTS ||--o{ PAYMENT_NOTIFICATIONS : events
 ORDERS ||--o{ ORDER_STATUS_HISTORIES : history
 ORDERS ||--o| SHIPMENTS : shipment
 PROMOTIONS ||--o{ PROMOTION_USAGES : usage
 PRODUCTS ||--o{ REVIEWS : reviews
```
`branches` tidak menjadi pemilik inventory atau admin.

## 4. Kolom penting

### `branches`
`id`, `name`, `slug` unique, `address`, `phone/whatsapp`, `google_maps_url`, `opening_hours`, `is_active`, timestamps. Isi alamat/kontak resmi hanya dari klien.

### `products`
`id`, `category_id`, `brand_id` nullable, `name`, `slug` unique, `description`, `status`, timestamps. Gunakan soft delete bila dibutuhkan histori.

### `product_variants`
`id`, `product_id`, `sku` unique, atribut varian (ukuran/warna), `price DECIMAL`, `compare_at_price` nullable, `is_active`, timestamps. Tetapkan satu sumber kebenaran harga produk/varian.

### `inventories`
`id`, `product_variant_id` unique, `quantity_on_hand`, `quantity_reserved` bila reservasi disetujui, timestamps. Tidak memiliki `branch_id`.

### `inventory_movements`
`id`, `product_variant_id`, `movement_type`, `quantity_delta`, `quantity_before`, `quantity_after`, `reference_type`, `reference_id`, `reason`, `created_by`, timestamps.

### `orders`
`id`, `order_number` unique, data penerima, alamat, `subtotal`, `discount_total`, `shipping_cost`, `grand_total` DECIMAL, `order_status`, `payment_status`, `shipping_service`, `shipping_rate_snapshot`, `placed_at`, timestamps.

### `order_items`
`id`, `order_id`, `product_variant_id` nullable, snapshot nama/SKU/varian, `unit_price` DECIMAL, `quantity`, `line_total` DECIMAL.

### `payments`
`id`, `order_id`, `provider` (`doit`/`manual`), `method`, `provider_reference`, `amount` DECIMAL, `currency`, `status`, `paid_at`, `expires_at`, metadata aman, timestamps.

### `payment_notifications`
`id`, `payment_id`, `provider_event_id` unique bila tersedia, `provider_reference`, `event_type`, `payload_redacted`, `signature_valid`, `processed_at`, `processing_status`, timestamps. Jangan menyimpan secret.

### `shipments`
`id`, `order_id` unique, `provider`, `service`, `tracking_number`, `shipped_at`, `notes`, timestamps. Resi dimasukkan admin.

### `carts` / `cart_items`
Cart terikat session/token guest; item menyimpan variant dan quantity. Harga harus diambil ulang dari server saat checkout.

### `promotions` / `promotion_usages` / `banners` / `reviews`
Simpan periode, status, kuota, aturan diskon, dan penggunaan voucher. Review hanya rating dan komentar.

## 5. Indeks dan constraint
- Unique slug produk, SKU varian, nomor order.
- Unique inventory per varian.
- Unique provider reference/event ID jika kontrak provider menjamin keunikan.
- Foreign key untuk relasi.
- Index order berdasarkan tanggal/status/payment status.
- Index katalog berdasarkan status/kategori/slug.
- Index relasi yang sering difilter/join.

## 6. Transaksi checkout
1. Mulai transaction.
2. Lock row inventory terkait.
3. Validasi produk, harga, varian, voucher, dan stok.
4. Hitung ulang total di server.
5. Buat order dan snapshot order items.
6. Terapkan reservasi/deduct sesuai kebijakan yang disetujui.
7. Buat payment record.
8. Commit.
9. Buat transaksi provider dengan pola kompensasi jika API gagal.

Hindari menahan transaksi database selama request jaringan eksternal.

## 7. Privasi dan migration
Batasi data personal, lindungi bukti transfer, redaksi payload webhook, jangan log token akses order. Semua perubahan skema melalui migration. Seeder hanya data dummy/yang disetujui, tidak boleh berisi kredensial atau data pelanggan nyata. Uji fresh migration dan rollback di non-production serta backup sebelum migration production.

## 8. Belum final
Model alamat, atribut varian, guest cart/token status order, masa reservasi, status order final, provider ongkir, audit log lanjutan, dan kebijakan refund/retur.
