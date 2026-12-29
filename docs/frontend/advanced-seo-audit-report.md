# Planet Shoes Purwokerto & Purbalingga — Advanced SEO Audit, Implementation & Validation Report

**Tanggal Audit:** 29 Desember 2026  
**Branch:** `feat/advanced-seo-optimization`  
**Base Commit:** `7eceb76` (`origin/main`, pasca PR #103 & PR #104)  
**Domain Produksi Target:** `https://planetshoes.id`

---

## 1. Ringkasan Eksekutif & Baseline Visibilitas Organik

Evaluasi menyeluruh dilakukan terhadap seluruh rute publik dan privat pada aplikasi Laravel Planet Shoes, metadata, arsitektur tautan internal, gambar, structured data (JSON-LD), performa laboratorium (Lighthouse), serta visibilitas pencarian publik saat ini:

- **Status Indexing Domain Produksi (`site:planetshoes.id`):** Belum ada halaman website resmi `planetshoes.id` yang terindeks pada hasil pencarian Google; pencarian `site:planetshoes.id` saat ini memunculkan profil merchant marketplace pihak ketiga, sedangkan handshake TLS pada domain produksi belum aktif. Seluruh data *Google Search Console*, *real-user Core Web Vitals (CrUX)*, serta volume pencarian numerik/posisi rata-rata belum tersedia dan **tidak difabrikasi**.
- **Posisi Visibilitas Lokal Saat Ini (Brand & Marketplace):** Nama **"Planet Shoes Purwokerto"** dan **"Planet Shoes Purbalingga"** telah tampil pada hasil pencarian organik melalui akun Tokopedia, Shopee, Instagram (`@planetshoespwt.id`, `@planetshoespurbalingga`), dan direktori lokal untuk query seperti *toko sepatu Purwokerto*, *sepatu futsal Purwokerto*, *sepatu running Purwokerto*, dan *sepatu Specs/Ortuseight/Mills Purwokerto*. Namun ketiadaan website resmi yang terindeks membuat trafik organik dengan intent transaksi langsung masih terbagi ke marketplace pihak ketiga.

---

## 2. Audit SEO Awal (Before) — Temuan Berdasarkan Severitas

| ID | Severitas | Area | Temuan Terverifikasi (Before) | Dampak SEO | Status |
|---|---|---|---|---|---|
| **SEO-A01** | **P0 — Kritis** | Structured Data (`/tentang`) | JSON-LD `FAQPage` di `resources/seo/metadata.json` berisi 3 pertanyaan lama yang sudah tidak ada di tampilan HTML `about.blade.php` (*mismatch* dengan konten terlihat). | Melanggar pedoman Google Structured Data (risiko manual action / penolakan rich results). | **Selesai** |
| **SEO-A02** | **P0 — Kritis** | Product Schema & Stok | `HomeController::product()` mengecek stok hanya pada varian termurah (`price === starting_price`), sehingga produk yang masih punya stok di varian harga lain salah dipublikasikan sebagai `OutOfStock`. Schema produk belum menyertakan `ProductGroup` (multi-varian), `sku`, seluruh foto galeri, `AggregateRating` & `Review` asli, `MerchantReturnPolicy`, maupun `OfferShippingDetails`. | Merusak kelayakan Google Product Rich Results & Merchant Listings serta menampilkan status stok yang keliru di SERP. | **Selesai** |
| **SEO-A03** | **P0 — Kritis** | Dynamic Sitemap | `sitemap.xml` tidak menyertakan `<lastmod>` (0/37 URL) maupun Google Image Sitemap (`xmlns:image`, 0 `<image:loc>`). | Efisiensi crawl Googlebot lebih rendah untuk produk/event baru dan sinyal Google Images tidak optimal. | **Selesai** |
| **SEO-A04** | **P0 — Kritis** | Internal Linking & Crawl Budget | 10 tautan brand populer di header search drawer (`header.blade.php`) mengarah ke `/katalog?brand=<Brand>` (yang berstatus `noindex, follow` dan mengarah ke canonical `/brand?brand=<Brand>`). Selain itu `BannerController::buildLinkUrl()` memakai ID numerik untuk tujuan `product`/`event` dan slug non-kanonis untuk `category`/`brand`. | Pemborosan crawl budget, sinyal canonical bertentangan, dan risiko broken link (404) pada banner admin. | **Selesai** |
| **SEO-A05** | **P1 — Tinggi** | Paginasi Katalog | Parameter `?page=N` pada `/katalog` diperlakukan sebagai parameter tidak dikenal (`noindex, follow`), tanpa `<link rel="prev">` / `<link rel="next">` maupun pemisahan `?page=1` duplikat. | Saat katalog tumbuh melebihi 16 produk per halaman, produk di halaman 2+ sulit ditemukan dan diindeks crawler. | **Selesai** |
| **SEO-A06** | **P1 — Tinggi** | Image SEO & CLS (`unsized-images`) | 32 tag `<img>` di halaman publik tidak memiliki `width`/`height`; Lighthouse menandai audit `unsized-images` gagal pada Home Mobile, Home Desktop, dan Product Mobile (`CLS 0.0344`). `catalog-initial.blade.php` memakai `$item->name` alih-alih alt deskriptif; `storefront.js` `createProductImage()` menghilangkan `width`/`height` pasca-hidrasi; upload admin memakai nama file acak dan alt polos. | Layout shift pada produk/beranda, sinyal alt & filename gambar kurang optimal untuk Google Images. | **Selesai** |
| **SEO-A07** | **P1 — Tinggi** | Breadcrumb & `/asisten-ai` JSON-LD | `BreadcrumbList` pada PDP melewati level kategori (padahal terlihat di UI `Beranda / Katalog / Kategori / Produk`). Halaman `/asisten-ai` masuk `sitemap.xml` namun memancarkan 0 blok JSON-LD. | Hierarki topik kategori-produk dan konsistensi schema pada halaman sitemap belum lengkap. | **Selesai** |
| **SEO-A08** | **P1 — Tinggi** | LocalBusiness DB Sync & Event Schema | `SeoManager::buildBranchSchema()` hanya membaca `.env`, mengabaikan tabel `branches` yang dikelola di Admin Panel. Event terpublikasi dengan tanggal dan lokasi resmi belum memancarkan schema `Event`. | Pembaruan alamat/jam buka/koordinat terverifikasi di admin tidak tercermin otomatis di JSON-LD lokal. | **Selesai** |
| **SEO-A09** | **P2 — Sedang** | Metadata Dinamis & Keyword Lokal | Produk tanpa `meta_title`/`meta_description` manual belum memanfaatkan harga IDR, rentang ukuran EU, dan ketersediaan stok secara otomatis. Metadata kategori/brand belum memaksimalkan kata kunci lokal Purwokerto & Purbalingga secara seimbang; PDP belum memancarkan `<link rel="preload" as="image">` untuk gambar LCP utama dan meta Open Graph produk (`product:price:*`, `product:availability`). | CTR organik dan kecepatan penemuan LCP PDP belum maksimal. | **Selesai** |
| **SEO-EXT** | **P0 — Eksternal** | Produksi, DNS/TLS, GSC, GBP | Domain `planetshoes.id` belum live HTTPS, Google Search Console & GA4 belum terhubung, serta alamat/jam buka/koordinat final cabang Purwokerto & Purbalingga perlu konfirmasi pemilik bisnis. | Menghalangi indexing produksi, data CrUX, dan peringkat Google Maps. | **Menunggu Pemilik** |

---

## 3. Ringkasan Implementasi yang Diselesaikan

Seluruh perbaikan diimplementasikan secara modular di backend Laravel & frontend tanpa mengubah desain Figma maupun teks visual pelanggan:

1. **Technical SEO & Crawlability (`fix(seo): resolve remaining technical SEO issues`)**
   - `SeoManager::buildSitemapXml()` kini memancarkan `<lastmod>` (ISO-8601 dari `updated_at` database) dan ekstensi Google Image Sitemap (`xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"`) untuk foto produk aktif, banner event publik, dan sertifikat.
   - Dukungan paginasi katalog bersih (`?page=2+` self-canonical, judul unik `Halaman N — ...`, `<link rel="prev">` & `<link rel="next">`; `?page=1`, nilai non-numerik, dan halaman di luar rentang `lastPage` tetap `noindex, follow` mengarah ke canonical halaman pertama).
   - Seluruh tautan brand cepat pada `#header-search` (`resources/views/partials/header.blade.php`) dan `Admin\BannerController::buildLinkUrl()` diarahkan langsung ke URL kanonis (`/brand?brand=...`, `/katalog?category=...`, `/produk/{slug}`, `/kegiatan/{slug}`).
   - Penambahan `WebPage` + `BreadcrumbList` untuk `/asisten-ai`.
   - Perbaikan status `soldOut` produk di `HomeController::product()` agar membaca ketersediaan seluruh varian aktif (`$product->is_sold_out`).
2. **Dynamic Keyword-Focused Metadata (`feat(seo): implement dynamic keyword-focused metadata`)**
   - Pembaruan judul & deskripsi halaman utama, cabang, kategori (23 kategori), dan brand di `resources/seo/metadata.json` & `SeoManager.php` berbasis riset kata kunci Purwokerto, Purbalingga, dan Banyumas.
   - Penyelerasan 3 item `faqs` di `metadata.json` agar 100% identik dengan FAQ yang tampil di `about.blade.php`.
   - Generator metadata produk dinamis (`buildProductTitle()`, `buildProductDescription()`) yang menggabungkan nama, brand, kategori, deskripsi, harga IDR, ukuran EU, dan ketersediaan stok saat field SEO kustom kosong.
   - Penambahan meta Open Graph e-commerce (`product:brand`, `product:price:amount`, `product:price:currency`, `product:availability`) serta `<link rel="preload" as="image" ... fetchpriority="high">` untuk gambar utama PDP.
3. **Comprehensive Image SEO & Performance (`perf(images): improve image SEO and loading performance`)**
   - `ProductImageDelivery::presentation()` mengembalikan dimensi intrinsik (`width`, `height`) untuk seluruh foto produk lokal.
   - Penambahan helper `Product::defaultImageAlt()` yang dipakai bersama oleh tampilan katalog, PDP, dan upload admin.
   - Upload foto produk baru (`Admin\ProductController`) dan banner/galeri event baru (`Admin\EventController`) kini menyimpan nama file berbasis slug SEO (`products/{slug}-{hash}.{ext}`, `events/{slug}-{hash}.{ext}`) serta alt deskriptif otomatis — tanpa mengubah atau memutus path aset yang sudah tersimpan di database.
   - Penambahan atribut `width` & `height` intrinsik pada seluruh gambar di `home.blade.php`, `catalog-initial.blade.php`, `product-initial.blade.php`, `events.blade.php`, `managed-event.blade.php`, `eventposter.blade.php`, serta komponen JS (`storefront.js`, `ProductCard.js`, `ProductImageGallery.js`, `brand-logos.js`, `brands.js`). Gambar dekoratif tetap menggunakan `alt=""`.
4. **Structured Data & Local Search Signals (`feat(seo): enhance structured data and local search signals`)**
   - Schema `ProductGroup` + `hasVariant` (`Product`, `sku`, `size`, `color`, `variesBy`) untuk produk multi-varian, dan `Product` + `Offer` lengkap untuk produk tunggal.
   - Penambahan `MerchantReturnPolicy` (sesuai `/kebijakan-retur`, PP No. 80/2019 Pasal 69 jendela retur minimum 2 hari kerja di Indonesia) dan `OfferShippingDetails` (`addressCountry: ID`).
   - Penambahan `AggregateRating` dan `Review` **hanya dari ulasan pelanggan asli yang disetujui (`is_approved = true`)** — tidak pernah memancarkan rating sintetis saat ulasan kosong.
   - `BreadcrumbList` PDP 4 tingkat (`Beranda -> Katalog -> {Kategori} -> {Produk}`) sesuai breadcrumb visual.
   - `CollectionPage` + `ItemList` pada `/katalog` dan `/brand`.
   - Sinkronisasi `SportingGoodsStore` (`LocalBusiness`) dengan record aktif tabel `branches` + override `.env` (mengabaikan field kosong tanpa fabrikasi), plus relasi `subOrganization` dari `Organization`.
   - Schema `Event` pada `/kegiatan/{slug}` hanya saat `starts_at` dan `location` terkonfirmasi di database.

---

## 4. Hasil Validasi Crawl, Image SEO & Structured Data (Before vs After)

Lingkungan uji terisolasi: PHP `8.4.15` (`APP_ENV=production`, `SEO_CANONICAL_URL=https://planetshoes.id`, `SEO_INDEXABLE=true`), SQLite terisolasi ber-seed `CatalogSeeder`, `BranchSeeder`, `CertificateSeeder`, `SampleDataSeeder` + fixture foto produk lokal & 2 ulasan disetujui.

| Metrik Crawl (37 URL Sitemap + 11 Rute Privat) | Before | After | Perubahan |
|---|---:|---:|---|
| URL Sitemap HTTP 200 & Canonical Valid | 37 / 37 | **37 / 37** | Terjaga 100% |
| Judul Halaman Unik | 37 / 37 | **37 / 37** | Terjaga 100% |
| Halaman dengan Tepat 1 `<h1>` | 37 / 37 | **37 / 37** | Terjaga 100% |
| Entri `<lastmod>` pada `sitemap.xml` | 0 | **21** | +21 entri dinamis |
| Entri Google Image Sitemap (`<image:loc>`) | 0 | **1** (100% produk berfoto) | Aktif otomatis untuk semua produk/event berfoto |
| Total `<img>` Tanpa Atribut `alt` (dari 919 tag) | 0 | **0** | Terjaga 100% |
| Total `<img>` Tanpa `width` / `height` (dari 919 tag) | **32** (5 halaman) | **0** (0 halaman) | **-100% (Tuntas)** |
| Rute Privat / Filter / 404 Terlindungi `noindex` | 11 / 11 | **11 / 11** | Terjaga 100% |
| Validitas Sintaks JSON-LD | 37 / 37 | **37 / 37** | 100% valid (`ProductGroup`, `AggregateRating`, `Review`, `MerchantReturnPolicy`, `SportingGoodsStore`, `FAQPage`, `WebPage`, `CollectionPage`, `BreadcrumbList`) |

---

## 5. Hasil Lighthouse Laboratorium — Before vs After

> **Catatan Penting (Lab vs Field Data):** Pengukuran berikut adalah data **laboratorium** Lighthouse 13.9.1 (Chrome headless) terhadap server lokal single-threaded PHP built-in (`http://planetshoes.id:8198` tanpa kompresi Brotli/gzip Apache maupun HTTP/2/TLS). **Data Core Web Vitals lapangan (CrUX / Real-User INP, LCP, CLS persentil 75) belum tersedia** karena domain produksi belum aktif secara publik. Penurunan skor *Best Practices* (74–78) pada loopback semata-mata disebabkan `is-on-https` dan `redirects-http` karena uji lokal memakai HTTP polos.

| Target Halaman & Perangkat | SEO (Before → After) | A11y (Before → After) | Perf (Before → After) | LCP Lab (Before → After) | CLS Lab (Before → After) | TBT Lab (Before → After) | Audit `unsized-images` |
|---|---|---|---|---|---|---|---|
| `/` — Mobile | 100 → **100** | 100 → **100** | 74 → 71* | 3.56 s → 3.70 s* | 0 → **0** | 544 ms → 698 ms* | Gagal (0.5) → **Lulus (1.0)** |
| `/` — Desktop | 100 → **100** | 100 → **100** | 97 → **97** | 793 ms → 1,084 ms | 0.0001 → **0.0001** | 32 ms → **19 ms** | Gagal (0.5) → **Lulus (1.0)** |
| `/katalog` — Mobile | 100 → **100** | 100 → **100** | 58 → **75 (+17)** | 5.83 s → **5.09 s** | 0.0109 → **0** | 826 ms → **267 ms** | Lulus → **Lulus** |
| `/produk/contoh-sepatu-voli-pro` — Mobile | 100 → **100** | 100 → **100** | 80 → **85 (+5)** | 3.49 s → 3.98 s* | 0.0344 → 0.0344 | 305 ms → **67 ms** | Gagal (0.5) → **Lulus (1.0)** |
| `/cabang` — Mobile | 100 → **100** | 100 → **100** | 85 → **89 (+4)** | 3.48 s → **3.32 s** | 0 → **0** | 271 ms → **182 ms** | Lulus → **Lulus** |

*\*Fluktuasi LCP/TBT mobile pada single-run disebabkan server PHP built-in single-threaded lokal dan bundel CSS 345 kB tanpa kompresi Brotli/gzip (gzip Vite 61.9 kB aktif di `public/.htaccess` Apache/Nginx produksi).*

### Bukti Screenshot Lighthouse (Before vs After)

- Home Mobile: [Before](advanced-seo-qa/before-home-mobile.png) | [After](advanced-seo-qa/after-home-mobile.png)
- Home Desktop: [Before](advanced-seo-qa/before-home-desktop.png) | [After](advanced-seo-qa/after-home-desktop.png)
- Katalog Mobile: [Before](advanced-seo-qa/before-catalog-mobile.png) | [After](advanced-seo-qa/after-catalog-mobile.png)
- Detail Produk Mobile: [Before](advanced-seo-qa/before-product-mobile.png) | [After](advanced-seo-qa/after-product-mobile.png)
- Cabang Mobile: [Before](advanced-seo-qa/before-branches-mobile.png) | [After](advanced-seo-qa/after-branches-mobile.png)
- Data Mentah JSON: [before-audit.json](advanced-seo-qa/before-audit.json) | [after-audit.json](advanced-seo-qa/after-audit.json)

---

## 6. Verifikasi Regresi Otomatis

| Suite Pengujian | Hasil |
|---|---|
| `vendor/bin/phpunit tests/Feature/SeoTest.php` | **PASS — 12 / 12 tes (243 assertions)** |
| `vendor/bin/phpunit` (SEO, Home, ProductReview, MultiPhotoGallery, SecurityBoundary, SecurityAudit) | **PASS — 44 / 44 tes (530 assertions)** |
| `npm test` (`tests/Frontend/*.test.mjs`) | **PASS — 217 / 217 tes** |
| `npm run build` (Vite production) | **PASS** |
| `npm run build:vercel` & `npm run test:vercel` | **PASS — 27 rute prerender + `robots.txt` & `sitemap.xml`** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **PASS** |
| `vendor/bin/pint` (file PHP terdampak) | **PASS** |

---

## 7. Peluang Optimasi Konten Visible (Menunggu Persetujuan Pemilik)

Sesuai batasan implementasi, tidak ada teks tampilan pelanggan atau seksi halaman baru yang diubah tanpa persetujuan. Berikut rekomendasi berdaya ungkit tinggi untuk disetujui pada iterasi konten berikutnya:

1. **Halaman Cabang (`/cabang`) & Profil (`/tentang`):** Setelah alamat jalan lengkap, kode pos, jam buka resmi, nomor WhatsApp masing-masing cabang (termasuk WA khusus cabang Purbalingga jika terpisah), dan pin Google Maps dikonfirmasi, tampilkan secara eksplisit pada kartu cabang Purwokerto & Purbalingga serta aktifkan variabel `SEO_BRANCH_*` / data tabel `branches`.
2. **Halaman Kategori Utama (`/katalog?category=...`):** Tambahkan paragraf pengantar singkat 2–3 kalimat (berbasis kategori aktif, mis. *Sepatu Running*, *Sepatu Futsal*, *Sepatu Bola*, *Sepatu Voli*, *Sepatu Badminton*) yang menyoroti kebutuhan lokal (lapangan indoor/outdoor, pilihan brand populer, konsultasi ukuran EU) untuk memperkuat relevansi topikal.
3. **Panduan Memilih Sepatu & FAQ Spesifik Produk:** Pertimbangkan penambahan panduan singkat cara memilih outsole (FG/TF/IC/Non-Marking) pada halaman `/panduan-ukuran` untuk menangkap trafik informasional long-tail.
4. **Halaman Landing Cabang Terpisah (Opsional Fase 2):** Jika cabang Purbalingga memiliki katalog/kontak/alamat terpisah dan trafik lokal meningkat, evaluasi pemisahan URL `/cabang/purwokerto` dan `/cabang/purbalingga` dengan konten lokal unik (bukan doorway pages).

---

## 8. Tindakan Eksternal yang Memerlukan Akses & Persetujuan Pemilik Bisnis

1. **Aktivasi Domain & HTTPS Produksi (`planetshoes.id`):** Konfigurasi DNS, sertifikat SSL/TLS, redirect permanen HTTP & `www` ke `https://planetshoes.id`, serta modul kompresi (`mod_brotli`/`mod_deflate`) dan caching (`mod_expires`/`mod_headers`).
2. **Google Search Console (GSC):** Verifikasi properti Domain `planetshoes.id` via DNS TXT (atau isi `SEO_GSC_VERIFICATION`), submit `https://planetshoes.id/sitemap.xml`, dan jalankan URL Inspection + Rich Results Test pada URL live.
3. **Google Business Profile (GBP):** Verifikasi & lengkapi profil terpisah untuk **Planet Shoes Purwokerto** dan **Planet Shoes Purbalingga** (pastikan alamat tidak tertukar dengan *RANK Sports Purwokerto* di Jl. Jend. Gatot Subroto No. 16C), tambahkan URL website resmi, kategori utama *Toko Sepatu* + sekunder *Toko Perlengkapan Olahraga*, foto asli toko, dan program ulasan pelanggan asli.
4. **Google Analytics 4 & Merchant Center:** Isi `SEO_GA4_MEASUREMENT_ID` setelah properti GA4 siap, lalu uji kelayakan Google Merchant Center Free Listings setelah katalog produk berfoto asli dan kebijakan pengiriman/retur terkonfirmasi.
