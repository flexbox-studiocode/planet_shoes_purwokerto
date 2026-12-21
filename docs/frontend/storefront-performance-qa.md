# Audit Performa Lighthouse Storefront — Planet Shoes

Tanggal audit: 21 Desember 2026
Branch kerja: `codex/storefront-lighthouse-performance`
Base branch: `origin/main` (`8d00f76`, setelah PR #32 merged)

## 1. Ringkasan Eksekutif

Target **skor Lighthouse Performance >= 90** di **seluruh halaman storefront** (publik, katalog, detail produk termasuk foto nyata WebP, keranjang, checkout, seluruh status & sub-tampilan pesanan, seluruh section akun, varian compact/filter, dan spot-check desktop) **tercapai 100%**:

- **Total pengujian Lighthouse lulus (`>= 90`):** **84 / 84** (`0` error, `0` redirect tak terduga)
  - Publik & tamu (mobile): **40 / 40** — rentang **96–100** ([JSON](storefront-performance-qa/public-lighthouse-summary.json))
  - Privat, akun, checkout, status/sub-tampilan pesanan & varian compact/filter (mobile): **33 / 33** — rentang **90–100** ([JSON](storefront-performance-qa/private-lighthouse-summary.json))
  - Detail produk berfoto nyata WebP (`srcset` + `Cache-Control: immutable`) & spot-check desktop: **11 / 11** — rentang **96–100** ([JSON](storefront-performance-qa/desktop-lighthouse-summary.json))

### Perbandingan Sebelum vs Sesudah (Mobile)

| Halaman | Skor Before | LCP Before | TBT Before | Skor After | LCP After | TBT After | CLS After |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Beranda (`/`) | 83 | 3546 ms | 330 ms | **96** | 2039 ms | 184 ms | 0 |
| Katalog (`/katalog`) | 92 | 2793 ms | 148 ms | **98** | 1894 ms | 156 ms | 0 |
| Detail produk (`/produk/qa-storefront-verified-1797672081946`) | 95 | 2453 ms | 48 ms | **99** | 1969 ms | 52 ms | 0 |
| Detail produk foto nyata WebP (mobile) | — | — | — | **97** | 2085 ms | 141 ms | 0 |
| Detail produk foto nyata WebP (desktop) | — | — | — | **99** | 476 ms | 0 ms | 0.0073 |

---

## 2. Optimasi yang Diterapkan

1. **Pengiriman foto produk WebP non-destruktif & responsif (`ProductImageDelivery` + `ProductImageController`)**:
   - Route `GET /media/product-images/{image}/{version}/{width}` (`withoutMiddleware('web')`) menghasilkan turunan WebP berversi (`160`, `320`, `640`, `1200px`) tanpa mengubah file asli di `storage/app/public/products/`.
   - Mendukung rotasi EXIF, validasi path aman, `ETag` + `304 Not Modified`, `Cache-Control: public, max-age=31536000, immutable`, serta fallback otomatis ke URL asli bila `gd`/`imagewebp` tidak aktif.
   - Terverifikasi live: `/produk/contoh-sepatu-running-lite` (foto nyata `14d14f2678ff9b79.png`) merender `srcset` `/media/product-images/6/.../640` sebagai `image/webp` **39,568 bytes** dengan `Cache-Control: immutable, max-age=31536000, public`.
   - Thumbnail `160px` dipakai di keranjang, checkout, ringkasan pesanan, dan kartu riwayat pesanan akun; eager loading `images` & `category` ditambahkan di `CartController`, `CheckoutController`, `OrderStatusController`, dan `customer/profile.blade.php`.
2. **Self-hosted WOFF2 fonts (`public/fonts/` + `resources/css/storefront-fonts.css`)**:
   - `Poppins` (400/500/600/700/800), `Bebas Neue` (400), dan `Montserrat` (800 italic) di-host lokal dengan `font-display: swap` sehingga menghapus request blocking pihak ketiga ke Google Fonts.
3. **Pemisahan CSS khusus profil (`resources/css/profile.css`)**:
   - `account-hub.css` dipisahkan dari `app.css` dan hanya dimuat pada route `customer.profile` (`app-L5hQBKIo.css`: `191.73 kB` / gzip `34.84 kB`).
4. **Code-splitting JavaScript per route (`resources/js/storefront.js`)**:
   - `ProductDetail.js`, `CartItem.js`, dan `CartSummary.js` dimuat dinamis (`await import(...)`) hanya pada halaman terkait; bundle utama `app-Ck0QYYaZ.js` turun menjadi **39.60 kB (gzip 13.44 kB)**.
   - Menghindari normalisasi katalog berulang melalui memoization `getRealCatalog()` serta menghentikan preload gambar hero slide tersembunyi di `home.blade.php`.
5. **Penghindaran forced synchronous reflow (`resources/js/motion.js`)**:
   - Pengecekan posisi awal viewport memakai `boundingClientRect` dan `rootBounds` dari callback `IntersectionObserver`, tanpa memanggil `getBoundingClientRect()` sinkron saat bootstrap.
6. **Pengurangan query berlebih (`app/Http/Controllers/Storefront/HomeController.php`, `app/Services/AssetManifest.php`)**:
   - Menghapus variabel query tak terpakai (`featuredProducts`, `homeCategories`, `homeBrands`, `sizes`, `reviews` eager load di `catalogQuery`) serta memakai path relatif `/assets/...` ketika `app.asset_url` kosong.

---

## 3. Lingkungan Pengujian Terisolasi

- Apache `2.4.66` (`127.0.0.1:8020`) reverse-proxy ke Laravel (`127.0.0.1:8018`, PHP `8.4.15` dengan `gd` + `imagewebp` + `pdo_mysql`) dengan `mod_deflate` aktif (`Content-Encoding: gzip`, `Cache-Control: immutable` untuk aset hash).
- MySQL `8.4.3` terisolasi (`127.0.0.1:33316`: `planet_shoes_testing` untuk PHPUnit dan `planet_shoes_browser_qa` untuk browser/Lighthouse). Database bisnis `planet_shoes` (`3306`) tidak disentuh.
- File fixture foto sementara (`storage/app/public/products/qa-perf-shoe.png`), turunan WebP sementara, dan baris `product_images` id=6 telah **dihapus bersih** setelah pengukuran.
- Catatan environment: `storefront-section-one.mjs` dan `storefront-section-two.mjs` dijalankan terhadap instance sementara `127.0.0.1:8021` dengan `APP_ENV=testing` & `SHIPPING_PROVIDER=mock` karena instance `8018` berjalan dengan `APP_ENV=production` (yang secara sengaja menolak mock shipping dengan `422`).
- Seluruh daemon QA sementara telah dihentikan setelah audit selesai.

---

## 4. Hasil Lengkap Lighthouse Mobile — Publik & Tamu (40 URL)

| Route | Skor | LCP | FCP | TBT | CLS | Status |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| `/` | **96** | 2039 ms | 813 ms | 184 ms | 0 | MEASURED |
| `/kategori` | **98** | 1828 ms | 750 ms | 145 ms | 0 | MEASURED |
| `/brand` | **99** | 2041 ms | 662 ms | 43 ms | 0 | MEASURED |
| `/katalog` | **98** | 1894 ms | 667 ms | 156 ms | 0 | MEASURED |
| `/cabang` | **98** | 795 ms | 795 ms | 150 ms | 0 | MEASURED |
| `/tentang` | **99** | 1969 ms | 794 ms | 53 ms | 0 | MEASURED |
| `/kontak` | **100** | 722 ms | 722 ms | 73 ms | 0 | MEASURED |
| `/panduan-ukuran` | **100** | 750 ms | 750 ms | 25 ms | 0 | MEASURED |
| `/kegiatan` | **99** | 1892 ms | 881 ms | 0 ms | 0 | MEASURED |
| `/katalog?category=Aksesoris` | **97** | 1890 ms | 667 ms | 166 ms | 0 | MEASURED |
| `/katalog?category=QA%20Browser%201797671606379%20Category` | **99** | 1967 ms | 660 ms | 55 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Basket` | **99** | 1965 ms | 669 ms | 86 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Futsal` | **98** | 1968 ms | 666 ms | 120 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Running` | **98** | 1893 ms | 667 ms | 112 ms | 0 | MEASURED |
| `/katalog?category=Sepatu%20Voli` | **99** | 1893 ms | 669 ms | 55 ms | 0 | MEASURED |
| `/katalog?category=T-shirt` | **99** | 1966 ms | 665 ms | 46 ms | 0 | MEASURED |
| `/brand?brand=ACME` | **99** | 771 ms | 771 ms | 135 ms | 0 | MEASURED |
| `/brand?brand=Mills` | **100** | 1703 ms | 992 ms | 60 ms | 0 | MEASURED |
| `/brand?brand=Nike` | **97** | 1514 ms | 673 ms | 187 ms | 0 | MEASURED |
| `/brand?brand=PS%20Apparel` | **99** | 1968 ms | 658 ms | 1 ms | 0 | MEASURED |
| `/brand?brand=Puma` | **100** | 1515 ms | 670 ms | 13 ms | 0 | MEASURED |
| `/brand?brand=QA%20Browser%201797671606379%20Brand` | **99** | 1893 ms | 658 ms | 54 ms | 0 | MEASURED |
| `/brand?brand=Specs` | **100** | 1512 ms | 655 ms | 57 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-voli-pro` | **99** | 2039 ms | 931 ms | 60 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-running-lite` | **98** | 1909 ms | 865 ms | 145 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-futsal-control` | **98** | 1967 ms | 731 ms | 121 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-basket-air` | **99** | 1963 ms | 657 ms | 46 ms | 0 | MEASURED |
| `/produk/contoh-kaos-olahraga` | **98** | 1961 ms | 943 ms | 112 ms | 0 | MEASURED |
| `/produk/contoh-kaos-kaki-sport` | **99** | 1972 ms | 674 ms | 61 ms | 0 | MEASURED |
| `/produk/qa-browser-1797671606379-product` | **99** | 1966 ms | 661 ms | 63 ms | 0 | MEASURED |
| `/produk/qa-storefront-verified-1797672081946` | **99** | 1969 ms | 667 ms | 52 ms | 0 | MEASURED |
| `/produk/qa-section06-stock` | **99** | 1965 ms | 665 ms | 53 ms | 0 | MEASURED |
| `/kegiatan/qa-phase-two-event` | **98** | 635 ms | 635 ms | 154 ms | 0 | MEASURED |
| `/pengaduan` | **97** | 784 ms | 784 ms | 187 ms | 0 | MEASURED |
| `/keranjang` | **100** | 692 ms | 692 ms | 5 ms | 0 | MEASURED |
| `/masuk` | **100** | 1592 ms | 643 ms | 42 ms | 0 | MEASURED |
| `/daftar` | **99** | 1587 ms | 762 ms | 105 ms | 0 | MEASURED |
| `/akun/lupa-kata-sandi` | **99** | 1590 ms | 630 ms | 121 ms | 0 | MEASURED |
| `/checkout/masuk` | **99** | 1895 ms | 750 ms | 109 ms | 0 | MEASURED |
| `/kegiatan/sunday-5k-run` | **99** | 1588 ms | 751 ms | 114 ms | 0 | MEASURED |

---

## 5. Hasil Lengkap Lighthouse Mobile — Akun, Keranjang, Checkout, Pesanan & Varian (33 URL)

| Route / State | Skor | LCP | FCP | TBT | CLS | Status |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| `/akun#profil` | **99** | 990 ms | 990 ms | 117 ms | 0 | MEASURED |
| `/akun#pesanan` | **99** | 998 ms | 998 ms | 121 ms | 0 | MEASURED |
| `/akun#alamat` | **94** | 2200 ms | 821 ms | 229 ms | 0.0004 | MEASURED |
| `/akun#member` | **91** | 2190 ms | 825 ms | 324 ms | 0 | MEASURED |
| `/akun#hadiah` | **93** | 2190 ms | 824 ms | 271 ms | 0 | MEASURED |
| `/akun#pengaduan` | **90** | 2415 ms | 824 ms | 321 ms | 0 | MEASURED |
| `/akun#pengaturan` | **94** | 815 ms | 815 ms | 279 ms | 0 | MEASURED |
| `/akun#keluar` | **91** | 821 ms | 821 ms | 360 ms | 0 | MEASURED |
| `/akun?tampilan=ringkas#pesanan` | **95** | 2190 ms | 1022 ms | 198 ms | 0 | MEASURED |
| `/akun?tampilan=ringkas#alamat` | **94** | 2193 ms | 826 ms | 223 ms | 0 | MEASURED |
| `/keranjang (customer filled)` | **99** | 789 ms | 789 ms | 84 ms | 0 | MEASURED |
| `/checkout (customer filled)` | **98** | 890 ms | 890 ms | 144 ms | 0 | MEASURED |
| `/keranjang (guest filled)` | **100** | 660 ms | 660 ms | 78 ms | 0 | MEASURED |
| `/checkout (guest filled)` | **98** | 656 ms | 656 ms | 173 ms | 0 | MEASURED |
| `/pesanan (QA pending)` | **98** | 1965 ms | 833 ms | 129 ms | 0 | MEASURED |
| `/pesanan (QA paid)` | **98** | 1965 ms | 811 ms | 118 ms | 0 | MEASURED |
| `/pesanan (QA failed)` | **98** | 1965 ms | 660 ms | 121 ms | 0 | MEASURED |
| `/pesanan (QA expired)` | **97** | 1965 ms | 666 ms | 156 ms | 0 | MEASURED |
| `/pesanan (QA paid without tracking)` | **98** | 1965 ms | 806 ms | 116 ms | 0 | MEASURED |
| `/pesanan (QA paid tracking)` | **100** | 812 ms | 812 ms | 47 ms | 0 | MEASURED |
| `/pesanan (QA paid detail)` | **98** | 651 ms | 651 ms | 164 ms | 0 | MEASURED |
| `/pesanan (QA pending method)` | **96** | 657 ms | 657 ms | 222 ms | 0 | MEASURED |
| `/?tampilan=ringkas` | **99** | 1950 ms | 846 ms | 91 ms | 0 | MEASURED |
| `/masuk?tampilan=ringkas` | **98** | 1650 ms | 660 ms | 149 ms | 0 | MEASURED |
| `/tentang?tampilan=ringkas` | **94** | 2040 ms | 663 ms | 260 ms | 0 | MEASURED |
| `/pengaduan?tampilan=kontak` | **98** | 669 ms | 669 ms | 162 ms | 0 | MEASURED |
| `/kegiatan?tampilan=ringkas` | **96** | 1965 ms | 656 ms | 217 ms | 0 | MEASURED |
| `/katalog?q=sepatu` | **98** | 1921 ms | 718 ms | 124 ms | 0 | MEASURED |
| `/katalog?q=seo-qa-no-result` | **95** | 1965 ms | 650 ms | 221 ms | 0 | MEASURED |
| `/katalog?brand=Nike&category=Sepatu%20Running` | **99** | 1965 ms | 652 ms | 67 ms | 0 | MEASURED |
| `/katalog?sort=low` | **98** | 1965 ms | 655 ms | 114 ms | 0 | MEASURED |
| `/brand?brand=Nike&category=Sepatu%20Running` | **96** | 1575 ms | 665 ms | 195 ms | 0 | MEASURED |
| `/akun/reset-kata-sandi (fixture form)` | **97** | 1650 ms | 663 ms | 185 ms | 0 | MEASURED |

---

## 6. Detail Produk Berfoto Nyata (WebP) & Spot-Check Desktop (11 Pengujian)

| Route / State | Form Factor | Skor | LCP | FCP | TBT | CLS | Status |
| --- | --- | ---: | ---: | ---: | ---: | ---: | --- |
| `/produk/contoh-sepatu-running-lite (real photo WebP)` | mobile | **97** | 2085 ms | 657 ms | 141 ms | 0 | MEASURED |
| `/produk/contoh-sepatu-running-lite (real photo WebP)` | desktop | **99** | 476 ms | 214 ms | 0 ms | 0.0073 | MEASURED |
| `/ (desktop)` | desktop | **98** | 760 ms | 257 ms | 14 ms | 0.0545 | MEASURED |
| `/katalog (desktop)` | desktop | **99** | 520 ms | 215 ms | 0 ms | 0.0070 | MEASURED |
| `/brand (desktop)` | desktop | **96** | 565 ms | 219 ms | 0 ms | 0.1078 | MEASURED |
| `/produk/contoh-sepatu-running-lite (desktop)` | desktop | **100** | 569 ms | 213 ms | 0 ms | 0.0308 | MEASURED |
| `/keranjang (customer filled) (desktop)` | desktop | **99** | 578 ms | 226 ms | 0 ms | 0.0638 | MEASURED |
| `/checkout (customer filled) (desktop)` | desktop | **100** | 253 ms | 253 ms | 0 ms | 0.0163 | MEASURED |
| `/akun#profil (desktop)` | desktop | **100** | 465 ms | 288 ms | 0 ms | 0.0090 | MEASURED |
| `/pesanan (QA paid) (desktop)` | desktop | **100** | 525 ms | 237 ms | 0 ms | 0.0161 | MEASURED |
| `/pesanan (QA paid tracking) (desktop)` | desktop | **100** | 238 ms | 238 ms | 0 ms | 0.0101 | MEASURED |

> **Catatan CLS desktop:** `/brand` desktop mencatat `CLS 0.1078` (sedikit di atas batas ideal `0.10`, skor tetap **96**) dan dapat dijadwalkan untuk penguncian tinggi grid logo brand pada iterasi berikutnya. Seluruh pengujian mobile mencatat `CLS = 0` kecuali `/akun#alamat` (`0.0004`).

---

## 7. Hasil Regresi Otomatis & QA Browser

| Suite / Perintah | Hasil |
| --- | --- |
| `npm run build` (Vite production) | **PASS** (`3.94s`, `app-Ck0QYYaZ.js` `39.60 kB` / gzip `13.44 kB`) |
| `npm test` (`tests/Frontend/*.test.mjs`) | **88 / 88 PASS** |
| `npm run build:vercel` | **PASS** |
| `npm run test:vercel` (`tests/Smoke/prerender-dist.mjs`) | **PASS (1 / 1)** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **PASS (1 / 1)** |
| `vendor/bin/phpunit` (PHP `8.4.15`, `planet_shoes_testing:33316`, incl. `ProductImageDeliveryTest`) | **107 / 107 PASS** (`542,496` assertions) |
| `tests/Browser/storefront-phase-five.mjs` (Chromium, 14 lebar `320`–`1920`, incl. `760/761` & `1100/1101`) | **429 checks, 0 findings, 0 errors, 7 actions** |
| `tests/Browser/storefront-section-one.mjs` (Chromium, `390,1200`, `APP_ENV=testing`) | **44 checks PASS** |
| `tests/Browser/storefront-section-two.mjs` (Chromium, `390,1200`, `APP_ENV=testing`) | **53 checks, 7 interaction sequences PASS** |

---

## 8. Catatan Deployment Produksi

- Aktifkan modul Apache `mod_brotli`/`mod_deflate`, `mod_expires`, dan `mod_headers` (sudah dikonfigurasi pada `public/.htaccess`).
- Pastikan ekstensi PHP `gd` (dengan dukungan `imagewebp`) dan `exif` tersedia di server produksi agar konversi WebP otomatis dan orientasi foto kamera bekerja optimal.
- Hasil Lighthouse laboratorium lokal **bukan** pengganti pengujian *field data* CrUX di domain produksi; ukur ulang setelah deployment produksi dan aktivasi SSL/CDN.
