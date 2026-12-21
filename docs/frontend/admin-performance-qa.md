# Audit & Optimasi Performa Lighthouse Panel Admin — Planet Shoes (PR #35)

Tanggal audit: 21 Desember 2026
Branch kerja: `codex/admin-lighthouse-performance`
Base branch: `origin/main` (`d2c251e`, setelah PR #34 merged)

## 1. Ringkasan Eksekutif

Seluruh **43 route unik `/admin/*`** (halaman login + 42 route terautentikasi yang mengembalikan HTTP `200`, mencakup cakupan `tests/Browser/admin-sidebar.mjs` tanpa duplikat `/admin/orders` 1024px dan halaman `403` access denied) serta **10 spot-check desktop** diaudit **Before & After** menggunakan Lighthouse di stack terisolasi (`Apache 2.4.66` gzip + `Laravel PHP 8.4.15` + `MySQL 8.4.3`):

- **Desktop (10 / 10 route):** **10 / 10 skor sempurna `100`**, **`TBT = 0 ms`**, seluruh **`CLS <= 0.0046`**
  - `/admin/orders` (desktop): `81 (CLS 0.4135)` -> **`100 (CLS 0.0003)`** (CLS turun **99.94%**)
  - `/admin/products` (desktop): `97 (LCP 1265 ms)` -> **`100 (LCP 370 ms)`** (LCP turun **71%**)
- **Mobile (43 / 43 route):** **43 / 43 di rentang `96–100`** (**24 / 43 skor sempurna `100`**), seluruh **`CLS = 0`**
  - `/admin/products` (mobile): `74 (LCP 6630 ms)` -> **`100 (LCP 1125 ms)`** (**+26 poin**, LCP turun **83%** / **5.5 detik**)
  - `/admin/products/1/edit` (mobile): `94 (LCP 2310 ms)` -> **`100 (LCP 1125 ms)`** (**+6 poin**, LCP turun **51%**)
  - Seluruh 42 halaman admin terautentikasi: LCP turun seragam dari **`2310 ms`** menjadi **`1035–1470 ms`**

Bukti JSON lengkap:
- [before-mobile-summary.json](admin-performance-qa/before-mobile-summary.json) | [after-mobile-summary.json](admin-performance-qa/after-mobile-summary.json)
- [before-desktop-summary.json](admin-performance-qa/before-desktop-summary.json) | [after-desktop-summary.json](admin-performance-qa/after-desktop-summary.json)

---

## 2. Bottleneck Ditemukan & Perbaikan yang Diterapkan

1. **Logo sidebar & login admin memakai PNG `213 KB` (`assets/551d40425f15fd56.png`)**
   - Sebelumnya menjadi elemen **LCP** di seluruh 42 halaman admin terautentikasi (`2310 ms` mobile).
   - **Perbaikan:** beralih ke `/assets/551d40425f15fd56.webp` (**`9.7 KB`**, hemat **95.4%**) dengan `width`/`height` eksplisit & `decoding="async"` di `admin/layout.blade.php` dan `admin/login.blade.php`, serta `decoding="async"` + path relatif `/assets/...` pada ikon sidebar.
2. **Thumbnail tabel `/admin/products` & `/admin/inventory` memuat PNG asli `1.76 MB`**
   - Menyebabkan `/admin/products` mobile jatuh ke skor **`74`** (`LCP 6630 ms`, pemborosan `1,927 KiB`).
   - **Perbaikan:** menggunakan `$product->storefront_thumbnail` (`160px` WebP, otomatis fallback ke URL asli untuk draft/nonaktif) dengan `width="46" height="46" loading="lazy" decoding="async"` pada `admin/products/index.blade.php` dan `admin/inventory/index.blade.php`, serta menambahkan `loading="lazy" decoding="async"` dan dimensi eksplisit pada view gambar admin lainnya (`products/form`, `banners/index`, `banners/form`, `operations/content`, `operations/event-editor`).
3. **Toolbar filter `/admin/orders` desktop tepat di ambang wrap (`CLS 0.4135`, skor `81`)**
   - Saat font `Poppins` dimuat menggantikan `Arial`, `.admin-orders-filters` berubah tinggi dan menggeser seluruh `.admin-table-scroll` (`1386px`).
   - **Perbaikan:** merapikan flex basis/lebar input tanggal (`170px` / `132px`) dan mengunci `flex-wrap: nowrap` pada `@media (min-width: 1280px)` di `resources/css/admin.css`.
4. **Pre-paint collapse menu mobile admin**
   - Memindahkan inline `<script>` `syncMenu()` tepat setelah `</aside>` (sebelum `.admin-workspace`) di `resources/views/admin/layout.blade.php`.

---

## 3. Perbandingan Before vs After — Desktop (10 Route)

| Route | Skor Before | LCP Before | CLS Before | Skor After | LCP After | CLS After | TBT After |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `/admin/login (desktop)` | 100 | 207 ms | 0.0004 | **100** | **229 ms** | **0.0006** | 0 ms |
| `/admin (desktop)` | 100 | 580 ms | 0.0013 | **100** | **390 ms** | **0.0013** | 0 ms |
| `/admin/products (desktop)` | 97 | 1265 ms | 0.0166 | **100** | **370 ms** | **0.0022** | 0 ms |
| `/admin/products/1/edit (desktop)` | 100 | 580 ms | 0.0003 | **100** | **370 ms** | **0** | 0 ms |
| `/admin/orders (desktop)` | 81 | 580 ms | 0.4135 | **100** | **370 ms** | **0.0003** | 0 ms |
| `/admin/orders/{token} (desktop)` | 100 | 560 ms | 0.0008 | **100** | **350 ms** | **0.0002** | 0 ms |
| `/admin/inventory (desktop)` | 100 | 560 ms | 0.0013 | **100** | **410 ms** | **0.0010** | 0 ms |
| `/admin/customers (desktop)` | 100 | 560 ms | 0.0031 | **100** | **350 ms** | **0.0012** | 0 ms |
| `/admin/reports (desktop)` | 100 | 560 ms | 0.0046 | **100** | **300 ms** | **0.0046** | 0 ms |
| `/admin/settings/integrations (desktop)` | 100 | 219 ms | 0.0004 | **100** | **480 ms** | **0.0000** | 0 ms |

---

## 4. Perbandingan Before vs After — Mobile (43 Route)

| Route | Skor Before | LCP Before | TBT Before | Skor After | LCP After | TBT After | CLS After |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `/admin/login` | 100 | 644 ms | 15 ms | **100** | **645 ms** | 59 ms | 0 |
| `/admin` | 96 | 2310 ms | 168 ms | **97** | **1035 ms** | 200 ms | 0 |
| `/admin/products` | 74 | 6630 ms | 203 ms | **100** | **1125 ms** | 27 ms | 0 |
| `/admin/products/1/edit` | 94 | 2310 ms | 225 ms | **100** | **1125 ms** | 60 ms | 0 |
| `/admin/categories` | 98 | 2310 ms | 74 ms | **100** | **1290 ms** | 19 ms | 0 |
| `/admin/brands` | 98 | 2310 ms | 101 ms | **99** | **1125 ms** | 114 ms | 0 |
| `/admin/brands/1/edit` | 98 | 2310 ms | 77 ms | **97** | **1125 ms** | 202 ms | 0 |
| `/admin/inventory` | 96 | 2310 ms | 177 ms | **99** | **1440 ms** | 111 ms | 0 |
| `/admin/inventory/1/adjust` | 96 | 2310 ms | 184 ms | **100** | **1050 ms** | 88 ms | 0 |
| `/admin/orders` | 97 | 2310 ms | 112 ms | **100** | **1140 ms** | 23 ms | 0 |
| `/admin/orders/{token}` | 98 | 2310 ms | 72 ms | **99** | **1320 ms** | 100 ms | 0 |
| `/admin/payments` | 98 | 2310 ms | 76 ms | **100** | **1035 ms** | 51 ms | 0 |
| `/admin/customers` | 98 | 2310 ms | 36 ms | **98** | **1125 ms** | 150 ms | 0 |
| `/admin/customers/1` | 98 | 2310 ms | 40 ms | **96** | **1470 ms** | 238 ms | 0 |
| `/admin/events` | 98 | 2310 ms | 67 ms | **100** | **1035 ms** | 50 ms | 0 |
| `/admin/events/editor` | 98 | 2310 ms | 59 ms | **100** | **1125 ms** | 68 ms | 0 |
| `/admin/complaints` | 98 | 2310 ms | 37 ms | **100** | **1110 ms** | 55 ms | 0 |
| `/admin/complaints/editor` | 97 | 2310 ms | 128 ms | **99** | **1440 ms** | 127 ms | 0 |
| `/admin/promotions` | 96 | 2310 ms | 168 ms | **98** | **1470 ms** | 155 ms | 0 |
| `/admin/promotions/1/edit` | 98 | 2310 ms | 6 ms | **98** | **1065 ms** | 153 ms | 0 |
| `/admin/content` | 98 | 2310 ms | 77 ms | **100** | **1125 ms** | 30 ms | 0 |
| `/admin/reports` | 98 | 2310 ms | 100 ms | **99** | **1140 ms** | 103 ms | 0 |
| `/admin/settings` | 98 | 2310 ms | 9 ms | **99** | **1140 ms** | 141 ms | 0 |
| `/admin/settings/integrations` | 98 | 2310 ms | 14 ms | **99** | **1470 ms** | 138 ms | 0 |
| `/admin/settings/roles` | 98 | 2310 ms | 63 ms | **100** | **1470 ms** | 22 ms | 0 |
| `/admin/settings/activity` | 98 | 2310 ms | 81 ms | **99** | **1035 ms** | 147 ms | 0 |
| `/admin/members` | 98 | 2310 ms | 49 ms | **98** | **1143 ms** | 172 ms | 0 |
| `/admin/members/discount` | 96 | 2310 ms | 165 ms | **98** | **1320 ms** | 154 ms | 0 |
| `/admin/members/accessories` | 98 | 2310 ms | 61 ms | **100** | **1440 ms** | 15 ms | 0 |
| `/admin/products/create` | 98 | 2310 ms | 58 ms | **100** | **1050 ms** | 23 ms | 0 |
| `/admin/products/1` | 98 | 2310 ms | 93 ms | **99** | **1065 ms** | 101 ms | 0 |
| `/admin/categories/create` | 98 | 2310 ms | 85 ms | **100** | **1050 ms** | 64 ms | 0 |
| `/admin/categories/1/edit` | 98 | 2310 ms | 75 ms | **99** | **1140 ms** | 96 ms | 0 |
| `/admin/brands/create` | 98 | 2310 ms | 69 ms | **100** | **1140 ms** | 89 ms | 0 |
| `/admin/inventory/movements` | 98 | 2310 ms | 55 ms | **100** | **1290 ms** | 89 ms | 0 |
| `/admin/shipments` | 98 | 2310 ms | 15 ms | **100** | **1470 ms** | 49 ms | 0 |
| `/admin/promotions/create` | 98 | 2310 ms | 99 ms | **98** | **1470 ms** | 172 ms | 0 |
| `/admin/banners` | 98 | 2310 ms | 43 ms | **100** | **1140 ms** | 34 ms | 0 |
| `/admin/banners/create` | 96 | 2310 ms | 178 ms | **100** | **1290 ms** | 36 ms | 0 |
| `/admin/branches` | 98 | 2310 ms | 85 ms | **100** | **1065 ms** | 56 ms | 0 |
| `/admin/branches/create` | 98 | 2310 ms | 32 ms | **100** | **1470 ms** | 29 ms | 0 |
| `/admin/branches/1/edit` | 97 | 2310 ms | 110 ms | **100** | **1125 ms** | 72 ms | 0 |
| `/admin/reviews` | 98 | 2310 ms | 46 ms | **100** | **1125 ms** | 2 ms | 0 |

---

## 5. Hasil Regresi & QA

| Suite / Perintah | Hasil |
| --- | --- |
| `npm run build` (Vite production) | **PASS** (`3.42s`, `admin-CS5UJh6A.css` `20.42 kB` / gzip `4.98 kB`) |
| `npm test` (`tests/Frontend/*.test.mjs`, +1 test baru di `admin-ui.test.mjs`) | **91 / 91 PASS** |
| `npm run build:vercel` | **PASS** |
| `npm run test:vercel` (`tests/Smoke/prerender-dist.mjs`) | **PASS (1 / 1)** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **PASS (1 / 1)** |
| `vendor/bin/phpunit` (PHP `8.4.15`, `planet_shoes_testing:33316`) | **107 / 107 PASS** (`542,496` assertions) |
| `tests/Browser/admin-sidebar.mjs` (Chromium, 31 frame + 14 route tambahan) | **31 frames, 13 / 13 checks, `errors: []`** |
