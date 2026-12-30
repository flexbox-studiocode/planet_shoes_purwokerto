# Baseline Audit — Brand, Address Map Picker & Instant Delivery

Tanggal audit: 2026-12-31
Branch: `feature/brand-address-map-instant-delivery`
Base: `main` @ `a89a09f` (Merge branch 'feat/multi-branch-purwokerto-purbalingga')

Dokumen ini mencatat kondisi kode **sebelum** perubahan apa pun dilakukan, sebagai
titik acuan (baseline) untuk seluruh milestone pada prompt
`PLANET SHOES — BRAND MANAGEMENT, ADMIN UX, ADDRESS MAP PICKER & INSTANT DELIVERY`.

---

## 1. Ringkasan kondisi

| Area | Kondisi saat ini | Catatan |
|------|------------------|---------|
| Brand logo | Kolom `brands.logo_path` ada, tapi hanya input teks path. Tidak ada upload. | Admin harus mengetik path manual. Tidak ada validasi file. |
| Brand admin CRUD | Sudah lengkap (create/edit/archive/restore/force-destroy/bulk-archive) via `Admin\BrandController` + `ResourceController`. | Brand bersifat global (`branchOwned() = false`). |
| Admin sidebar | Sticky, `overflow-y: auto`, tinggi `100dvh`. | **Bug**: posisi scroll sidebar hilang setiap navigasi karena halaman dimuat ulang penuh (`<a href>`), browser tidak menyimpan scroll container. |
| Customer address | `customer_addresses` punya `latitude`/`longitude` (migrasi `2026_12_22_000003`). | Belum ada `location_accuracy_meters`, `location_source`, `location_confirmed_at`. |
| Form alamat pelanggan | Ada (akun pelanggan) — tanpa map picker. | Koordinat hanya bisa diisi lewat JS checkout (geolocation). |
| Checkout | `Storefront\CheckoutController` menerima `latitude`/`longitude` hidden input. | Koordinat diambil dari geolocation browser atau saved address. Tidak ada UI pin manual. |
| ShippingAddress DTO | Sudah punya `latitude`, `longitude`, `toArray()`. | OK. |
| ShippingService | `rates()`, `instantInfo()`, `rateByService()`, cache per cart+branch. | Cache key belum memuat fingerprint origin/radius/config. |
| InstantDeliveryProvider | Ada Haversine, radius dari branch/config, Rp0. | **Origin fallback legacy** (`config('shipping.origin')`) masih bisa dipakai bila branch tidak punya koordinat — bisa salah origin. Tidak ada validasi cabang cart harus Purwokerto. |
| Branch settings | `instant_delivery_enabled`, `instant_delivery_radius_km` ada di tabel `branches`. | Dikelola via admin branch CRUD. Tidak ada CMS khusus Instant. |
| Biteship | `BiteshipProvider` lengkap: rates, createOrder, getTracking, formatDuration (hari/jam). | `formatDuration` sudah menghasilkan `2–3 hari` / `1–3 jam`. |
| Shipment order | Tabel `shipments` + `shipment_tracking_histories`. | Belum ada status lifecycle internal instant (pending → delivered) dengan actor & timestamp. |
| Tracking | Halaman status order publik (`/pesanan/{order}`) + webhook Biteship. | Belum ada timeline internal instant delivery. |
| Admin permissions | `User::canManage(ability)` berbasis role; `BranchScope` strict. | Belum ada ability khusus instant delivery. |
| Tests | 520 test feature, 1 gagal (pre-existing, membership copy). | Lihat bagian 8. |

---

## 2. Brand & logo — detail audit

### Model
`app/Models/Brand.php`
- `$fillable`: `name, slug, logo_path, is_active, sort_order`.
- Relasi `products()` (hasMany). Tidak ada relasi gambar.
- `logo_path` hanya string — **tidak ada** penyimpanan file terkelola.

### Migrasi
`database/migrations/2026_01_01_000001_create_catalog_tables.php` — tabel `brands`
memiliki `logo_path` nullable string. Tidak ada disk/upload yang menulis ke sana.

### Admin
`app/Http/Controllers/Admin/BrandController.php` (extends `ResourceController`)
- `fields()`: `name`, `slug`, `logo_path` (input teks), `sort_order`, `is_active`.
- `destroy()`: menolak arsip bila brand masih punya produk `status=active`.
- `canForceDestroy()`: hanya boleh bila `!products()->exists()`.
- `bulkArchive()`: skip brand yang punya produk aktif.
- **Tidak ada** endpoint upload logo, tidak ada pembersihan file lama.

