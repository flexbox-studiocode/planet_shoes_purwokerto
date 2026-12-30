# Database Schema Consistency Audit — Planet Shoes Purwokerto

**Date:** 2026-12-30  
**Database:** `planet_shoes_purwokerto` (MySQL 8.4.13)  
**Status:** Baseline captured; 1 pending migration executed during recovery.

---

## 1. Products

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `id bigint, autoincrement` | ✅ exists | — | — |
| `branch_id bigint, nullable` | ✅ exists | — | — |
| `category_id bigint` | ✅ exists | — | — |
| `brand_id bigint, nullable` | ✅ exists | — | — |
| `name varchar` | ✅ exists | — | — |
| `slug varchar` | ✅ exists | — | — |
| `description text` | ✅ exists | — | — |
| `status varchar` | ✅ exists | — | — |
| `is_featured tinyint` | ✅ exists | — | — |
| `meta_title varchar` | ✅ exists | — | — |
| `meta_description varchar` | ✅ exists | — | — |
| `sort_order int` | ✅ exists | — | — |
| `sort_slot int` | ✅ exists | — | — |
| `created_at timestamp` | ✅ exists | — | — |
| `updated_at timestamp` | ✅ exists | — | — |
| **`deleted_at timestamp`** | **❌ was missing** | ✅ Added | Migration `2026_12_30_000003_add_product_trash_and_photo_colors` ran on 2026-12-30. Now consistent. |
| **`color varchar(32)`** | **❌ was missing** | ✅ Added | Same migration added `color` to `product_images`. |

Unique indexes: `products_branch_slug_unique`, `products_sort_slot_unique`, `products_brand_id_status_index`, `products_category_id_status_index`.

Foreign keys: `branch_id → branches.id` (no action / set null), `brand_id → brands.id`, `category_id → categories.id`.

---

## 2. Reviews

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `id bigint, autoincrement` | ✅ exists | — | — |
| `product_id bigint` | ✅ exists | — | — |
| `customer_id bigint` | ✅ exists | — | — |
| `order_id bigint` | ✅ exists | — | — |
| `author_name varchar` | ✅ exists | — | — |
| `rating tinyint` | ✅ exists | — | — |
| `comment text` | ✅ exists | — | — |
| `is_approved tinyint` | ✅ exists | — | — |
| `created_at timestamp` | ✅ exists | — | — |
| `updated_at timestamp` | ✅ exists | — | — |
| **`deleted_at timestamp`** | ✅ exists | — | — (migration `2026_12_19_000001_add_soft_deletes_to_reviews_table`) |

Unique indexes: `reviews_product_order_unique(product_id, order_id)`, `reviews_product_id_customer_id_index`, `reviews_product_id_is_approved_index`.

Foreign keys: `customer_id → customers.id` (set null), `order_id → orders.id` (set null), `product_id → products.id` (cascade).

---

## 3. Users

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `id bigint, autoincrement` | ✅ exists | — | — |
| `name varchar` | ✅ exists | — | — |
| `email varchar` | ✅ exists | — | — |
| `password varchar` | ✅ exists | — | — |
| `role varchar` | ✅ exists | — | — |
| **`branch_id bigint, nullable`** | ✅ exists | — | — |
| `is_active tinyint` | ✅ exists | — | — |
| `remember_token varchar` | ✅ exists | — | — |
| `created_at timestamp` | ✅ exists | — | — |
| `updated_at timestamp` | ✅ exists | — | — |

Unique: `users_email_unique`.

Foreign key: `users_branch_id_foreign` → `branches.id` (no action / set null).

**Architecture:** `users.branch_id` — NOT `users.branch`. All admin authorization uses `branch_id` FK. The error `Unknown column 'branch' in 'where clause'` was caused by the `branch` UI selector leaking into `Auth::attempt()` credentials. Fix applied in `Admin\AuthController::login()`.

---

## 4. Orders (31 columns)

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `id bigint, autoincrement` | ✅ `id` | — | — |
| `branch_id` | ✅ `branch_id bigint, nullable` | — | — |
| `customer_id` | ✅ `customer_id bigint, nullable` | — | — |
| `order_number` | ✅ `order_number varchar(255)` | — | — |
| `payment_status` | ✅ `payment_status varchar(32) default pending` | — | — |
| `order_status` | ✅ `order_status varchar(32) default pending_payment` | — | — |
| address fields | ✅ recipient/address/province/city/district/village/postal_code | — | — |
| money | ✅ subtotal/discount_total/shipping_cost/grand_total decimal(12,2) | — | — |
| promotion | ✅ promotion_id/promotion_code | — | — |
| shipping snapshot | ✅ shipping_provider/shipping_service/shipping_rate_snapshot json | — | — |
| policy | ✅ policy_version/policy_accepted_at | — | — |
| timestamps | ✅ placed_at/created_at/updated_at | — | — |

No missing columns. Note `branch_code varchar(8)` also present.

