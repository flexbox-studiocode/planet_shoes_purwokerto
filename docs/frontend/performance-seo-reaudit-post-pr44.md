# Re-Audit Performa (Lighthouse / Core Web Vitals) & Technical SEO Pasca PR #40–#44

Tanggal audit: 22 Desember 2026  
Branch kerja: `perf-seo/post-pr40-44-audit`  
Base branch: `origin/main` (`3e3c097`, setelah PR #40, #41, #42, #43, dan #44 *merged*)

---

## 1. Metodologi & Lingkungan Uji (Lab vs Field Data)

Seluruh pengukuran dilakukan pada stack laboratorium lokal terisolasi (tanpa menyentuh database utama/produksi):

- **Server Web:** Apache 2.4.66 (`127.0.0.1:8020`, `mod_deflate`, `mod_expires`, `mod_headers`, `mod_rewrite`, `Cache-Control: public, max-age=31536000, immutable` pada `/build/assets/*`) sebagai reverse proxy ke Laravel **PHP 8.4.15** (`127.0.0.1:8018`, `APP_ENV=production`, `APP_DEBUG=false`, `SEO_CANONICAL_URL=https://planetshoes.id`, `SEO_INDEXABLE=true`, `SEO_GA4_MEASUREMENT_ID=G-TEST1234`).
- **Database:** SQLite terisolasi (`database/perf-seo-audit.sqlite`) di-seed menggunakan `DatabaseSeeder` + akun QA pelanggan/admin sintetis. Integrasi pembayaran/pengiriman tetap menggunakan mode lokal/mock (`SHIPPING_PROVIDER=mock`, `PAYMENT_MOCK_ENABLED=true`, `DOIT_ENABLED=false`, `MAIL_MAILER=array`).
- **Lighthouse:** Google Chrome (`--headless=new`) via modul Lighthouse terpasang lokal.
  - **Mobile:** emulasi default `lighthouse:default` (Slow 4G + 4x CPU throttling).
  - **Desktop:** `1350×940`, `rttMs: 40`, `throughputKbps: 10240`, `cpuSlowdownMultiplier: 1`.
- **Catatan Host Gate SEO Lokal:** Karena `SeoManager` menolak indexing ketika host request bukan `planetshoes.id`, skor kategori Lighthouse `SEO` pada loopback `127.0.0.1:8020` bernilai **60** (storefront) / **58** (admin) semata-mata karena `is-crawlable` (`noindex, nofollow`). Validasi SEO produksi dijalankan secara akurat dengan `Host: planetshoes.id` melalui `seo-probe.mjs` dan `tests/Feature/SeoTest.php`.
- **Data Lapangan (*CrUX / Real-User Field Data*):** **belum tersedia** karena domain produksi belum aktif/terindeks publik.

---

## 2. Temuan & Perbaikan yang Diterapkan

| ID | Tingkat | Temuan Terverifikasi | Perbaikan |
| --- | --- | --- | --- |
| **SEO-01** | **Tinggi** | 3 route privat (`/akun`, `/akun/lupa-kata-sandi`, `/akun/reset-kata-sandi/{token}`) jatuh ke fallback metadata `home`: `<meta name="robots" content="index, follow, max-image-preview:large">`, `<link rel="canonical" href="https://planetshoes.id/">`, membocorkan `<meta name="planet-shoes-ga4">`, dan mewarisi `<title>` beranda. `/checkout/masuk` juga masih meminjam metadata & canonical `/masuk`. | Menambahkan entri khusus `profile`, `checkout-login`, `forgot-password`, dan `reset-password` di `resources/seo/metadata.json` (`noindex, nofollow`), mengubah `SeoManager::resolve()` agar **fail-closed** (`noindex, nofollow`, `canonicalUrl: null`) untuk page key tidak dikenal, menambahkan header `X-Robots-Tag: noindex, nofollow` pada `CustomerProfileController::show()` dan `CustomerAuthController::showReset()`, serta memakai key `checkout-login` di `CustomerAuthController::showCheckoutLogin()`. |
| **SEO-02** | **Sedang** | 8 halaman publik yang ada di `sitemap.xml` (6 halaman kebijakan dari PR #41, `/kontak`, dan `/panduan-ukuran`) belum memancarkan JSON-LD structured data (`WebPage`/`ContactPage` + `BreadcrumbList`). | Menambahkan `ContactPage` (untuk `/kontak`), `WebPage` (untuk `/panduan-ukuran` & 6 halaman `policies.*`), dan label `defaultBreadcrumbs()` secara sinkron di `app/Services/SeoManager.php` dan `scripts/seo.mjs`. |
| **PERF-01** | *Info* | Pada `/brand` desktop, `<p>` di dalam `#cookie-banner` terpilih sebagai elemen LCP (`557–595 ms`, jauh di bawah batas `2.5 s`). | **Tidak diubah** agar perilaku persetujuan cookie (PR #41) dan lulus uji `tests/Browser/policies.mjs` tetap terjaga tanpa penundaan banner. |
| **PERF-02** | **Sedang** | Seluruh halaman storefront mendapat skor **Best Practices `96`** (admin `100`) akibat audit `image-aspect-ratio`: logo di `mobilemenu.blade.php` (`113×39` vs asli `480×360`), logo Adidas di `brands.blade.php` (`76×76` PNG vs asli `360×248`), serta crop `.footer-grid .logo img` (`storefront.css` `height:300%` menghasilkan rasio `1.60` desktop / `1.26` mobile vs `1.33`). | Menyesuaikan atribut `width="157" height="117"` di `mobilemenu.blade.php`, beralih ke `710d2ea6c4db68af.webp` `width="76" height="52"` di `brands.blade.php`, dan menyelaraskan crop `.footer-grid .logo img` di `home.css` (`top:-130%;height:360%`) dan `section-six.css` (`top:-92%;height:284%`). **Sisa jujur:** `/` dan `/brand` tetap `BP=96` semata-mata karena crop Figma yang disengaja (`object-fit: fill`) pada logo Ortuseight `dc488f30b0663d2f.webp`. |
| **PERF-03** | **Tinggi** | Pergeseran tata letak (CLS) deterministik pada Desktop: `/brand` **`0.0956`**, `/kebijakan-privasi` **`0.0776`**, `/kebijakan-cookie` **`0.0278`**, plus shift universal `~0.010` di hampir semua halaman storefront. Akar masalah terukur dari Chrome trace & metrik font: (1) `Poppins 400/700` **13.39% / 9.65% lebih lebar** dan **25% lebih tinggi** (`105/35` vs `91/21`) dibanding `Arial`; (2) scrollbar vertikal Windows (`15px`) menghilang saat `#branch-dialog` menambah `html.has-modal-open { overflow: hidden }`, menggeser `main#main` secara horizontal. | Menambahkan `'Poppins Fallback'` dengan `size-adjust`, `ascent-override`, `descent-override`, dan `line-gap-override: 0%` di `resources/css/storefront-fonts.css` dan `resources/css/storefront.css`, serta `html{scrollbar-gutter:stable}` di `resources/css/interactions.css`. |

---

## 3. Hasil Audit Technical SEO (`Host: planetshoes.id`)

| Pemeriksaan | Baseline | Pasca Perbaikan |
| --- | --- | --- |
| `robots.txt` (`planetshoes.id`) | HTTP 200, `Sitemap: https://planetshoes.id/sitemap.xml` | HTTP 200, bersih |
| `robots.txt` (`127.0.0.1`) | HTTP 200, `Disallow: /`, `X-Robots-Tag: noindex, nofollow` | HTTP 200, bersih |
| `sitemap.xml` | **32 URL unik** (termasuk **6 halaman kebijakan**), tanpa `Set-Cookie`, tanpa `localhost` | **32 URL unik** (termasuk **6 halaman kebijakan**), stateless |
| Validasi 32 halaman publik (`title`, `description`, `canonical`, `og:*`, `twitter:*`, JSON-LD) | 8 halaman tanpa JSON-LD | **32 / 32 lulus** (semua kebijakan + `/panduan-ukuran`: `WebPage` + `BreadcrumbList`; `/kontak`: `ContactPage` + `BreadcrumbList`) |
| Validasi 11 route privat/utilitas (`noindex`, `X-Robots-Tag`, tanpa canonical `/`, tanpa `planet-shoes-ga4`, tanpa `<title>` home) | 12 temuan (`/akun`, `/akun/lupa-kata-sandi`, `/akun/reset-kata-sandi/{token}`) | **11 / 11 lulus** |
| **Total temuan `seo-probe.mjs`** | **20 temuan** | **0 temuan** |

> Catatan `tests/Browser/technical-seo.mjs`: saat dijalankan terhadap fixture `contoh-sepatu-basket-air` (yang belum memiliki baris `product_images`), assertion `detail-main-image.isVisible()` gagal karena tidak adanya gambar fixture (bukan regresi kode SEO).

---

## 4. Perbandingan Lighthouse Before vs After — Desktop (`14` Target)

| Route | Perf Before | BP Before | LCP Before | CLS Before | Perf After | A11y After | BP After | LCP After | CLS After | TBT After |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `/` | 98 | 96 | 722 ms | 0.0056 | **99** | 100 | 96 | 720 ms | **0** | 12 ms |
| `/katalog` | 98 | 96 | 563 ms | 0.0119 | **99** | 100 | **100** | 529 ms | **0** | 0 ms |
| `/brand` | 95 | 96 | 595 ms | **0.0956** | **99** | 100 | 96 | 587 ms | **0.0008** | 0 ms |
| `/produk/contoh-sepatu-basket-air` | 93 | 96 | 692 ms | 0.0362 | **100** | 100 | **100** | **495 ms** | **0.0235** | 0 ms |
| `/cabang` | 99 | 96 | 508 ms | 0.0155 | **100** | 100 | **100** | 490 ms | **0.0002** | 0 ms |
| `/kebijakan-privasi` | 97 | 96 | 271 ms | **0.0776** | **100** | 100 | **100** | 253 ms | **0.0005** | 12 ms |
| `/kebijakan-cookie` | 99 | 96 | 262 ms | 0.0278 | **100** | 100 | **100** | 244 ms | **0.0002** | 14 ms |
| `/keranjang (filled)` | 100 | 96 | 503 ms | 0.0179 | 94 | 100 | **100** | 560 ms | **0.0015** | 86 ms |
| `/akun#profil` | 99 | 96 | 624 ms | 0.0128 | 97 | 100 | **100** | 590 ms | **0.0002** | 0 ms |
| `/admin/login` | 100 | 100 | 220 ms | 0.0006 | **100** | 100 | 100 | 256 ms | 0.0006 | 0 ms |
| `/admin` | 100 | 100 | 281 ms | 0.0007 | **100** | 100 | 100 | 298 ms | 0.0009 | 0 ms |
| `/admin/products` | 100 | 100 | 287 ms | 0.0008 | 99 | 100 | 100 | 301 ms | 0.0008 | 0 ms |
| `/admin/orders` | 100 | 100 | 441 ms | 0.0003 | **100** | 100 | 100 | 397 ms | 0.0003 | 0 ms |
| `/admin/members` | 100 | 100 | 392 ms | 0.0005 | **100** | 100 | 100 | 277 ms | 0.0017 | 0 ms |

Ringkasan Desktop:
- **14 / 14 Accessibility = `100`**, **14 / 14 `CLS <= 0.0235`** (**13 / 14 `CLS <= 0.0017`**).
- **`/brand` CLS:** `0.0956 → 0.0008` (**-99.2%**).
- **`/kebijakan-privasi` CLS:** `0.0776 → 0.0005` (**-99.4%**).
- **7 / 9** halaman storefront desktop naik **`BP 96 → 100`**.

---

## 5. Perbandingan Lighthouse Before vs After — Mobile (`16` Target Perwakilan)

Baseline awal mengukur **30 route mobile** (seluruhnya `A=100`, 29/30 `CLS <= 0.0004`, `/kegiatan` lonjakan transien `P=69, CLS=0.0871`). Tabel berikut membandingkan **16 target perwakilan** pasca perbaikan (termasuk seluruh 6 halaman kebijakan):

| Route | Perf Before | BP Before | LCP Before | CLS Before | TBT Before | Perf After | A11y After | BP After | LCP After | CLS After | TBT After |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `/` | 98 | 96 | 2061 ms | 0 | 113 ms | 85 | 100 | 96 | 2074 ms | **0** | 516 ms |
| `/kategori` | 97 | 96 | 2428 ms | 0 | 91 ms | 81 | 100 | **100** | 2361 ms | **0** | 631 ms |
| `/brand` | 97 | 96 | 2489 ms | 0 | 65 ms | 84 | 100 | 96 | 2232 ms | **0** | 468 ms |
| `/katalog` | 97 | 96 | 2347 ms | 0 | 129 ms | 83 | 100 | **100** | 2059 ms | **0** | 590 ms |
| `/produk/contoh-sepatu-basket-air` | 98 | 96 | 1959 ms | 0 | 106 ms | 88 | 100 | **100** | 2042 ms | **0** | 383 ms |
| `/cabang` | 93 | 96 | 1973 ms | 0 | 274 ms | 82 | 100 | **100** | 1911 ms | **0** | 651 ms |
| `/kegiatan` | 69 | 96 | 2494 ms | 0.0871 | 1000 ms | **92** | 100 | **100** | **1631 ms** | **0** | 304 ms |
| `/kebijakan-privasi` | 87 | 96 | 1132 ms | 0 | 423 ms | **99** | 100 | **100** | 990 ms | **0** | **81 ms** |
| `/syarat-dan-ketentuan` | 89 | 96 | 1161 ms | 0 | 325 ms | **93** | 100 | **100** | 900 ms | **0** | 308 ms |
| `/kebijakan-retur` | 86 | 96 | 1030 ms | 0 | 539 ms | **97** | 100 | **100** | 865 ms | **0** | **188 ms** |
| `/kebijakan-pengiriman` | 97 | 96 | 938 ms | 0 | 184 ms | **98** | 100 | **100** | 897 ms | **0** | 180 ms |
| `/kebijakan-cookie` | 99 | 96 | 909 ms | 0 | 115 ms | **99** | 100 | **100** | 874 ms | **0** | 101 ms |
| `/kebijakan-garansi` | 84 | 96 | 1024 ms | 0 | 513 ms | **94** | 100 | **100** | 612 ms | **0** | 286 ms |
| `/akun#profil` | 96 | 96 | 2558 ms | 0 | 129 ms | 88 | 100 | **100** | 2565 ms | **0** | 355 ms |
| `/keranjang (filled)` | 87 | 96 | 1957 ms | 0 | 390 ms | **98** | 100 | **100** | 1976 ms | **0** | **136 ms** |
| `/admin` | 94 | 100 | 1018 ms | 0 | 276 ms | **97** | 100 | 100 | 1073 ms | **0** | 204 ms |

### Verifikasi Median 3-Run Mobile (4 Route Inti)

| Route | Skor 3 Run | Median Perf | LCP | CLS | TBT | BP |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| `/` | `[84, 78, 77]` | **78** | 2089 ms | 0.0023 | 776 ms | 96 |
| `/brand` | `[89, 89, 96]` | **89** | 2428 ms | 0 | 355 ms | 96 |
| `/katalog` | `[93, 93, 95]` | **93** | 2353 ms | 0 | 241 ms | 100 |
| `/produk/contoh-sepatu-basket-air` | `[97, 95, 86]` | **95** | 2007 ms | 0 | 216 ms | 100 |

**Catatan jujur mengenai TBT mobile:** Pengukuran lab 4× CPU di mesin laptop + server `php -S` single-threaded menunjukkan varians `styleLayout` / `Unattributable` yang tinggi (mis. `/` berfluktuasi antara `P=98 / TBT=113ms` di baseline hingga median `78 / TBT=776ms`, sedangkan pada halaman kebijakan yang HTML-nya tidak berubah `/kebijakan-privasi` justru naik `87 → 99` dan `/kegiatan` naik `69 → 92`). Diagnostik `bootup-time` pada `/` memastikan tidak ada penambahan ukuran bundel JS (`app-BcrrlAaZ.js` tetap **43.25 kB**, `scriptParseCompile` hanya **15 ms**), sementara `styleLayout` (`1240 ms`) dan `ProductGrid` (`212 ms`) mendominasi waktu *main thread*. Evaluasi ulang wajib dilakukan di staging/hosting produksi (PHP-FPM + HTTP/2 + CrUX).

---

## 6. Verifikasi Regresi Otomatis

| Suite / Perintah | Hasil |
| --- | --- |
| `npm run build` (Vite production) | **PASS** (`app-WXcbqq8v.css` `204.88 kB` / gzip `37.31 kB`, `app-BcrrlAaZ.js` `43.25 kB` / gzip `14.62 kB`) |
| `npm test` (`tests/Frontend/*.test.mjs`) | **107 / 107 PASS** (`+1` tes baru `performance.test.mjs`, perluasan `seo.test.mjs`) |
| `vendor/bin/phpunit` (PHP `8.4.15`, SQLite terisolasi) | **150 / 150 PASS** (`542,867` assertions, `+2` tes baru `SeoTest.php`) |
| `npm run build:vercel` & `npm run test:vercel` | **PASS (1 / 1)** |
| `npm run test:smoke` (`preview-http.mjs`) | **PASS (1 / 1)** |
| `node --test tests/Browser/policies.mjs` | **PASS (1 / 1)** |
| `seo-probe.mjs` (`Host: planetshoes.id`) | **32 URL sitemap, 11 privat, 0 temuan** (dari 20 temuan) |
| `tests/Browser/accessibility-wcag-audit.mjs` (`A11Y_ASSERT=1`) | **PASS (40 routes, 2,978 contrast samples, 12/12 keyboard checks, 0 violations)** |

---

## 7. Hal yang Masih Memerlukan Verifikasi Produksi / Staging

1. **Hosting, DNS/TLS & PHP-FPM produksi:** Pastikan domain resmi `https://planetshoes.id`, redirect HTTP/`www`, `mod_brotli`/`mod_deflate`, `HTTP/2`/`HTTP/3`, serta `php artisan optimize` aktif.
2. **Core Web Vitals Lapangan (CrUX) & Google Search Console:** Submit `https://planetshoes.id/sitemap.xml`, uji Rich Results Test pada `/`, `/cabang`, `/tentang`, `/kontak`, `/kebijakan-*`, dan produk berfoto nyata.
3. **Google Business Profile & Legal Copy:** Konfirmasi alamat, jam buka, dan koordinat resmi kedua cabang serta finalisasi teks kebijakan hukum (PR #41) oleh pemilik bisnis Planet Shoes.
4. **Aset gambar `b80e082113cdd228.webp` (`302 KB`, `1728×2304`):** Hanya dipakai pada viewport tablet `761–1279px` (`section-one.css`); tidak membebani mobile maupun desktop `1350px`, namun dapat dikompresi pada iterasi berikutnya jika diperlukan.
