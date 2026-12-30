# Planet Shoes — SEO Production Readiness, CI Investigation & Hardening Report

Tanggal: 30 Desember 2026 WIB  
Base branch: `main` (`8650772`, pasca-merge PR #115 dan PR #114)  
Working branch: `fix/seo-production-readiness`  
Status Phase Production Audit: **Pending Domain Normalization** (menunggu konfirmasi resmi normalisasi Komdigi & deployment production apex `https://planetshoes.id`).

Dokumen pendukung:
- [Daftar temuan Before (P0–P3) dan root cause](baseline.md)
- [Riset keyword, analisis kompetitor Purwokerto–Purbalingga, dan laporan pemulihan reputasi domain](strategy-and-recovery.md)
- [Ringkasan terukur Before vs After](evidence/before-vs-after-summary.json)
- [Hasil crawler otomatis `seo-crawl.mjs`](evidence/seo-crawl.json)
- [Hasil Lighthouse mobile & desktop (12 tipe template)](evidence/lighthouse-summary.json)
- [Sitemap After](evidence/after-sitemap.xml)

---

## 1. Deployment & CI Investigation (PR #115 Checks)

### Akar Penyebab 5 dari 6 GitHub Checks Gagal pada PR #115

Seluruh 5 check yang gagal pada PR #115 berasal dari **dua layanan deploy preview statis eksternal** (Netlify dan Vercel), bukan dari regresi codebase PR #115 dan bukan dari pipeline aplikasi Laravel production:

| Check pada PR #115 | Status | Layanan | Bukti Forensik | Root Cause Terverifikasi |
| --- | --- | --- | --- | --- |
| `netlify/planet-shoes-purwokerto/deploy-preview` | FAILURE | Netlify | API publik `deploys/6b3515e0bedf77b8d97cc945` mengembalikan `state: "error"`, `deploy_time: null`, durasi 15,5 detik (`14:32:00Z`–`14:32:16Z`), `summary.status: "unavailable"`. API build/log mengembalikan `401`/`404` tanpa token admin Netlify. | **Eksternal / konfigurasi akun Netlify.** Riwayat PR membuktikan Netlify terakhir sukses di **PR #77** (`2026-12-25T16:22Z`, `deploy_time: 14s`), lalu gagal pada **38 PR berturut-turut** mulai **PR #78** (`2026-12-26T07:53Z`) yang hanya mengubah 5 berkas CSS dan 2 tes. Repo juga tidak memiliki `netlify.toml`. |
| `Header rules - planet-shoes-purwokerto` | FAILURE | Netlify | Menunjuk deploy ID yang sama (`6b3515e0bedf77b8d97cc945`), summary `"Deploy failed"`. | Kegagalan turunan langsung dari gagalnya deploy preview Netlify di atas. |
| `Pages changed - planet-shoes-purwokerto` | FAILURE | Netlify | Menunjuk deploy ID yang sama (`6b3515e0bedf77b8d97cc945`). | Kegagalan turunan langsung dari gagalnya deploy preview Netlify di atas. |
| `Redirect rules - planet-shoes-purwokerto` | FAILURE | Netlify | Menunjuk deploy ID yang sama (`6b3515e0bedf77b8d97cc945`). | Kegagalan turunan langsung dari gagalnya deploy preview Netlify di atas. |
| `Vercel` | FAILURE | Vercel | Status commit: `"Deployment was blocked"`, bot comment `nextCommitStatus: "BLOCKED"` (`projectId: prj_KOWjZNbpZ5tjjJvif0yxaqqGc8aH`, `teamId: team_ArtDLW5uXYK1cfWc7PX1WR50`). API `v13/deployments/FWX4JPnHi57o1jhqZGXzcrcGsT9C` mengembalikan `403 missingToken`. | **Eksternal / kebijakan akun atau izin tim Vercel.** Riwayat PR membuktikan Vercel terakhir sukses di **PR #92** (`2026-12-28T09:38Z`), lalu berstatus `"Deployment was blocked"` tanpa menjalankan build pada **23 PR berturut-turut** mulai **PR #93** (`2026-12-28T10:34Z`), termasuk PR UI 4-file (#94). |
| `Vercel Preview Comments` | SUCCESS | Vercel | `0 unresolved, 0 resolved`. | Check komentar preview saja; tidak menjalankan build. |

Verifikasi build lokal pada `fix/seo-production-readiness` membuktikan **tidak ada kegagalan build di codebase**:
- `npm run build:vercel` (`node scripts/prerender.mjs`) → **LULUS**
- `npm run test:vercel` → **LULUS (1/1)**
- `npm run test:smoke` → **LULUS (1/1)**
- `npm run build` (`vite build`) → **LULUS**

### Audit Konfigurasi Deployment Production Sebenarnya

- Hosting aplikasi sebenarnya adalah **Laravel 13 + PHP 8.4 FPM + Nginx + MySQL 8.4 melalui Docker Compose / Coolify** (`docker-compose.staging.yml`, `deploy/staging/Dockerfile`, `deploy/staging/nginx.conf`, `deploy/staging/entrypoint.sh`). Vercel (`vercel.json`) dan Netlify hanyalah host preview frontend statis dengan `X-Robots-Tag: noindex, nofollow` dan `robots.txt` `Disallow: /`.
- **Temuan Kritis Production Gate (`DEP-01`):** `deploy/staging/nginx.conf` baris 21 memuat:
  ```nginx
  # Never index the staging environment.
  add_header X-Robots-Tag "noindex, nofollow" always;
  ```
  Untuk staging (`test.planetshoes.id`), baris ini disengaja dan tidak diubah tanpa persetujuan infrastruktur. **Wajib dipastikan** deployment production `https://planetshoes.id` memakai konfigurasi nginx production terpisah **tanpa** header `X-Robots-Tag: noindex, nofollow` global tersebut, karena Laravel (`PreventUnintendedIndexing`) sudah mengatur `X-Robots-Tag` per-rute dan per-environment secara dinamis.

---

## 2. Perbaikan SEO & CI yang Diimplementasikan

Seluruh perbaikan menjaga desain Figma, layout, komponen, dan teks visual 100% identik:

| Area / Temuan | File Diubah / Ditambahkan | Ringkasan Perubahan |
| --- | --- | --- |
| **SEO-01: Konsolidasi tautan internal kategori kanonis** | `resources/views/home.blade.php`<br>`resources/views/partials/header.blade.php`<br>`resources/views/partials/footer.blade.php`<br>`resources/views/brands.blade.php`<br>`resources/views/partials/cart-initial.blade.php`<br>`tests/Frontend/storefront-remake-11.test.mjs` | Mengganti seluruh 10 variasi tautan kategori lama/non-kanonis (`?category=Running`, `Futsal`, `Lifestyle`, `Sepak%20Bola`, `T-Shirt`, serta `?kategori=...` pada keranjang kosong) menjadi nama kategori kanonis database (`Sepatu%20Running`, `Sepatu%20Futsal`, `Sepatu%20Lifestyle`, `Sepatu%20Bola`, `T-shirt`) dengan parameter `category=`. Teks visual tombol/link tidak diubah. |
| **SEO-02: Merchant Listing `OfferShippingDetails`** | `app/Services/SeoManager.php`<br>`tests/Feature/SeoTest.php` | Menghapus blok `OfferShippingDetails` parsial (yang hanya berisi `addressCountry: "ID"` tanpa `shippingRate` dan `deliveryTime`) dari `Offer` pada `buildProductSchema()` agar tidak memicu warning/error kelengkapan Merchant Listing Google. |
| **SEO-03: `SportingGoodsStore` (LocalBusiness) kedua cabang** | `app/Services/SeoManager.php`<br>`tests/Feature/SeoTest.php` | Membatasi properti `image` (`/assets/04d1f2180453be51.webp`, beralih dari PNG ke WebP) hanya pada cabang Purwokerto sehingga cabang Purbalingga tidak salah mengatribusikan foto toko Purwokerto. Menambahkan parser jadwal harian eksplisit (`Setiap hari 09.00 – 21.00 WIB` / `Mo-Su 09:00-21:00`) untuk menghasilkan `openingHours` terstandar dan `openingHoursSpecification` valid untuk kedua cabang. |
| **Dinamika lifecycle produk admin → SEO publik** | `tests/Feature/AdminSellerProductTest.php` | Menambahkan tes end-to-end `test_admin_product_lifecycle_updates_public_seo` yang memverifikasi: (1) admin membuat produk aktif → langsung muncul di `/sitemap.xml`, PDP `200`, self-canonical, `<title>`, dan `https://schema.org/InStock`; (2) admin mengubah nama/slug & stok ke 0 → URL lama `404` + `X-Robots-Tag: noindex, nofollow`, URL baru `200` + self-canonical + `https://schema.org/OutOfStock`, sitemap hanya memuat URL baru; (3) admin menghapus produk → `404` `noindex` dan hilang dari sitemap. |
| **CI-02: Automated SEO Regression CI Pipeline** | `.github/workflows/storefront-seo.yml`<br>`tests/Browser/seo-crawl.mjs`<br>`tests/Browser/seo-lighthouse.mjs`<br>`tests/Browser/fixtures/seed-seo-ci.php` | Menambahkan workflow GitHub Actions (`Storefront SEO regression`) dengan MySQL 8.4 service container yang menjalankan: `npm test`, `test:smoke`, `build:vercel`, `test:vercel`, `npm run build`, `vendor/bin/phpunit`, seed fixture terisolasi (termasuk produk Purwokerto & Purbalingga), crawler HTTP+DOM `seo-crawl.mjs` (termasuk guard anti-tautan-kategori-lama, validasi JSON-LD, broken links, dan `noindex` rute privat), serta audit Lighthouse SEO 100 mobile & desktop via `seo-lighthouse.mjs`. |

---

## 3. Hasil Pengujian Aktual (Before vs After)

### Perbandingan Crawl & Structured Data (`planet_seo_fixture`)

| Pemeriksaan | Before (`8650772`) | After (`fix/seo-production-readiness`) |
| --- | ---: | ---: |
| URL sitemap HTTP 200, indexable, self-canonical | 59/59 | **59/59** |
| URL fixture diuji via HTTP (`crawl.mjs`) | 103 | **103** |
| Tautan internal unik ter-crawl | 190 | **181** |
| Tautan internal broken (HTTP 4xx/5xx) | 0 | **0** |
| Tautan kategori lama / parameter tidak valid (`?category=Running`, `?kategori=...`, dll.) | **10** (dari 84+ halaman) | **0** |
| Offer PDP memancarkan `OfferShippingDetails` parsial tanpa tarif/estimasi | **59** | **0** |
| `SportingGoodsStore` dengan `openingHoursSpecification` valid | 0/2 | **2/2** |
| `SportingGoodsStore` Purwokerto `image` | PNG (`04d1f2180453be51.png`) | **WebP (`04d1f2180453be51.webp`)** |
| `SportingGoodsStore` Purbalingga `image` salah pakai foto Purwokerto | Ya (salah atribusi) | **Dihilangkan (akurat hingga foto asli tersedia)** |
| Aset lokal diperiksa HTTP HEAD | 57/57 HTTP 200 | **57/57 HTTP 200** |
| Paritas HTML/SEO browser vs User-Agent Googlebot | 6/6 sama | **6/6 sama** |
| Screenshot rendered (390px mobile & 1350px desktop) tanpa `pageerror`/gambar rusak | 16/16 | **16/16** |

### Suite Pengujian Otomatis

| Suite | Perintah | Hasil Aktual |
| --- | --- | --- |
| PHPUnit (Laravel + MySQL 8.4 terisolasi) | `vendor/bin/phpunit` | **OK — 615 tests, 545,482 assertions, 0 failures** |
| Frontend Unit & Storefront Tests | `npm test` | **PASS — 230/230 tests, 0 failures** |
| Preview HTTP Smoke Test | `npm run test:smoke` | **PASS — 1/1** |
| Static Prerender Build & Smoke Test | `npm run build:vercel && npm run test:vercel` | **PASS — 1/1** |
| Vite Production Asset Build | `npm run build` | **PASS (9.89s)** |
| Automated SEO Crawler (`seo-crawl.mjs`) | `node tests/Browser/seo-crawl.mjs` | **PASS — 61 public pages, 174 unique links, 10 private noindex routes, 0 errors** |
| Automated Lighthouse SEO (`seo-lighthouse.mjs --sample`) | `node tests/Browser/seo-lighthouse.mjs --sample` | **PASS — SEO 100/100 pada 12/12 tipe template × mobile & desktop (24/24 lulus di percobaan ke-1)** |

### Matriks Lighthouse SEO 100 (12 Tipe Template Publik, Mobile & Desktop)

| Tipe Template | URL Fixture | Mobile SEO | Desktop SEO | Percobaan |
| --- | --- | ---: | ---: | ---: |
| Beranda | `/` | 100 | 100 | 1 |
| Direktori Kategori | `/kategori` | 100 | 100 | 1 |
| Direktori Brand | `/brand` | 100 | 100 | 1 |
| Cabang (LocalBusiness) | `/cabang` | 100 | 100 | 1 |
| Katalog Utama | `/katalog` | 100 | 100 | 1 |
| Katalog Kategori | `/katalog?category=Aksesoris` | 100 | 100 | 1 |
| Paginasi Katalog | `/katalog?page=2` | 100 | 100 | 1 |
| PDP Cabang Utama (Purwokerto) | `/produk/contoh-sepatu-voli-pro` | 100 | 100 | 1 |
| PDP Cabang Sekunder (Purbalingga) | `/produk/contoh-sepatu-lari-purbalingga?cabang=purbalingga` | 100 | 100 | 1 |
| Halaman Kebijakan | `/kebijakan-privasi` | 100 | 100 | 1 |
| Event Terkelola | `/kegiatan/seo-qa-lari-komunitas` | 100 | 100 | 1 |
| Sertifikat | `/sertifikat/mitra-resmi-produk-original` | 100 | 100 | 1 |

### Bukti Screenshot Before vs After

Visual dan layout terverifikasi identik (0 `pageerror`, 0 broken image pada seluruh 16 tampilan mobile 390px dan desktop 1350px):
- Beranda Mobile: [Before](evidence/before-mobile-home.png) · [After](evidence/after-mobile-home.png)
- Cabang Desktop: [Before](evidence/before-desktop-branches.png) · [After](evidence/after-desktop-branches.png)
- PDP Purbalingga Desktop: [Before](evidence/before-desktop-purbalingga-pdp.png) · [After](evidence/after-desktop-purbalingga-pdp.png)

---

## 4. Audit Lanjutan: Crawl Depth, Orphan Pages, Image SEO & Merchant Center Readiness

1. **Internal Link Depth & Orphan Pages (`seo-crawl.json`):**
   - Distribusi kedalaman klik dari beranda `/` pada 61 halaman publik: Depth 0 = 1, Depth 1 = 29, Depth 2 = 24, Depth 3 = 1, **Orphan SSR = 6**.
   - Keenam orphan SSR tersebut adalah: 5 URL cabang Purbalingga (`/katalog?cabang=purbalingga`, `/brand?cabang=purbalingga`, `/katalog?category=Sepatu%20Trail%20Run&cabang=purbalingga`, `/brand?brand=Ortuseight&cabang=purbalingga`, `/produk/contoh-sepatu-lari-purbalingga?cabang=purbalingga`) karena menu pemilih cabang memakai endpoint sesi `/pilih-cabang?cabang=purbalingga` (302 `noindex`), dan 1 event terkelola (`/kegiatan/seo-qa-lari-komunitas`) karena `/kegiatan` merender event CMS via JS (`window.__PLANET_SHOES_EVENTS__`).
   - **Rekomendasi pasca-persetujuan UI:** Tambahkan tautan HTML langsung ke `/katalog?cabang=purbalingga` pada kartu cabang Purbalingga di `/cabang` (atau halaman cabang terpisah `/cabang/purwokerto` & `/cabang/purbalingga`) serta SSR-kan kartu event aktif di `events.blade.php`.
2. **Duplicate Content, Pagination, Filter & Query Parameters:**
   - Parameter tracking (`utm_*`, `gclid`, `fbclid`, `msclkid`) dibersihkan sebelum kanonisasi.
   - Filter facet (`q`, `size`, `color`, `minimum`, `maximum`, `sort!=featured`, kombinasi `brand+category`), `page=1`, parameter tak dikenal, dan halaman di luar batas (`page=99999`) semuanya otomatis `noindex, follow` dengan canonical menunjuk koleksi bersih.
   - Paginasi bersih (`?page=2`) memiliki self-canonical, `rel="prev"`/`rel="next"`, serta title dan description bernomor halaman unik.
   - **Catatan slug berubah (`SEO-06`):** Perubahan slug produk saat ini langsung mengubah URL aktif ke slug baru dan memberi `404 noindex` pada slug lama. Bila katalog production kelak sering mengubah slug produk yang sudah memiliki trafik organik, pertimbangkan migrasi tabel `product_slug_redirects` untuk `301` otomatis (memerlukan persetujuan perubahan skema DB).
3. **Product Image SEO & Google Images Optimization:**
   - Semua tag `<img>` pada 59 halaman sitemap memiliki atribut `alt` dan dimensi eksplisit (`width`/`height`), gambar dekoratif memakai `alt=""`, hero beranda memakai `<picture>` WebP responsif dengan `fetchpriority="high"`, dan upload produk pada prefix `products/` terverifikasi konversi WebP oleh `ProductImageDeliveryTest`.
   - Sitemap hanya memancarkan `<image:loc>` (tanpa `<image:title>` yang sudah dihentikan Google).
   - **Celah fixture/konten:** `seo-crawl.mjs` mendeteksi 47 varian pada produk sintetis tanpa foto (`optionalMerchantGaps`). Pada production, wajib pastikan setiap produk aktif memiliki minimal 1 foto asli beresolusi minimal 800×800 px dengan alt deskriptif alami (nama produk + warna/sudut) tanpa keyword stuffing.
4. **Google Merchant Center & Rich Results Readiness:**
   - `Product`/`ProductGroup`, `Offer` (`IDR`, `price`, `InStock`/`OutOfStock`, `NewCondition`, `MerchantReturnPolicy` 2 hari), `BreadcrumbList`, `SportingGoodsStore` (`OpeningHoursSpecification`), dan `Review`/`AggregateRating` (hanya ulasan disetujui) telah valid secara struktural lokal.
   - **Belum siap untuk GMC otomatis penuh:** belum tersedia feed produk XML/TSV (`/feeds/google-merchant.xml` atau Content API), belum ada URL landing unik per varian ukuran/warna untuk produk multi-varian (`?sku=...` atau `?variant=...`), belum ada field `gtin`/`mpn` di tabel `product_variants`, dan `OfferShippingDetails` sengaja tidak dipancarkan sampai tarif & SLA pengiriman flat/terverifikasi tersedia.

---

## 5. Status Final Production SEO Audit & Production Readiness Checklist

Status: **Pending Domain Normalization** — tidak ada bypass pemblokiran Komdigi dan tidak ada perubahan DNS/VPS/production yang dijalankan.

### Production Readiness Checklist (Harus Terpenuhi Sebelum Go-Live `https://planetshoes.id`)

- [ ] **[P0 — Pemilik]** Normalisasi domain `planetshoes.id` di TrustPositif Komdigi selesai & pendaftaran PSE Lingkup Privat terkonfirmasi.
- [ ] **[P0 — DevOps]** Siapkan konfigurasi nginx production terpisah **tanpa** `add_header X-Robots-Tag "noindex, nofollow" always;` dari `deploy/staging/nginx.conf`.
- [ ] **[P0 — DevOps]** Pastikan environment production menetapkan `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://planetshoes.id`, `SEO_CANONICAL_URL=https://planetshoes.id`, `SEO_INDEXABLE=true`, `SESSION_SECURE_COOKIE=true`, serta data NAP terverifikasi pada `SEO_BRANCH_*` / tabel `branches`.
- [ ] **[P0 — DevOps]** Pastikan DNS A/AAAA record apex `planetshoes.id` dan `www.planetshoes.id` aktif dengan TLS valid dan redirect `http://` + `www.planetshoes.id` → `https://planetshoes.id` (301 satu hop).
- [ ] **[P1 — Admin/Pemilik]** Verifikasi alasan blokir di dashboard Vercel (`flex-box`) dan gagal deploy di dashboard Netlify (`planet-shoes-purwokerto`), atau putuskan menonaktifkan webhook preview pihak ketiga yang tidak lagi dipakai agar status check PR GitHub bersih.
- [ ] **[P1 — Pemilik]** Lengkapi foto produk asli untuk seluruh SKU aktif dan foto storefront asli cabang Purbalingga agar dapat ditambahkan ke `SportingGoodsStore` (`#purbalingga`).
- [ ] **[P1 — Pascanormalisasi]** Jalankan audit production Phase 2 (branch `fix/production-seo-recovery` bila ada temuan): verifikasi akses ISP (IndiHome/Telkomsel/XL), `robots.txt`, `sitemap.xml`, Lighthouse production mobile & desktop, Google Search Console (Page Indexing, Live URL Inspection, Google-selected canonical, submit sitemap, request indexing satu kali untuk URL prioritas), dan pencatatan baseline ranking/impressions/clicks/CTR/CWV.
