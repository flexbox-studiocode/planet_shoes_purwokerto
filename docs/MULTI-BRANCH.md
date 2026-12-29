# Sistem Multi-Cabang Planet Shoes (Purwokerto & Purbalingga)

Dokumen ini menjelaskan arsitektur, aturan, cara pakai, dan cara rollback sistem
multi-cabang. Semua data operasional dipisahkan per cabang (`branch_id`), satu
database MySQL, satu aplikasi Laravel.

## 1. Ringkasan cabang (master data)

Sumber kebenaran: tabel `branches` (diisi oleh `database/seeders/BranchSeeder.php`).

| Kode | Slug | Nama | Alamat | Koordinat | Google Maps |
|------|------|------|--------|-----------|-------------|
| `PUR` | `purwokerto` | Planet Shoes Purwokerto | Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114 | `-7.416791134734331`, `109.24327861071106` | https://maps.app.goo.gl/sxdBLd9Rt18hWR4Z8 |
| `PBG` | `purbalingga` | Planet Shoes Purbalingga | Jl. Jend. Sudirman No.162, Purbalingga Wetan, Kec. Purbalingga, Kabupaten Purbalingga, Jawa Tengah 53317 | `-7.390294135230141`, `109.36816395089798` | https://maps.app.goo.gl/W7xuAe4ABowzvxXp6 |

Semua permukaan (katalog, keranjang, checkout, ongkir/Biteship, email, halaman
cabang, WhatsApp) membaca data cabang dari tabel `branches`, bukan hard-code per
controller.

## 2. Cakupan tenant (apa yang dipisah per cabang)

**Per cabang (`branch_id`):**

- `products`, `product_variants` — katalog & varian
- `inventories`, `inventory_movements` — stok & mutasi
- `carts` (+ `customer_id`) — keranjang per identitas per cabang
- `promotions` (+ `applies_to_all_branches`)
- `orders` (+ `branch_code`), `order_items` (ikut order)
- `payments`, `shipments` (+ `origin_snapshot`)
- `events`, `complaints`, `banners`
- `users` (admin cabang; `branch_id = NULL` + role `admin` = Super Admin)

**Global (tidak dipisah):**

- `brands`, `categories` — master katalog bersama
- `customers` — akun pelanggan global lintas cabang
- `loyalty_points` — ledger poin global (tetap bisa dilacak per order/cabang)

## 3. Resolusi cabang storefront (`BranchContext`)

`app/Services/Branch/BranchContext.php` (singleton):

1. `?cabang=<slug|kode>` divalidasi ke tabel `branches` (harus `is_active`).
   Jika valid → disimpan di session `active_branch_slug` + cookie hint.
2. Jika tidak ada, baca session `active_branch_slug` (divalidasi ulang).
3. Cookie `active_branch_slug` hanya **petunjuk** — selalu divalidasi ulang.
4. Fallback: `config('branches.default')` lalu cabang aktif pertama.

Nilai dari browser tidak pernah dipercaya mentah. Cabang tak dikenal / nonaktif
ditolak dan pilihan sebelumnya dipertahankan.

Middleware `ResolveStorefrontBranch` (alias `branch.context`, terdaftar di grup
`web`) menyelesaikan cabang tiap request, membagikan `activeBranch` +
`storeBranches` ke view, dan menyinkronkan cookie hint.

### Switch cabang

Route `GET|POST /pilih-cabang` (`branch.switch` → `Storefront\BranchSwitchController`).
Validasi server-side; slug tak dikenal → error validasi (`422` untuk JSON).
Redirect kembali ke halaman asal dengan parameter `?cabang=`. Cookie branch
ditulis di response.

## 4. Aturan keranjang (`CartService`)

Satu keranjang per **(identitas, cabang)**:

- **Tamu**: token sesi `guest_cart_token` + `branch_id`.
- **Pelanggan login**: `customer_id` + `branch_id`.

Perilaku:

- Menambah keranjang di cabang A lalu pindah ke cabang B → keranjang B terpisah
  (kosong); keranjang A tidak pernah dihapus/dicampur.
- Varian hanya bisa masuk ke keranjang **cabang pemilik varian** (`assertBranchOwnership`).
  Menambah varian cabang lain ke keranjang cabang tertentu ditolak (`DomainException`).
- `adoptGuestCart` saat login hanya memindahkan item cabang yang sama (tidak
  pernah merge lintas cabang).
- Baris `carts.token` tidak lagi unik global; keunikan pindah ke
  `(branch_id, token)`.

## 5. Checkout (`CheckoutService`)

- Order baru menyimpan `branch_id`, `branch_code`, dan nomor urut
  `PS-{CODE}-{Ym}-{seq}` (mis. `PS-PBG-20260101-AAAAAA`).
- Harga & stok dibaca ulang server-side.
- Varian yang tidak cocok cabang → checkout ditolak (keranjang campur cabang
  tidak pernah membentuk order).
- Voucher: hanya berlaku jika `branch_id` cocok **atau** `applies_to_all_branches = true`.
  Voucher cabang lain ditolak (`PromotionService::resolve`).
- Cabang order disalin ke `payments.branch_id` & `shipments.branch_id`.