### Frontend (storefront)
- `resources/js/brands.js` + `resources/js/brand-logos.js`: memetakan nama brand ke
  file logo statis di `public/assets/*.webp|svg|png` (`additionalBrandLogos`),
  dengan `createBrandWordmark()` fallback inisial/monogram.
- `resources/js/taxonomy.js` menyimpan daftar nama brand.
- Logo **tidak** dibaca dari database `brands.logo_path`.
- 22 dari 49 brand punya file logo statis; sisanya fallback wordmark.
- `tests/Fixtures/brand-logo-sources.json` mencatat 49 sumber logo (hak pakai
  harus direview — lihat risiko di bagian 9).

### Akar masalah yang ditemukan
1. `logo_path` ada di skema tapi tidak pernah diisi lewat UI; upload tidak ada.
2. Logo storefront tidak terhubung ke database (masih hard-code JS).
3. Tidak ada validasi MIME/ukuran/signature karena tidak ada upload sama sekali.

---

## 3. Admin sidebar — detail audit

### Layout
`resources/views/admin/layout.blade.php`
- `<aside class="admin-sidebar">` membungkus logo + `<details class="admin-mobile-nav">`
  berisi `<nav>` dengan daftar `config('admin_navigation')`.
- Link navigasi adalah `<a class="admin-nav-link" href="...">` — **navigasi penuh**
  (full page load), bukan SPA.
- Script inline hanya mengatur `menu.open` untuk breakpoint desktop/mobile.

### CSS
`resources/css/admin.css`
- Desktop (≥761px): `.admin-sidebar { position: sticky; top:0; height:100vh;
  height:100dvh; overflow-y:auto; overflow-x:hidden; }`.
- Mobile: sidebar menjadi blok biasa, `.admin-mobile-nav > summary` ditampilkan.
- Tidak ada JS yang menyimpan/memulihkan `scrollTop` sidebar.

### Akar masalah
Setiap klik menu memicu full navigation. Browser tidak memulihkan posisi scroll
container `.admin-sidebar` (yang bukan `document`), sehingga `scrollTop` kembali 0.
Ini bukan karena `scrollIntoView()` — tidak ada kode scroll sama sekali. Penyebab
adalah **tidak adanya mekanisme persistensi scroll container** pada full reload.

### Perbaikan yang direncanakan
- Simpan `scrollTop` `.admin-sidebar` ke `sessionStorage` (key non-sensitif) saat
  navigasi keluar (klik link) dan saat `scroll` (debounce), pulihkan pada `DOMContentLoaded`.
- Pastikan menu aktif (`aria-current`) tetap terlihat dengan scroll container (bukan
  `scrollIntoView()` global yang menggeser document).
- Terapkan hanya pada desktop (container scrollable); mobile drawer dibiarkan.
- Hormati `prefers-reduced-motion`.

---

## 4. Address model & form — detail audit

### Model & migrasi
- `app/Models/CustomerAddress.php`: `$fillable` tanpa kolom koordinat; `casts()`
  hanya `is_primary`. Kolom `latitude`/`longitude` ada di DB (migrasi
  `2026_12_22_000003_add_address_coordinates.php`) tapi **tidak** di `$fillable`
  sehingga tidak bisa di-set lewat mass-assignment.
- Tidak ada kolom `location_accuracy_meters`, `location_source`,
  `location_confirmed_at`.

### Controller
`app/Http/Controllers/CustomerAddressController.php`
- CRUD lengkap (`index/store/update/destroy/setPrimary`), ownership check `owned()`.
- `validated()` **tidak** memvalidasi `latitude`/`longitude` (tidak diterima).
- Payload `one()` tidak mengembalikan koordinat.

### Checkout
`app/Http/Controllers/Storefront/CheckoutController.php`
- `shippingRates()`: validasi `latitude`/`longitude` (`numeric`, `between`), bangun
  `ShippingAddress`, panggil `ShippingService::rates()`.
- `store()`: validasi koordinat, override dari `saved_address_id`, snapshot ke order
  via `shipping_rate_snapshot` (termasuk `destination_latitude/longitude`).