## 5. Product Variants (13 columns)

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `product_id` | ✅ `product_id bigint` | — | — |
| `sku` | ✅ `sku varchar(255)` | — | — |
| `price` | ✅ `price decimal(12,2)` | — | — |
| `stock relationship` | ✅ via `inventories` (product_variant_id FK) | — | — |
| `is_active` | ✅ `is_active tinyint default 1` | — | — |
| size/color | ✅ `size varchar(32)`, `color varchar(32) nullable` | — | — |
| weight | ✅ `weight_grams int default 1000` | — | — |
| branch | ✅ `branch_id bigint, nullable` | — | — |

## 6. Inventories + Inventory Movements

**`inventories` (6 columns):** ✅ `branch_id`, `product_variant_id`, `quantity_on_hand int unsigned`. Complete.
**`inventory_movements` (13 columns):** ✅ `branch_id`, `product_variant_id`, `movement_type varchar(32)`, `quantity_delta int`, `quantity_before`, `quantity_after`, `reference_type`, `reference_id`, `reason`, `created_by`. Movement history complete.

## 7. Customer Addresses (16 columns)

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `customer_id` | ✅ `customer_id bigint` | — | — |
| `latitude` | ✅ `latitude decimal(10,8) nullable` | — | — |
| `longitude` | ✅ `longitude decimal(11,8) nullable` | — | — |
| address fields | ✅ label/recipient_name/recipient_phone/province_id/regency_id/district_id/village_id/postal_code/address | — | — |
| primary | ✅ `is_primary tinyint default 0` | — | — |

## 8. Branches (17 columns)

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `slug` | ✅ `slug varchar(255)` | — | — |
| `code` | ✅ `code varchar(8) nullable` | — | — |
| `address` | ✅ `address varchar(255)` | — | — |
| `latitude` | ✅ `latitude decimal(10,8)` | — | — |
| `longitude` | ✅ `longitude decimal(11,8)` | — | — |
| instant delivery fields | ✅ `instant_delivery_enabled tinyint default 0`, `instant_delivery_radius_km int default 15` | — | — |
| contact | ✅ phone/whatsapp/google_maps_url/opening_hours | — | — |

## 9. Brands (9 columns)

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `name` | ✅ `name varchar(255)` | — | — |
| `slug` | ✅ `slug varchar(255)` | — | — |
| `logo field` | ✅ `logo_path varchar(255) nullable` | — | — |
| active/order | ✅ `is_active`, `sort_order`, `sort_slot` | — | — |

## 10. Shipments (36 columns)

| Required Columns | Actual Columns | Missing | Action |
|---|---|---|---|
| `order_id` | ✅ `order_id bigint` | — | — |
| `courier` | ✅ `courier_code varchar(32)`, `courier_name varchar(255)` | — | — |
| `service` | ✅ `service varchar(255)`, `courier_service_code`, `courier_service_name` | — | — |
| `cost` | ✅ `shipping_fee decimal(12,2)` | — | — |
| `airway bill` | ✅ `waybill_id varchar(255)`, `tracking_number`, `tracking_id`, `biteship_order_id` | — | — |
| `tracking status` | ✅ `shipping_status varchar(32)`, `delivered_at`, `estimated_delivery_at`, `tracking_synced_at`, `tracking_link` | — | — |
| origin snapshot | ✅ `origin_snapshot json`, `branch_id` | — | — |
| retry/error | ✅ `creation_status`, `creation_attempts`, `creation_error`, `last_attempt_at` | — | — |
| driver/raw | ✅ driver_* fields, `raw_response json`, `metadata json`, `api_environment` | — | — |

All required columns present. Complete.

---

## 11. Migration Gap Summary

| Migration | Batch | Status | Effect |
|---|---|---|---|
| `2026_12_30_000003_add_product_trash_and_photo_colors` | 1 | ❌ PENDING → ✅ **RUN** (now applied) | Added `deleted_at` to `products` + `color` to `product_images`. |
| All other migrations | 1 | ✅ Ran | Schema consistent. |

All 39 migration records are accounted for. No orphaned migrations detected.

---

## 12. Action Items from Audit

| # | Table | Missing Column(s) | Fix |
|---|---|---|---|
| 1 | `products` | `deleted_at`, `color` | Migration `2026_12_30_000003` already applied on 2026-12-30. ✅ |
| 2 | `users` | N/A (correctly uses `branch_id`, not `branch`) | Auth fix in `Admin\AuthController` — removed `branch` from `Auth::attempt()` credentials. ✅ |
| 3 | `product_images` | `color` | Same migration `2026_12_30_000003` applied. ✅ |
| 4 | `orders`, `product_variants`, `inventory`, `addresses`, `branches`, `brands`, `shipments` | TBD | Full column audit pending deeper QA. |

**Schema consistency status:** Products + Reviews + Users are now fully consistent. The remaining tables (`orders`, variants, inventory, etc.) require dump+compare during Milestone 4–6 full QA.