## 6. Ongkir & Biteship (origin mengikuti cabang order)

- `ShippingService::originFor()` → `Branch::shippingOrigin()` (nama, alamat,
  kode pos, koordinat dari tabel `branches`).
- Cache rate key menyertakan cabang; rate tidak saling tertukar.
- `BiteshipProvider` menerima parameter origin.
- `BiteshipShipmentService::resolveOrigin()` membaca cabang **dari order**
  (bukan dari cabang aktif browser). Snapshot origin disimpan di
  `shipments.origin_snapshot` (JSON) — audit trail; perubahan data cabang di
  kemudian hari tidak mengubah riwayat pengiriman.
- Tidak ada tarif palsu: kegagalan API → `ShippingUnavailableException`.

## 7. Admin: isolasi ketat (`BranchScope`)

`app/Services/Branch/BranchScope.php`:

- **Super Admin**: role `admin` + `branch_id = NULL` → akses semua cabang,
  bisa berpindah lewat switcher (`?cabang=<slug>` disimpan di session
  `admin_active_branch_slug`) atau pilih "Semua cabang".
- **Admin cabang** (role apa pun, `branch_id` terisi): terkunci ke cabangnya
  sendiri; tidak bisa melihat/mengubah data cabang lain.
- Role tetap dipertahankan: `admin`, `admin_produk`, `admin_pesanan`,
  `admin_layanan` (lihat `User::roleLabel()`).

Setiap controller admin (Dashboard, Products, Inventory, Orders, Payments,
Shipments, Promotions, Events, Complaints, Banners, Reports) memakai
`BranchScope`:

- query list di-scope `->when($branchId, fn($q) => $q->where('branch_id', $branchId))`
  (lewat `ResourceController::indexQuery()` + `activeBranchId()`),
- record tunggal diverifikasi (`BranchScope::authorize()` → 403 bila cabang
  salah).

Switcher cabang Super Admin ada di topbar admin (`admin/layout.blade.php`).
Halaman login admin menyediakan pilihan cabang (Super Admin) + validasi cabang
untuk akun cabang.

## 8. Loyalty poin (global)

`LoyaltyPointService` tetap global per pelanggan; ledger poin mencatat referensi
order (yang ter-stamp cabang). Tidak ada pemisahan saldo poin per cabang.

## 9. Migration & rollback

- `database/migrations/2026_12_30_000001_add_branch_ownership.php`
  — menambah `branches.code`, `branch_id` nullable (FK `nullOnDelete`) ke
  products, product_variants, inventories, inventory_movements, carts
  (+`customer_id`), promotions (+`applies_to_all_branches`), orders
  (+`branch_code`), payments, shipments (+`origin_snapshot`), events,
  complaints, banners.
- `database/migrations/2026_12_30_000002_branch_scoped_uniques.php`
  — mengganti UNIQUE global (`products.slug`, `product_variants.sku`,
  `promotions.code`) menjadi komposit `(branch_id, …)`; UNIQUE `carts.token`
  → `carts_branch_token_unique (branch_id, token)`; tambah `users.branch_id`.

Keduanya **additive** (semua kolom nullable; data lama tetap). `down()` defensif:
setiap langkah memeriksa `information_schema` sebelum drop (FK → index → kolom,
lalu memulihkan UNIQUE global lama), sehingga rollback aman walau state
setengah jadi.

Verifikasi yang sudah dijalankan:

```bash
php artisan migrate:fresh --force
php artisan db:seed --class=BranchSeeder --force
php artisan migrate:rollback --step=2 --force   # 000002 lalu 000001
php artisan migrate --force                     # ulang
```

## 10. Audit data lama (`branch:audit`)

```bash
php artisan branch:audit          # tabel
php artisan branch:audit --json   # JSON
```

Read-only: menghitung baris `branch_id = NULL` per tabel. **Tidak** mengubah
data dan **tidak** mengasumsikan data lama milik Purwokerto — pemetaan cabang
diputuskan manual oleh tim.

## 11. Tes

`tests/Feature/BranchIsolationTest.php` (20 tes) mencakup:

- validasi & persistensi switch cabang (termasuk penolakan slug tak dikenal)
- isolasi katalog & produk lintas cabang (404 untuk produk cabang lain)
- keranjang terpisah per cabang & bertahan saat pindah cabang
- penolakan menambah varian cabang lain ke keranjang cabang tertentu
- checkout: order ter-stamp cabang + nomor `PS-{CODE}-…`
- penolakan keranjang campur cabang
- voucher per cabang vs voucher global
- admin cabang hanya melihat data cabangnya; super admin melihat semua
- super admin switcher men-scope query
- origin ongkir & payload Biteship mengikuti cabang order (+ `origin_snapshot`)
- data master cabang (kode, kode pos, koordinat, maps)

## 12. Catatan operasional

- Default cabang: `config/branches.php` (`branches.default`, default
  `purwokerto`).
- Jika tabel `branches` kosong (lingkungan legacy), scoping berjalan graceful
  (tidak memblokir query) agar kompatibel.
- Menambah cabang baru: tambah baris di `BranchSeeder::BRANCHES` lalu jalankan
  seeder (`updateOrCreate` by slug).