- `addressFingerprint()` sudah memuat koordinat (round 5 desimal).
- `resources/views/checkout.blade.php`: hidden input `latitude`/`longitude`, JS
  `setCoordinates()`, geolocation fallback (`navigator.geolocation`), render kartu
  Instant + grup kurir (`ServiceCatalogue::group`).

### Akar masalah / gap
1. `CustomerAddress` tidak bisa menyimpan koordinat lewat controller (fillable + validasi).
2. Tidak ada UI map picker / pin manual / reverse geocoding.
3. Tidak ada metadata sumber/akurasi/konfirmasi lokasi.

---

## 5. Shipping & ETA — detail audit

### BiteshipProvider
- `rates()`: kirim `origin_latitude/longitude` dari origin branch, `destination_*`
  koordinat atau `destination_postal_code`, `couriers` dari config.
- Mapper respons: `courier_code`, `courier_service_code`, `courier_service_name`,
  `duration` (di-`formatDuration` → `2–3 hari` / `1–3 jam`), `price`, dll.
- `formatDuration()` sudah ada & benar (collapse `1 - 1` → `1 hari`, range → `1–3 hari`).
- Deskripsi layanan dari `ServiceCatalogue::SERVICES[$courier:service]`.

### ServiceCatalogue
- `SERVICES`, `REQUESTED`, `COURIERS`, `CHECKOUT_COURIERS = ['grab','jnt','jne']`.
- `group()` mengelompokkan: `instant` (planet-shoes-instant) + `couriers[]` dengan
  `services[]` berisi `description`, `etd`, `price_rupiah`.
- Deskripsi ada untuk grab/jnt/jne; **belum** ada untuk layanan lain (gojek/pos/jntcargo)
  dan belum ada "catatan layanan" terpisah.
- `etd` null ditampilkan apa adanya — perlu teks fallback
  `Estimasi belum tersedia dari kurir.` di UI.

### Checkout rate response
`shippingRates()` mengembalikan `rates[]` (flat), `grouped` (tiered), `instant`.
`rates[]` memuat `etd`, `description`. **Belum** memuat `courier_logo`/`service_name`
eksplisit di flat list (ada di `grouped`).

### Snapshot order
`shipping_rate_snapshot` menyimpan seluruh array rate (termasuk `etd`,
`service_description`, `destination_*`, `courier_*`). Origin disimpan di
`shipments.origin_snapshot` (branch ownership migration).

---

## 6. Instant Planet Shoes — detail audit

### InstantDeliveryProvider
- Konstanta `SERVICE='instant-planet-shoes'`, `BRANCH_SLUG='purwokerto'`.
- `rates()` → `evaluate()` → array `{available, distance_km, reason, origin, rate}`.
- `evaluate()`: cek origin → cek koordinat tujuan → Haversine → bandingkan radius.
- **`resolveOrigin($origin)`**: bila `$origin` (dari cart branch) punya lat/lng,
  **langsung dipakai** — tidak dicek apakah cabang itu Purwokerto / punya instant
  enabled. Ini membuka jalan origin Purbalingga dipakai untuk Instant bila
  `instant_delivery_enabled` pada branch PBG true.
- **`origin()`**: fallback ke `config('shipping.origin.latitude/longitude')` bila
  branch tidak punya koordinat — origin legacy bisa dipakai.
- Haversine `distanceKm()` ada, benar.
- `rate['provider'] = 'planet-shoes-instant'`, `service = 'instant-planet-shoes'`,
  `cost_cents = 0`. OK.

### ShippingService
- `instantEnabled()` hanya membaca `config('shipping.instant.enabled')` (env
  `SHIPPING_INSTANT_ENABLED`), **tidak** membaca `branches.instant_delivery_enabled`.
- `rates()` menambahkan instant rate + API rate; cache ke
  `shipping-rates:{cartId}:{branchId}`.
- `instantInfo($address, $cart=null)`: **dipanggil di controller tanpa `$cart`**
  (`$this->shipping->instantInfo($address)`) → origin selalu fallback legacy, bukan
  origin cart branch.
- Cache key belum memuat fingerprint origin / radius / config versi.

### Branch / config
- `branches.instant_delivery_enabled` (bool), `instant_delivery_radius_km` (int, default 15).
- `BranchSeeder`: PURWOKERTO lat `-7.416791134734331`, lng `109.24327861071106` (sesuai
  koordinat resmi pemilik toko). Purbalingga lat `-7.390294135230141`, lng `109.36816395089798`.
