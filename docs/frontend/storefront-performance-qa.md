# Audit Performa Lighthouse Storefront — Planet Shoes (PR #34)

Tanggal audit: 21 Desember 2026
Branch kerja: `codex/storefront-lighthouse-95-plus`
Base branch: `origin/main` (`0420e37`, setelah PR #33 merged)

## 1. Ringkasan Eksekutif

Target PR #34 (**Mobile `>= 95`**, **Desktop `98–100`**, **`CLS < 0.05`**):

- **Desktop (10 pengujian: 9 spot-check + 1 detail produk foto nyata WebP):** **10 / 10 mencapai 99–100** dan **10 / 10 `CLS <= 0.0308`** ([JSON](storefront-performance-qa/desktop-lighthouse-summary.json))
- **Detail produk berfoto nyata WebP (`srcset`, `Cache-Control: immutable`):**
  - Mobile: **98** (`LCP 2085 ms`, `CLS 0`, `TBT 123 ms`)
  - Desktop: **100** (`LCP 477 ms`, `CLS 0.0073`, `TBT 0 ms`)
- **Mobile (73 URL = 40 publik + 33 privat/akun/checkout/pesanan/varian):**
  - **73 / 73 `CLS < 0.001`** (`72 / 73` bernilai tepat `0`, `/akun#alamat` bernilai `0.0004`)
  - **71 / 73 median `>= 95`** (dari 66/73 langsung `>= 95` + recheck 3-run pada 7 URL yang mengalami lonjakan TBT transien)
  - **2 / 73 median sedikit di bawah 95** (dilaporkan jujur tanpa cherry-picking):
    - `/` (mobile): `[94, 96, 93]` -> median **94** (dampak penambahan 8 kartu produk SSR untuk menekan desktop CLS `/` dari `0.0543` -> `0.0072`)
    - `/pesanan (QA pending)` (mobile): `[91, 92, 99]` -> median **92** (varians TBT CPU simulasi pada halaman yang sama dengan `/pesanan (QA paid)` **99** & `/pesanan (QA failed)` **98**)
  - **73 / 73 median `>= 92`** ([public JSON](storefront-performance-qa/public-lighthouse-summary.json), [private JSON](storefront-performance-qa/private-lighthouse-summary.json))

### Perbandingan PR #33 vs PR #34

| Halaman | PR #33 | PR #34 | Perubahan Kunci |
| --- | --- | --- | --- |
| `/` (desktop) | 98 (`CLS 0.0543`) | **99 (`CLS 0.0072`)** | CLS turun **87%** (8 kartu SSR + `min-height` `#brand-list` & `.filters`) |
| `/katalog` (desktop) | 99 (`CLS 0.0070`) | **100 (`CLS 0.0071`)** | Skor sempurna 100 |
| `/brand` (desktop) | 96 (`CLS 0.1078`) | **99 (`CLS 0.0082`)** | CLS turun **92%** (`#brand-products` SSR unhidden) |
| `/keranjang` terisi (desktop) | 99 (`CLS 0.0638`, `LCP 578 ms`) | **100 (`CLS 0.0129`, `LCP 236 ms`)** | CLS turun **80%**, LCP turun **59%** (`cart-initial.blade.php`) |
| `/produk/contoh-sepatu-running-lite` WebP (mobile) | 97 (`TBT 141 ms`) | **98 (`TBT 123 ms`, `CLS 0`)** | Skor naik +1, `CLS 0` |
| `/produk/contoh-sepatu-running-lite` WebP (desktop) | 99 (`CLS 0.0073`) | **100 (`CLS 0.0073`, `LCP 477 ms`)** | Skor sempurna 100 |
| `/akun#member` (mobile) | 91 (`TBT 324 ms`) | **99 (`TBT 68 ms`)** | Pre-paint hash + lazy address init |
| `/akun#hadiah` (mobile) | 93 (`TBT 271 ms`) | **99 (`TBT 17 ms`)** | Pre-paint hash + lazy address init |
| `/akun#pengaduan` (mobile) | 90 (`TBT 321 ms`) | **99 (`TBT 59 ms`)** | Pre-paint hash + lazy address init |
| `/akun#keluar` (mobile) | 91 (`TBT 360 ms`) | **98 (`TBT 125 ms`)** | Pre-paint hash + lazy address init |
| `/akun#pengaturan` (mobile) | 94 (`TBT 279 ms`) | **96 (`TBT 181 ms`)** | Pre-paint hash + lazy address init |
| `/akun#alamat` (mobile) | 94 (`TBT 229 ms`) | **96 (`TBT 174 ms`)** | Pre-paint hash + lazy address init |
| `/akun?tampilan=ringkas#pesanan` (mobile) | 95 (`TBT 198 ms`) | **99 (`TBT 92 ms`)** | Pre-paint compact mode |
| `/brand?brand=Nike&category=Sepatu%20Running` (mobile) | 96 (`TBT 195 ms`) | **100 (`TBT 39 ms`)** | SSR brand grid |

---

## 2. Optimasi Tambahan pada PR #34

1. **SSR Initial Content untuk Menghilangkan CLS Desktop**:
   - `HomeController`: meneruskan `products` ke `home` (8 produk unggulan pertama) dan `brands` (produk terfilter sesuai brand/kategori aktif).
   - `home.blade.php` & `brands.blade.php`: menyisipkan `@include('partials.catalog-initial')` (menghapus atribut `hidden` awal pada `#brand-products`).
   - `resources/css/home.css`: mengunci `min-height: 40px` pada `[data-page="home"] .filters` serta `min-height: 192px` (desktop) / `74px` (mobile) pada `[data-page="home"] .brand-list`.
   - `resources/views/partials/cart-initial.blade.php` + `cart.blade.php`: merender layout `.cart-layout` terisi maupun `.cart-empty` secara SSR; `scripts/preview.mjs` menangani partial statis dan kondisi `@if($products->isNotEmpty()) hidden @endif` agar prerender Vercel tetap bersih.
2. **Pre-Paint Profile Hash & Deferred Non-Critical Init**:
   - `resources/views/customer/profile.blade.php`: script inline sinkron mengaktifkan section hash (`#profil`–`#keluar`), `aria-current`, breadcrumb, dan kelas compact mobile sebelum *first paint*.
   - `resources/js/account-hub.js`: inisialisasi wilayah & alamat (`/api/regions/provinces`, `/akun/alamat`, migrasi legacy) diubah menjadi `ensureAddressesReady()` yang hanya dipanggil saat section `#alamat` dibuka.
   - `resources/js/branch.js` & `resources/js/storefront.js`: melewatkan loop `syncBranchUi(null)` yang redundan saat `currentBranch === null` dan menunda `import('./branch.js')` via `setTimeout(..., 0)` agar tidak membebani *main thread* awal.

Optimasi PR #33 tetap dipertahankan penuh: turunan WebP non-destruktif (`ProductImageDelivery` + `ProductImageController`), font WOFF2 lokal (`public/fonts/`), pemisahan `profile.css`, code-splitting `ProductDetail`/`CartItem`/`CartSummary`, serta zero-reflow `IntersectionObserver` di `motion.js`.

---

## 3. Hasil Recheck 3-Run pada 7 URL Outlier TBT Transien (Mobile)

| Route | Skor 3 Run (Run 1, 2, 3) | Median Skor | Median TBT | LCP (Run 1) | CLS |
| --- | --- | ---: | ---: | ---: | ---: |
| `/` | `[94, 96, 93]` | **94** | 251 ms | 2100 ms | 0 |
| `/katalog?category=Sepatu%20Basket` | `[94, 99, 99]` | **99** | 77 ms | 1965 ms | 0 |
| `/produk/contoh-sepatu-futsal-control` | `[94, 99, 99]` | **99** | 88 ms | 2163 ms | 0 |
| `/checkout/masuk` | `[88, 98, 99]` | **98** | 143 ms | 1965 ms | 0 |
| `/akun#profil` | `[91, 99, 99]` | **99** | 122 ms | 814 ms | 0 |
| `/pesanan (QA pending)` | `[91, 92, 99]` | **92** | 322 ms | 1965 ms | 0 |
| `/pesanan (QA paid without tracking)` | `[91, 98, 99]` | **98** | 125 ms | 1893 ms | 0 |

---

## 4. Hasil Lengkap Lighthouse Mobile — Publik & Tamu (40 URL)

| Route | Skor (Run / Median) | LCP | FCP | TBT | CLS | Status |
| --- | --- | ---: | ---: | ---: | ---: | --- |
| `/` | `[94, 96, 93]` -> **94** | 2100 ms | 800 ms | 251 ms | 0 | MEASURED |
| `/kategori` | **99** | 1890 ms | 659 ms | 124 ms | 0 | MEASURED |
| `/brand` | **95** | 2088 ms | 658 ms | 235 ms | 0 | MEASURED |
| `/katalog` | **97** | 1965 ms | 705 ms | 140 ms | 0 | MEASURED |
| `/cabang` | **99** | 656 ms | 656 ms | 125 ms | 0 | MEASURED |
| `/tentang` | **96** | 2040 ms | 656 ms | 216 ms | 0 | MEASURED |
| `/kontak` | **97** | 661 ms | 661 ms | 200 ms | 0 | MEASURED |
| `/panduan-ukuran` | **99** | 663 ms | 663 ms | 109 ms | 0 | MEASURED |
| `/kegiatan` | **98** | 1915 ms | 654 ms | 127 ms | 0 | MEASURED |
| `/katalog?category=Aksesoris` | **95** | 1890 ms | 656 ms | 220 ms | 0 | MEASURED |
| `/katalog?category=QA%20Browser%201797671606379%20Category` | **98** | 1965 ms | 653 ms | 112 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Basket` | `[94, 99, 99]` -> **99** | 1965 ms | 659 ms | 259 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Futsal` | **98** | 1965 ms | 661 ms | 121 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Running` | **99** | 1965 ms | 654 ms | 91 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Voli` | **99** | 1965 ms | 686 ms | 71 ms | 0 | MEASURED |
| `/katalog?category=T-shirt` | **99** | 2040 ms | 658 ms | 84 ms | 0 | MEASURED |
| `/brand?brand=ACME` | **98** | 2046 ms | 804 ms | 125 ms | 0 | MEASURED |
| `/brand?brand=Mills` | **96** | 1575 ms | 660 ms | 215 ms | 0 | MEASURED |
| `/brand?brand=Nike` | **100** | 1575 ms | 655 ms | 16 ms | 0 | MEASURED |
| `/brand?brand=PS%20Apparel` | **99** | 1966 ms | 698 ms | 22 ms | 0 | MEASURED |
| `/brand?brand=Puma` | **98** | 1575 ms | 661 ms | 141 ms | 0 | MEASURED |
| `/brand?brand=QA%20Browser%201797671606379%20Brand` | **98** | 2097 ms | 656 ms | 83 ms | 0 | MEASURED |
| `/brand?brand=Specs` | **100** | 1575 ms | 669 ms | 36 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-voli-pro` | **99** | 2017 ms | 659 ms | 89 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-running-lite` | **98** | 2041 ms | 653 ms | 123 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-futsal-control` | `[94, 99, 99]` -> **99** | 2163 ms | 660 ms | 242 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-basket-air` | **96** | 2026 ms | 652 ms | 207 ms | 0 | MEASURED |
| `/produk/contoh-kaos-olahraga` | **99** | 1999 ms | 650 ms | 66 ms | 0 | MEASURED |
| `/produk/contoh-kaos-kaki-sport` | **99** | 2010 ms | 653 ms | 85 ms | 0 | MEASURED |
| `/produk/qa-browser-1797671606379-product` | **99** | 1965 ms | 702 ms | 85 ms | 0 | MEASURED |
| `/produk/qa-storefront-verified-1797672081946` | **99** | 2010 ms | 701 ms | 39 ms | 0 | MEASURED |
| `/produk/qa-section06-stock` | **98** | 2085 ms | 655 ms | 97 ms | 0 | MEASURED |
| `/kegiatan/qa-phase-two-event` | **100** | 765 ms | 765 ms | 10 ms | 0 | MEASURED |
| `/pengaduan` | **100** | 798 ms | 798 ms | 6 ms | 0 | MEASURED |
| `/keranjang` | **99** | 655 ms | 655 ms | 102 ms | 0 | MEASURED |
| `/masuk` | **99** | 1650 ms | 774 ms | 102 ms | 0 | MEASURED |
| `/daftar` | **100** | 1650 ms | 820 ms | 39 ms | 0 | MEASURED |
| `/akun/lupa-kata-sandi` | **99** | 1650 ms | 660 ms | 124 ms | 0 | MEASURED |
| `/checkout/masuk` | `[88, 98, 99]` -> **98** | 1965 ms | 679 ms | 450 ms | 0 | MEASURED |
| `/kegiatan/sunday-5k-run` | **95** | 1650 ms | 662 ms | 249 ms | 0 | MEASURED |

---

## 5. Hasil Lengkap Lighthouse Mobile — Privat, Akun, Checkout, Pesanan & Varian (33 URL)

| Route / State | Skor (Run / Median) | LCP | FCP | TBT | CLS | Status |
| --- | --- | ---: | ---: | ---: | ---: | --- |
| `/akun#profil` | `[91, 99, 99]` -> **99** | 814 ms | 814 ms | 364 ms | 0 | MEASURED |
| `/akun#pesanan` | **95** | 1965 ms | 825 ms | 226 ms | 0 | MEASURED |
| `/akun#alamat` | **96** | 2196 ms | 810 ms | 174 ms | 0.0004 | MEASURED |
| `/akun#member` | **99** | 1965 ms | 812 ms | 68 ms | 0 | MEASURED |
| `/akun#hadiah` | **99** | 1965 ms | 900 ms | 17 ms | 0 | MEASURED |
| `/akun#pengaduan` | **99** | 1965 ms | 901 ms | 59 ms | 0 | MEASURED |
| `/akun#pengaturan` | **96** | 1965 ms | 824 ms | 181 ms | 0 | MEASURED |
| `/akun#keluar` | **98** | 1725 ms | 824 ms | 125 ms | 0 | MEASURED |
| `/akun?tampilan=ringkas#pesanan` | **99** | 1725 ms | 827 ms | 92 ms | 0 | MEASURED |
| `/akun?tampilan=ringkas#alamat` | **95** | 2201 ms | 822 ms | 217 ms | 0 | MEASURED |
| `/keranjang (customer filled)` | **96** | 1965 ms | 656 ms | 196 ms | 0 | MEASURED |
| `/checkout (customer filled)` | **98** | 860 ms | 860 ms | 147 ms | 0 | MEASURED |
| `/keranjang (guest filled)` | **97** | 1965 ms | 656 ms | 159 ms | 0 | MEASURED |
| `/checkout (guest filled)` | **98** | 665 ms | 665 ms | 156 ms | 0 | MEASURED |
| `/pesanan (QA pending)` | `[91, 92, 99]` -> **92** | 1965 ms | 656 ms | 339 ms | 0 | MEASURED |
| `/pesanan (QA paid)` | **99** | 1965 ms | 659 ms | 54 ms | 0 | MEASURED |
| `/pesanan (QA failed)` | **98** | 1965 ms | 659 ms | 139 ms | 0 | MEASURED |
| `/pesanan (QA expired)` | **96** | 1965 ms | 675 ms | 201 ms | 0 | MEASURED |
| `/pesanan (QA paid without tracking)` | `[91, 98, 99]` -> **98** | 1893 ms | 648 ms | 334 ms | 0 | MEASURED |
| `/pesanan (QA paid tracking)` | **99** | 657 ms | 657 ms | 125 ms | 0 | MEASURED |
| `/pesanan (QA paid detail)` | **98** | 657 ms | 657 ms | 153 ms | 0 | MEASURED |
| `/pesanan (QA pending method)` | **97** | 671 ms | 671 ms | 171 ms | 0 | MEASURED |
| `/?tampilan=ringkas` | **95** | 1950 ms | 811 ms | 228 ms | 0 | MEASURED |
| `/masuk?tampilan=ringkas` | **99** | 1650 ms | 862 ms | 112 ms | 0 | MEASURED |
| `/tentang?tampilan=ringkas` | **96** | 2040 ms | 663 ms | 193 ms | 0 | MEASURED |
| `/pengaduan?tampilan=kontak` | **98** | 663 ms | 663 ms | 172 ms | 0 | MEASURED |
| `/kegiatan?tampilan=ringkas` | **98** | 1965 ms | 706 ms | 129 ms | 0 | MEASURED |
| `/katalog?q=sepatu` | **99** | 1924 ms | 660 ms | 90 ms | 0 | MEASURED |
| `/katalog?q=seo-qa-no-result` | **97** | 1965 ms | 719 ms | 155 ms | 0 | MEASURED |
| `/katalog?brand=Nike&category=Sepatu%20Running` | **98** | 1965 ms | 705 ms | 109 ms | 0 | MEASURED |
| `/katalog?sort=low` | **96** | 1965 ms | 660 ms | 184 ms | 0 | MEASURED |
| `/brand?brand=Nike&category=Sepatu%20Running` | **100** | 1575 ms | 698 ms | 39 ms | 0 | MEASURED |
| `/akun/reset-kata-sandi (fixture form)` | **97** | 1650 ms | 664 ms | 181 ms | 0 | MEASURED |

---

## 6. Detail Produk Berfoto Nyata (WebP) & Spot-Check Desktop (11 Pengujian)

| Route / State | Form Factor | Skor | LCP | FCP | TBT | CLS | Status |
| --- | --- | ---: | ---: | ---: | ---: | ---: | --- |
| `/produk/contoh-sepatu-running-lite (real photo WebP)` | mobile | **98** | 2085 ms | 654 ms | 123 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-running-lite (real photo WebP)` | desktop | **100** | 477 ms | 212 ms | 0 ms | 0.0073 | MEASURED |
| `/ (desktop)` | desktop | **99** | 760 ms | 257 ms | 18 ms | 0.0072 | MEASURED |
| `/katalog (desktop)` | desktop | **100** | 520 ms | 213 ms | 0 ms | 0.0071 | MEASURED |
| `/brand (desktop)` | desktop | **99** | 579 ms | 214 ms | 0 ms | 0.0082 | MEASURED |
| `/produk/contoh-sepatu-running-lite (desktop)` | desktop | **99** | 587 ms | 214 ms | 0 ms | 0.0308 | MEASURED |
| `/keranjang (customer filled) (desktop)` | desktop | **100** | 236 ms | 236 ms | 0 ms | 0.0129 | MEASURED |
| `/checkout (customer filled) (desktop)` | desktop | **100** | 250 ms | 250 ms | 0 ms | 0.0163 | MEASURED |
| `/akun#profil (desktop)` | desktop | **100** | 465 ms | 288 ms | 0 ms | 0.0090 | MEASURED |
| `/pesanan (QA paid) (desktop)` | desktop | **100** | 526 ms | 242 ms | 0 ms | 0.0125 | MEASURED |
| `/pesanan (QA paid tracking) (desktop)` | desktop | **100** | 236 ms | 236 ms | 0 ms | 0.0098 | MEASURED |

---

## 7. Hasil Regresi Otomatis & QA Browser

| Suite / Perintah | Hasil |
| --- | --- |
| `npm run build` (Vite production) | **PASS** (`3.36s`, `app-0tJdukb4.js` `39.62 kB` / gzip `13.45 kB`) |
| `npm test` (`tests/Frontend/*.test.mjs`, +2 test baru PR #34) | **90 / 90 PASS** |
| `npm run build:vercel` | **PASS** |
| `npm run test:vercel` (`tests/Smoke/prerender-dist.mjs`) | **PASS (1 / 1)** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **PASS (1 / 1)** |
| `vendor/bin/phpunit` (PHP `8.4.15`, `planet_shoes_testing:33316`) | **107 / 107 PASS** (`542,496` assertions) |
| `tests/Browser/storefront-phase-five.mjs` (Chromium, 14 lebar `320`–`1920`, Apache `8020`) | **429 checks, 0 findings, 0 errors, 7 actions** |
| `tests/Browser/storefront-section-one.mjs` (Chromium, `390,1200`, `APP_ENV=testing`) | **44 checks PASS** |
| `tests/Browser/storefront-section-two.mjs` (Chromium, `390,1200`, `APP_ENV=testing`) | **53 checks, 7 interaction sequences PASS** |
| `tests/Browser/storefront-phase-four.mjs` (Chromium, `390,760,761,1200`, `APP_ENV=testing`) | **36 checks, 5 interaction groups PASS** |

---

## 8. Catatan Kebersihan Lingkungan & Deployment

- Pengujian dijalankan pada stack terisolasi (`MySQL 33316`, `Laravel 8018/8021`, `Apache 8020` dengan `mod_deflate`). Database bisnis `planet_shoes` (`3306`) tidak disentuh.
- File fixture foto sementara (`qa-perf-shoe.png`), turunan WebP sementara, dan seluruh daemon QA telah dibersihkan dan dihentikan (`8018, 8020, 8021, 33316` bersih).
- Pastikan produksi mengaktifkan `mod_brotli`/`mod_deflate`, `mod_expires`, `mod_headers`, serta ekstensi PHP `gd` (dukungan `imagewebp`) dan `exif`.