- `config/shipping.php` → `instant.enabled` (env), `instant.radius_km`, `instant.branch_slug`.

### Akar masalah / gap (CRITICAL)
1. Instant tidak dibatasi ke cabang cart Purwokerto — cart Purbalingga bisa mendapat
   Instant bila origin branch punya koordinat & radius terpenuhi (origin PBG).
2. Origin bisa jatuh ke fallback legacy `config('shipping.origin')` bila branch
   koordinat kosong / nonaktif — bertentangan dengan kebijakan "jangan pakai koordinat tebakan".
3. `instantInfo()` dipanggil tanpa cart → alasan jarak bisa memakai origin yang salah.
4. `instantEnabled()` tidak menghormati flag per-cabang (`branches.instant_delivery_enabled`).
5. Tidak ada validasi backend bahwa `shipping_service = instant-planet-shoes` hanya
   diterima untuk cart Purwokerto (tergantung `rateByService` dari cache; perlu guard eksplisit).
6. Cache rate belum terikat ke origin fingerprint & radius config.

---

## 7. Admin permissions & Instant CMS — detail audit

- `User::canManage()` mengembalikan ability per role; `admin` role punya semua ability.
- Tidak ada ability `manage-instant-delivery` / `view-instant-delivery`.
- Tidak ada menu admin "Pengiriman" (Reguler / Instant / Histori).
- `Admin\ShipmentController@index` hanya listing shipment Biteship.
- Tidak ada state machine internal instant (`pending → preparing → courier_assigned
  → picked_up → in_transit → delivered / failed / cancelled`) dengan actor & timestamp.
- `Shipment` model punya `shipping_status` free-form; tidak ada transisi tervalidasi.

---

## 8. Baseline test

Perintah: `php vendor/bin/phpunit` (config `phpunit.xml`, DB `planet_shoes_testing`,
`SHIPPING_PROVIDER=mock`, `SHIPPING_INSTANT_ENABLED=false`).

```
Tests: 520, Assertions: 544926, Failures: 1.
```

- **Lulus**: 519 test.
- **Gagal (pre-existing, di luar scope)**: `MembershipRegistrationFormTest::test_membership_page_renders_official_rp15000_3year_copy_and_all_fields`
  — halaman membership tidak lagi memuat teks `1. Data & Alamat` (copy wizard berubah
  sebelum branch ini). Tidak berkaitan dengan Brand/Address/Instant. Dicatat sebagai
  *pre-existing failure*; tidak diperbaiki di branch ini kecuali menyentuh file terkait.
- **Skipped**: 0.

Test terkait yang sudah ada (acuan):
- `tests/Feature/InstantDeliveryTest.php` (bila ada) — lihat bagian 9.
- `tests/Feature/AdminAccessTest.php`, `AdminCrudAuditTest.php` (Brand CRUD).
- `tests/Feature/CheckoutFlowTest.php` (bila ada).

---

## 9. Risiko & catatan keamanan yang perlu ditangani

1. **Upload logo**: butuh validasi MIME/signature/ukuran, generated filename,
   sanitasi SVG atau tolak SVG, pembersihan file lama aman.
2. **Brand logo hak pakai**: 49 logo existing bersumber dari retailer — jangan diambil
   otomatis; sediakan upload bulk manual, laporan brand tanpa logo.
3. **Koordinat**: jangan percaya browser; validasi range & ownership; simpan hanya
   setelah konfirmasi.
4. **Instant**: origin harus dari master Purwokerto terverifikasi; tolak PBG; jangan
   pakai fallback tebakan; validasi server saat checkout.
5. **Cache rate**: ikat ke origin fingerprint & radius & config.
6. **Admin instant**: permission khusus, audit trail untuk perubahan origin.

---

## 10. Rencana milestone (ringkas)

0. Baseline & audit (dokumen ini). — selesai
1. Brand logo upload & management.
2. Fix admin sidebar scroll.
3. Customer address map picker (GPS + pin manual + reverse geocode).
4. Shipping description & ETA (mapper + fallback).
5. Instant Purwokerto (origin terverifikasi, radius, guard cabang, cache).
6. Admin CMS Instant (settings, order mgmt, status lifecycle, tracking).
7. QA & testing bundle.
8. Responsive & accessibility.
9. Security audit.
10. Final regression gate.
11. Documentation & final report.
