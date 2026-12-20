# Phase 5 — Final Frontend Fidelity & Quality Assurance

Tanggal audit: 20 Desember 2026
Branch kerja: `codex/phase-05-final-fidelity-qa` (basis `origin/main` pada `3ed87d7`, setelah PR #29 di-merge)
Sumber desain: [Figma Planet Shoes (`WRIPRKhhZwSr1NxxEvVTCR`)](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=0-1&m=dev)

## 1. Ringkasan Audit Pra-Implementasi & Re-Audit Figma

### Sinkronisasi Git & PR sebelumnya
- PR #22 (Admin sidebar), PR #25 (Tahap 1 — Section 01), PR #26 (Tahap 2 — Section 02–04), PR #27 (Tahap 3 — Section 06–11), PR #28 (Tahap 4 — alternatif mobile Section 08/09/11), dan PR #29 (Phase 5 Round 1 — `P5-01`..`P5-06`) seluruhnya terkonfirmasi **MERGED** pada `origin/main` (`3ed87d7`).
- Perubahan tim terbaru (`9740cf6` auto-select alamat utama & kolom `village`/`desa`, serta `9246636` unified customer logout & CSRF safeguard) dipertahankan sepenuhnya.
- Tidak ada perubahan pada controller, route, model, migrasi, service, business rule, hak akses admin, maupun folder `.docs/` dan `.planet_shoes-planning/`.

### Lingkungan QA terisolasi
- Runtime PHP `8.4.28` dengan `pdo_mysql`, MySQL Community Server `8.4.3` terisolasi pada `127.0.0.1:33316`.
- Database PHPUnit: `planet_shoes_testing`; database browser QA: `planet_shoes_browser_qa` (seluruh 13 migrasi termasuk `2026_12_20_000002_add_village_to_orders_table` sudah dijalankan).
- Server Laravel lokal: `http://127.0.0.1:8765` dengan `APP_ENV=testing`, `CACHE_STORE=file`, `SESSION_DRIVER=file`, `MAIL_MAILER=array`, `DOIT_ENABLED=false`, `SHIPPING_PROVIDER=mock`, `PAYMENT_MOCK_ENABLED=true`.
- Database bisnis `planet_shoes` tidak disentuh. Tidak ada transaksi pembayaran, permintaan kurir, email, maupun pesan WhatsApp nyata selama QA.

### Hasil re-audit Figma MCP
Metadata terbaru file `WRIPRKhhZwSr1NxxEvVTCR` (`0:1`) mengonfirmasi **struktur masih sama: 11 section dan 148 referensi tampilan** (ditambah frame/grup pendukung logo, ikon, dan simbol non-halaman):

| Section | Node ID | Referensi |
| --- | --- | ---: |
| 01 · Desktop — Website pelanggan | `25:108` | 16 |
| 02 · Desktop — Katalog dan alur belanja | `25:2322` | 27 |
| 03 · Desktop — Akun pengguna | `25:5634` | 8 |
| 04 · Komponen dan referensi | `25:6923` | 1 |
| 05 · Admin dan tablet | `25:7018` | 31 |
| 06 · Mobile — Alur utama | `25:11938` | 20 |
| 07 · Mobile — Katalog dan panel filter | `25:15058` | 8 |
| 08 · Mobile — Akun dan layanan | `25:15975` | 20 |
| 09 · Mobile — Kondisi khusus | `25:18448` | 6 |
| 10 · Mobile — Menu ID dan EN | `25:19017` | 6 |
| 11 · Mobile — Alternatif akun dan layanan | `25:19286` | 5 |
| **Total** | | **148** |

Screenshot referensi utama (`25:110`, `25:572`, `25:1028`, `25:1117`, `25:1818`, `25:2134`, `25:2383`, `25:4725`, `25:5635`, `25:7028`, `25:7054`, `25:7253`, `25:8450`, `25:11769`, `25:11940`, `25:12594`, `25:16569`, `25:19018`) diperiksa ulang via Figma MCP dan dibandingkan langsung terhadap render aktual website (13 referensi disimpan di `docs/frontend/phase-05-qa/figma/` untuk perbandingan tiga-arah).

## 2. Defect Register & Perbaikan yang Diterapkan

### Round 1 (Merged di PR #29)
| ID | Prioritas | Temuan & Penyebab | Perbaikan | File |
| --- | --- | --- | --- | --- |
| P5-01 (RESP-01) | P1 | Header pelanggan terautentikasi overflow horizontal **25px** pada lebar tepat `1101px` (`/akun#profil`, `.header-actions` `right: 1126px`) karena ukuran logo/gap/font tetap saat ikon `.header-logout` tampil. | Ganti ukuran tetap di `@media (min-width: 1101px)` menjadi fluid `clamp()` (mencapai ukuran Figma penuh pada `1280px` ke atas dan aman pada `1101px`). | `resources/css/section-one.css` |
| P5-02 (VIS-01) | P2 | Pada homepage desktop `761–1279px` (`home-1200`), panah kiri carousel hero (`.hero-prev`) bertumpuk dengan teks copy `"Pilihan lifestyle dan running dalam satu katalog..."`. | Tambah `padding-left: 76px` pada `[data-page="home"] .collection-copy` di `@media (min-width: 761px) and (max-width: 1279px)`. | `resources/css/section-one.css` |
| P5-03 (VIS-02) | P2 | Pada homepage mobile (`home-390`), pill filter kategori terpotong horizontal karena aturan `flex-wrap: nowrap; overflow-x: auto;` menimpa aturan wrap sebelumnya, berbeda dari Figma `25:11940`. | Kembalikan `flex-wrap: wrap; overflow: visible;` pada `[data-page="home"] .filters` untuk `@media (max-width: 760px)`. | `resources/css/home.css` |
| P5-04 (A11Y-01) | P2 | Tautan `#open-account` pada header selalu memuat `aria-current="page"` di semua halaman saat pelanggan login, bukan hanya di halaman profil akun. | Jadikan kondisional: `@if (request()->routeIs('customer.profile')) aria-current="page"@endif`. | `resources/views/partials/header.blade.php` |
| P5-05 (CSS-01) | P2 | Animasi `.admin-modal-content` belum dinonaktifkan pada `prefers-reduced-motion: reduce`; `.admin-bulk-bar .admin-flash .sr-only` masih terpotong oleh `clip-path: inset(50%)`; `.admin-bulk-bar` belum `flex-wrap: wrap`; dan terdapat blok `@media (max-width: 760px)` redundan. | Nonaktifkan animasi modal pada reduced motion, tambahkan `clip-path: none; white-space: normal;`, aktifkan `flex-wrap: wrap`, dan konsolidasikan override `@media (max-width: 760px)` setelah aturan dasar. | `resources/css/admin.css` |
| P5-06 (CSS-02) | P3 | Deklarasi `.section-six-brand-logo` duplikat di akhir stylesheet mobile. | Pindahkan `.section-six-brand-logo` ke daftar hidden utama dan hapus blok duplikat di baris akhir. | `resources/css/section-six.css` |

### Round 2 (Branch `codex/phase-05-final-fidelity-qa`)
| ID | Prioritas | Temuan & Penyebab | Perbaikan | File |
| --- | --- | --- | --- | --- |
| P5B-01 | P1 | Admin Dashboard `"Perlu ditindaklanjuti"` menggunakan `.admin-totals` sehingga baris terakhir membesar ke `19px` (style grand-total), `"Lihat log"` berada di bawah timeline, dan status aktivitas menampilkan slug mentah `pending_payment` (Figma `25:7054`). | Ganti ke `<ul class="admin-action-list">` 3 kolom (angka tebal, judul + subjudul, link aksi), sejajarkan `"Aktivitas terbaru"` dan `"Lihat log"` dalam `.admin-panel-head`, serta lokalkan status via `OrderStatus::tryFrom($history->to_status)?->label()`. | `resources/views/admin/dashboard.blade.php`, `resources/views/admin/orders/show.blade.php`, `resources/css/admin.css` |
| P5B-02 | P3 | Link `"Lupa kata sandi?"` pada halaman login admin masih menampilkan segitiga disclosure bawaan `<details><summary>` (Figma `25:7028`). | Tambahkan `list-style: none` dan `::-webkit-details-marker { display: none; }` pada `.admin-login-options summary`. | `resources/css/admin.css` |
| P5B-03 | P2 | Toolbar filter pada `/admin/orders` tidak sejajar vertikal karena `<label>Cari pesanan</label>` berada di atas input search (Figma `25:8450`, `25:11769`). | Gunakan `.admin-orders-filters` dengan `<span class="sr-only">Cari pesanan</span>` (aksesibilitas tetap terjaga) serta tata letak flex yang rapi hingga mobile `320px`. | `resources/views/admin/orders/index.blade.php`, `resources/css/admin.css` |
| P5B-04 | P2 | Garis pemisah horizontal ganda muncul di antara daftar item dan total pada kartu `"Pembayaran diterima"` serta ringkasan tracking mobile (Figma `25:1818`, `25:13956`). | Hapus `border-bottom` pada `.checkout-summary-items` di dalam `.section-one-status .status-box` dan `.section-six-tracking-extra`. | `resources/css/section-one.css` |
| P5B-05 | P2 | Metadata item pesanan menampilkan titik tengah ganda (`39 ·  · 1 item`) ketika warna varian kosong. | Filter bagian kosong menggunakan `collect([...])->filter(fn ($part) => filled($part))->implode(' · ')` pada ringkasan pesanan dan checkout. | `resources/views/orders/show.blade.php`, `resources/views/orders/detail.blade.php`, `resources/views/checkout.blade.php` |
| P5B-06 | P2 | Badge status `"Dikirim"` pada halaman tracking (`/pesanan/{token}?lacak=1`) berwarna abu netral, berbeda dari aksen kuning Figma `25:2134`. | Tambahkan `.section-one-badge-accent` (`background: var(--yellow)`) dan mapping `$trackingBadgeClass` berdasarkan `OrderStatus`. | `resources/css/section-one.css`, `resources/views/orders/show.blade.php` |
| P5B-07 | P2 | Pill kategori brand dan toolbar sort pada `/brand?brand=Adidas` menumpuk vertikal pada desktop, berbeda dari satu baris pada Figma `25:4725`. | Bungkus `#brand-collection-links` dan `.brand-products-toolbar` dalam `.brand-controls-bar` (baris flex desktop, stack rapi di mobile `<= 760px`). | `resources/views/brands.blade.php`, `resources/css/section-two.css`, `resources/css/section-six.css` |
| P5B-08 | P2 | Navigasi akun mobile (`390px`) belum terbungkus kontainer abu lembut `#f7f7f7` sesuai Figma `25:16569`. | Tambahkan `padding: 8px; border-radius: 10px; background: #f7f7f7;` pada `.account-hub:not(.phase-four-compact-addresses) .account-hub-nav` di `@media (max-width: 760px)`. | `resources/css/section-six.css` |

Catatan diagnostik QA script: pada percobaan awal `after` audit Round 1 Chromium, resize langsung `1200 -> 320` di `/akun#profil` melaporkan transient `overflowPx: 100` dengan `offenders: []`; verifikasi ulang mandiri pada `320px` menghasilkan `scrollWidth: 320`. Demikian pula pada percobaan pertama `storefront-section-two.mjs` Round 2, `02-23-complaint-local-status` sempat melaporkan transient `documentWidth: 420` (reproduksi langsung maupun resize `1200 -> 390` menghasilkan `docSW: 390, offenders: []`, dan rerun suite penuh lulus **53/53**).

## 3. Perbandingan Visual Tiga-Arah (Figma | Before | After)

Referensi Figma diambil langsung via Figma MCP ke `docs/frontend/phase-05-qa/figma/`. Screenshot *before* Round 1 berada di `before/`, *before* Round 2 (kondisi `3ed87d7`) berada di `before-r2/`, dan hasil *after* terbaru berada di `after/`.

| Tampilan | Viewport | Figma | Before | After | Catatan |
| --- | --- | --- | --- | --- | --- |
| Admin Dashboard | 1200px | [figma](phase-05-qa/figma/25-7054-admin-dashboard.png) | [before-r2](phase-05-qa/before-r2/admin-dashboard-1200.jpg) | [after](phase-05-qa/after/admin-dashboard-1200.jpg) | `.admin-action-list` 3 kolom, `Lihat log` sejajar di atas, status terlokalisasi `Menunggu pembayaran` (P5B-01). |
| Admin Login | 1200px | [figma](phase-05-qa/figma/25-7028-admin-login.png) | [before-r2](phase-05-qa/before-r2/admin-login-1200.jpg) | [after](phase-05-qa/after/admin-login-1200.jpg) | Segitiga disclosure `Lupa kata sandi?` hilang (P5B-02). |
| Admin Orders | 1200px | [figma](phase-05-qa/figma/25-8450-admin-orders.png) | [before-r2](phase-05-qa/before-r2/admin-orders-1200.jpg) | [after](phase-05-qa/after/admin-orders-1200.jpg) | Toolbar filter sejajar vertikal dan bebas clipping (P5B-03). |
| Admin Orders tablet | 1024px | [figma](phase-05-qa/figma/25-11769-admin-orders-tablet.png) | [before-r2](phase-05-qa/before-r2/admin-orders-1024.jpg) | [after](phase-05-qa/after/admin-orders-1024.jpg) | Sidebar 170px tanpa overlap workspace; filter rapi (P5B-03). |
| Admin Products | 1200px | [figma](phase-05-qa/figma/25-7253-admin-products.png) | [before](phase-05-qa/before/admin-products-1200.jpg) | [after](phase-05-qa/after/admin-products-1200.jpg) | Bulk bar `flex-wrap: wrap` & reduced motion modal (P5-05). |
| Brand Adidas | 1200px | [figma](phase-05-qa/figma/25-4725-brand-adidas-desktop.png) | [before-r2](phase-05-qa/before-r2/brand-adidas-1200.jpg) | [after](phase-05-qa/after/brand-adidas-1200.jpg) | Pill filter dan sort berada satu baris (P5B-07). |
| Lacak pengiriman | 1200px | [figma](phase-05-qa/figma/25-2134-tracking-desktop.png) | [before-r2](phase-05-qa/before-r2/order-tracking-1200.jpg) | [after](phase-05-qa/after/order-tracking-1200.jpg) | Badge `Dikirim` aksen kuning `#ffea00` (P5B-06). |
| Lacak pengiriman mobile | 390px | [figma](phase-05-qa/figma/25-2134-tracking-desktop.png) | [before-r2](phase-05-qa/before-r2/order-tracking-390.jpg) | [after](phase-05-qa/after/order-tracking-390.jpg) | Tanpa divider ganda & titik tengah ganda (P5B-04, P5B-05, P5B-06). |
| Pembayaran diterima | 1200px | [figma](phase-05-qa/figma/25-1818-payment-paid-desktop.png) | [before-r2](phase-05-qa/before-r2/payment-paid-1200.jpg) | [after](phase-05-qa/after/payment-paid-1200.jpg) | Garis divider tunggal; `39 · 1 item` bersih (P5B-04, P5B-05). |
| Pembayaran diterima mobile | 390px | [figma](phase-05-qa/figma/25-1818-payment-paid-desktop.png) | [before-r2](phase-05-qa/before-r2/payment-paid-390.jpg) | [after](phase-05-qa/after/payment-paid-390.jpg) | Garis divider tunggal; `39 · 1 item` bersih (P5B-04, P5B-05). |
| Detail pesanan mobile | 390px | — | [before-r2](phase-05-qa/before-r2/order-detail-390.jpg) | [after](phase-05-qa/after/order-detail-390.jpg) | Metadata `39 · 1 item` tanpa titik tengah ganda (P5B-05). |
| Akun profil mobile | 390px | [figma](phase-05-qa/figma/25-16569-account-profile-mobile.png) | [before-r2](phase-05-qa/before-r2/account-profile-390.jpg) | [after](phase-05-qa/after/account-profile-390.jpg) | Menu akun terbungkus kartu `#f7f7f7` (P5B-08). |
| Akun profil desktop | 1200px | [figma](phase-05-qa/figma/25-5635-account-profile-desktop.png) | [before](phase-05-qa/before/account-profile-1200.jpg) | [after](phase-05-qa/after/account-profile-1200.jpg) | Header `1101px` bebas overflow; `aria-current` akurat (P5-01, P5-04). |
| Detail produk desktop | 1200px | [figma](phase-05-qa/figma/25-1117-product-desktop.png) | [before](phase-05-qa/before/product-1200.jpg) | [after](phase-05-qa/after/product-1200.jpg) | Tabs, ukuran, kuantitas `+/-`, dan dialog panduan ukuran lulus klikabilitas. |
| Detail produk mobile | 390px | [figma](phase-05-qa/figma/25-12594-product-mobile.png) | [before](phase-05-qa/before/product-390.jpg) | [after](phase-05-qa/after/product-390.jpg) | Layout dan bottom nav konsisten. |
| Kontak resmi | 1200px | [figma](phase-05-qa/figma/25-1028-contact-desktop.png) | [before](phase-05-qa/before/contact-1200.jpg) | [after](phase-05-qa/after/contact-1200.jpg) | Konsisten dengan data resmi yang tersedia. |
| Home Clean Retail | 1280px | — | [before](phase-05-qa/before/home-1280.jpg) | [after](phase-05-qa/after/home-1280.jpg) | Aset *lazy* termuat penuh; header fluid. |
| Home sesuai dokumen | 1200px | — | [before](phase-05-qa/before/home-1200.jpg) | [after](phase-05-qa/after/home-1200.jpg) | Panah kiri carousel bebas tumpang tindih (P5-02). |
| Home mobile | 390px | — | [before](phase-05-qa/before/home-390.jpg) | [after](phase-05-qa/after/home-390.jpg) | Pill filter kategori membungkus 2 baris (P5-03). |
| Admin Products mobile | 390px | — | [before](phase-05-qa/before/admin-products-390.jpg) | [after](phase-05-qa/after/admin-products-390.jpg) | Bulk bar `flex-wrap: wrap` & zero overflow pada `320px`. |

## 4. Hasil Pengujian Responsif, Klikabilitas, Lintas-Browser, Regresi & Otomasi

### Automated tests & build
| Pemeriksaan | Hasil |
| --- | --- |
| `npm test` (termasuk 10 test di `tests/Frontend/phase-five-qa.test.mjs`) | **84/84 PASS** |
| `npm run build` (Vite production) | **PASS** |
| `npm run build:vercel` (prerender statis) | **PASS** |
| `npm run test:vercel` (`tests/Smoke/prerender-dist.mjs`) | **PASS (1/1)** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **PASS (1/1)** |
| `vendor/bin/phpunit` (PHP 8.4.28, MySQL `planet_shoes_testing`) | **89/89 PASS (542.345 assertions)** |

### Suite Phase 5 lintas-browser (`tests/Browser/storefront-phase-five.mjs`, `PHASE5_ASSERT=1`)
Lebar Chromium: `320, 360, 390, 430, 760, 761, 768, 1024, 1100, 1101, 1200, 1280, 1440, 1920` (14 lebar).
Lebar Firefox & WebKit: `320, 390, 760, 761, 1024, 1100, 1101, 1200, 1280` (9 lebar termasuk kedua batas breakpoint kritis).

| Engine | Pemeriksaan | Temuan | JS Errors | Interaksi, Klikabilitas & A11Y | Bukti JSON |
| --- | ---: | ---: | ---: | --- | --- |
| Chromium | 429 | 0 | 0 | 7/7 grup lulus | [JSON](phase-05-qa/after/phase5-chromium.json) |
| Firefox | 126 | 0 | 0 | 7/7 grup lulus | [JSON](phase-05-qa/after/phase5-firefox.json) |
| WebKit | 126 | 0 | 0 | 7/7 grup lulus | [JSON](phase-05-qa/after/phase5-webkit.json) |
| **Total Phase 5** | **681** | **0** | **0** | **21/21** | — |

Asersi yang diverifikasi pada ketiga browser (tanpa `force: true` maupun synthetic JS click):
- Zero horizontal overflow (`scrollWidth <= innerWidth + 1`), zero header overflow, zero header control overlap, zero admin sidebar/workspace overlap, zero broken loaded images, zero unexpected open dialogs.
- Transisi breakpoint katalog & restorasi layout (`1280 -> 761 -> 760 -> 390 -> 761 -> 1100 -> 1101 -> 1280`) mengembalikan `.catalog-sidebar` antara dialog mobile dan kolom desktop dengan akurat.
- Search overlay buka/Escape, toggle bahasa ID/EN desktop dan menu mobile, hero carousel prev/next, dropdown kategori/cabang + Escape, dialog panduan ukuran + Escape.
- **Klikabilitas & fidelitas Round 2**: detail produk (ukuran, `+`/`-` kuantitas, 3 tab deskripsi `aria-selected`), toolbar brand `#brand-collection-links` & `.brand-products-toolbar` satu baris + sort `low`/`featured`, ringkasan bayar lunas tanpa `·  ·` & `borderBottomWidth: 0px`, badge tracking kuning `.section-one-badge-accent` & klik `Salin resi`, menu akun mobile `#f7f7f7` & 5 perpindahan tab, `<details>` `Lupa kata sandi?` admin (klik + Enter + `list-style-type: none`), dashboard `.admin-action-list` (`fontSize <= 14px`, header `Lihat log` sejajar, tanpa slug `pending_payment`), dan submit filter `/admin/orders`.
- `#open-account` `aria-current`: `"page"` di `/akun`, `"null"` di `/`.
- Bulk bar admin `320px`: `flexWrap: "wrap"`, `docOverflow: 0`, modal reduced motion `animationName: "none"`.

### Suite regresi antarmodul (Chromium)
| Suite | Hasil |
| --- | --- |
| `tests/Browser/storefront-section-one.mjs` (390, 1200) | **44 pemeriksaan PASS** |
| `tests/Browser/storefront-section-two.mjs` (390, 1200) | **53 pemeriksaan, 7 urutan interaksi PASS** |
| `tests/Browser/storefront-section-six.mjs` (390, 1200) | **36 pemeriksaan, 7 grup interaksi PASS** |
| `tests/Browser/storefront-mobile-services.mjs` (390, 1200) | **70 pemeriksaan, 5 grup interaksi PASS** |
| `tests/Browser/storefront-phase-four.mjs` (390, 760, 761, 1200) | **36 pemeriksaan, 5 grup interaksi PASS** |
| `tests/Browser/admin-sidebar.mjs` (31 frame, 14 route tambahan, 13 cek) | **31/31 frame, 14/14 route, 13/13 cek PASS, 0 error** |

## 5. Matriks Cakupan Final (148 Referensi Figma)

Status valid: `PASS`, `FAIL`, `BLOCKED`, `NOT TESTED`.
`QA Result = PASS` berarti tampilan, interaksi lokal, dan responsivitas telah terverifikasi pada lingkup frontend dan kontrak data yang didukung. `QA Result = BLOCKED` berarti desain menuntut integrasi eksternal produksi, kontrak/schema backend yang belum tersedia, data resmi toko yang belum terverifikasi, atau keputusan bisnis yang masih terbuka (tanpa mengklaim fitur fiktif).

| Section | Frame | Node ID | Route | Visual Status | Interaction Status | Responsive Status | QA Result | Evidence | Remaining Blocker |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 01 | Clean Retail | 25:110 | / (1280px) | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/home-1280.jpg) | — |
| 01 | 01 Home sesuai dokumen | 25:572 | / (1200px) | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/home-1200.jpg) | Konten katalog dinamis; panah hero diperbaiki (P5-02) |
| 01 | 02 Profil toko | 25:923 | /tentang | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/about-390.jpg) | Jam operasional cabang belum terverifikasi |
| 01 | 03 Kontak resmi | 25:1028 | /kontak | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/contact-1200.jpg) | Jam buka menunggu konfirmasi resmi toko |
| 01 | 04 Detail produk & stok | 25:1117 | /produk/{slug} | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/product-1200.jpg) | — |
| 01 | 05 Keranjang login wajib | 25:1279 | /keranjang | PASS | PASS | PASS | BLOCKED | [s01](section-01-qa/05-cart.jpg) | Login wajib bertentangan dengan guest checkout yang didukung |
| 01 | 06 Login sebelum checkout | 25:1379 | /checkout/masuk | PASS | PASS | PASS | BLOCKED | [s01](section-01-qa/06-checkout-login.jpg) | Login wajib checkout belum diaktifkan |
| 01 | 07 Alamat & pengiriman | 25:1459 | /checkout | PASS | PASS | PASS | BLOCKED | [s01](section-01-qa/07-checkout.jpg) | Provider shipping produksi belum aktif |
| 01 | 08 Pembayaran | 25:1622 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s01](section-01-qa/08-payment-method.jpg) | Payment gateway produksi belum aktif |
| 01 | 09 Menunggu pembayaran | 25:1740 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/payment-pending-390.jpg) | Instruksi & verifikasi provider produksi belum diuji |
| 01 | 10 Pembayaran terverifikasi | 25:1818 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/payment-paid-1200.jpg) | Webhook pembayaran produksi belum diuji |
| 01 | 11 Pembayaran gagal | 25:1898 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s01](section-01-qa/11-failed.jpg) | Notifikasi gateway produksi belum diuji |
| 01 | 12 Pembayaran kedaluwarsa | 25:1969 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s01](section-01-qa/12-expired.jpg) | Notifikasi kedaluwarsa gateway produksi belum diuji |
| 01 | 13 Stok berubah | 25:2041 | /keranjang | PASS | PASS | PASS | PASS | [s01](section-01-qa/13-stock-change.jpg) | — |
| 01 | 14 Lacak pengiriman | 25:2134 | /pesanan/{token}?lacak=1 | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/order-tracking-1200.jpg) | Timeline scan kurir, ETA, dan peta live belum tersedia |
| 01 | 15 Pengaduan | 25:2221 | /pengaduan | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/complaint-390.jpg) | Backend tiket, lampiran, dan balasan admin belum tersedia |
| 02 | 02.01 Katalog | 25:2383 | /katalog | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/catalog-1200.jpg) | — |
| 02 | 02.02 Lifestyle | 25:2678 | /katalog?category=Lifestyle | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-02-lifestyle-1200.jpg) | — |
| 02 | 02.03 Running | 25:2866 | /katalog?category=Running | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-03-running-1200.jpg) | — |
| 02 | 02.04 Aksesoris | 25:3086 | /katalog?category=Aksesoris | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-04-accessories-1200.jpg) | — |
| 02 | 02.05 Detail produk | 25:3278 | /produk/{slug} | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/product-1200.jpg) | — |
| 02 | 02.06 Keranjang berisi | 25:3430 | /keranjang | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/regression-05-cart.jpg) | — |
| 02 | 02.07 Pengiriman | 25:3535 | /checkout | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/regression-07-checkout.jpg) | Provider shipping produksi belum diverifikasi |
| 02 | 02.08 Metode pembayaran | 25:3691 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/regression-08-payment-method.jpg) | Provider payment produksi belum diverifikasi |
| 02 | 02.09 Menunggu pembayaran | 25:3810 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/regression-09-pending.jpg) | Instruksi provider produksi belum diuji |
| 02 | 02.10 Pembayaran berhasil | 25:3892 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/payment-paid-1200.jpg) | Webhook produksi belum diuji |
| 02 | 02. Tracking pesanan | 25:3980 | /pesanan/{token}?lacak=1 | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/order-tracking-1200.jpg) | Pelacakan langsung kurir dan peta belum tersedia |
| 02 | 02.11 Masuk akun | 25:4135 | /masuk | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-12-login-1200.jpg) | — |
| 02 | 02.12 Daftar akun | 25:4217 | /daftar | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-13-register-1200.jpg) | — |
| 02 | 02.13 Lupa kata sandi | 25:4298 | /akun/lupa-kata-sandi | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-14-forgot-1200.jpg) | — |
| 02 | 02.14 Tautan reset dikirim | 25:4369 | /akun/lupa-kata-sandi | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/02-15-reset-confirmation-1200.jpg) | Pengiriman email produksi belum diuji |
| 02 | 02.17 Detail & status pesanan | 25:4432 | /pesanan/{token}?detail=1 | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/order-detail-390.jpg) | — |
| 02 | 02.18 Alamat tersimpan | 25:4538 | /akun#alamat | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/03-03-addresses-1200.jpg) | — |
| 02 | 02.19 Profil toko | 25:4630 | /tentang | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/regression-02-profile.jpg) | — |
| 02 | 02.20 Brand Adidas | 25:4725 | /brand?brand=Adidas | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/brand-adidas-1200.jpg) | — |
| 02 | 02.21 Daftar event | 25:4923 | /kegiatan | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-20-events-1200.jpg) | — |
| 02 | 02.22 Detail event | 25:5015 | /kegiatan/{slug} | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-21-event-detail-1200.jpg) | Pendaftaran event belum dibuka |
| 02 | 02.23 Form pengaduan | 25:5113 | /pengaduan | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-22-complaint-1200.jpg) | Unggah/kirim tiket melalui WhatsApp |
| 02 | 02.24 Status pengaduan | 25:5212 | /pengaduan (draf) | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/02-23-complaint-local-status-1200.jpg) | Tiket dan status admin belum tersedia |
| 02 | 02.25 Panduan ukuran | 25:5293 | /panduan-ukuran | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-24-size-guide-1200.jpg) | Konfirmasi ukuran resmi per model |
| 02 | 02.26 Pencarian produk | 25:5422 | /katalog?q=... | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/search-390.jpg) | Ikon favorit memerlukan kontrak wishlist |
| 02 | 02.27 Pencarian tanpa hasil | 25:5502 | /katalog?q=... | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/02-26-empty-search-1200.jpg) | — |
| 02 | 02.28 Keranjang kosong | 25:5572 | /keranjang | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/cart-empty-390.jpg) | — |
| 03 | 03.01 Profil saya | 25:5635 | /akun#profil | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/account-profile-1200.jpg) | Header 1101px & aria-current diperbaiki (P5-01, P5-04) |
| 03 | 03.02 Pesanan saya | 25:5791 | /akun#pesanan | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/03-02-orders-1200.jpg) | — |
| 03 | 03.03 Alamat tersimpan | 25:5957 | /akun#alamat | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/03-03-addresses-1200.jpg) | — |
| 03 | 03.04 Member saya | 25:6129 | /akun#member | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/03-04-member-1200.jpg) | Aturan diskon, benefit history & hadiah belum lengkap |
| 03 | 03.05 Detail hadiah | 25:6303 | /akun#hadiah | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/03-05-gift-1200.jpg) | Alokasi hadiah dan kode pengambilan belum tersedia |
| 03 | 03.06 Pengaduan | 25:6469 | /akun#pengaduan | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/03-06-complaints-1200.jpg) | Tiket, lampiran, dan balasan admin belum tersedia |
| 03 | 03.07 Pengaturan | 25:6624 | /akun#pengaturan | PASS | PASS | PASS | BLOCKED | [s02](section-02-04-qa/03-07-settings-1200.jpg) | Preferensi notifikasi server belum didukung |
| 03 | 03.08 Keluar | 25:6795 | /akun#keluar | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/03-08-logout-1200.jpg) | — |
| 04 | 04.01 Urutkan produk | 25:6924 | /katalog, /brand (select) | PASS | PASS | PASS | PASS | [s02](section-02-04-qa/04-01-sort-1200.jpg) | — |
| 05 | 01 Admin Login | 25:7028 | /admin/login | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/admin-login-1200.jpg) | Reset password admin belum tersedia |
| 05 | 02 Dashboard | 25:7054 | /admin | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/admin-dashboard-1200.jpg) | Statistik pengaduan dan audit umum belum tersedia |
| 05 | 03 Products | 25:7253 | /admin/products | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/admin-products-1200.jpg) | Bulk bar & reduced motion modal diperbaiki (P5-05) |
| 05 | 04 Editor produk & varian | 25:7476 | /admin/products/{product}/edit | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/04.png) | Terjemahan bilingual dan stok minimum per SKU |
| 05 | 05 Categories | 25:7664 | /admin/categories | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/05.png) | Nama English belum tersimpan |
| 05 | 06 Brands | 25:7825 | /admin/brands | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/06.png) | Metadata sumber/draft belum tersedia |
| 05 | 07 Brand detail | 25:7992 | /admin/brands/{brand}/edit | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/07.png) | Deskripsi bilingual dan sumber logo |
| 05 | 08 Inventory | 25:8109 | /admin/inventory | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/08.png) | Stok cabang, reservasi & minimum per SKU |
| 05 | 09 Inventory adjustment | 25:8320 | /admin/inventory/{variant}/adjust | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/09.png) | Stok per cabang belum tersedia |
| 05 | 10 Orders | 25:8450 | /admin/orders | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/admin-orders-1200.jpg) | — |
| 05 | 11 Order & tracking | 25:8619 | /admin/orders/{order} | PASS | PASS | PASS | PASS | [adm](../admin-qa/sidebar-regression/frames/11.png) | Otomasi provider kurir |
| 05 | 12 Payments | 25:8775 | /admin/payments | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/12.png) | DOIT.id sandbox/production & rekonsiliasi |
| 05 | 13 Customers | 25:8954 | /admin/customers | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/13.png) | Agregat total dibayar & status pelanggan |
| 05 | 14 Customer detail | 25:9105 | /admin/customers/{customer} | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/14.png) | Bahasa, total dibayar, pengaduan, linkage order guest |
| 05 | 15 Events | 25:9248 | /admin/events | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/15.png) | Schema & alur publikasi penuh perlu diverifikasi |
| 05 | 16 Event editor | 25:9390 | /admin/events/editor | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/16.png) | Jadwal, lokasi, media, publikasi |
| 05 | 17 Complaints | 25:9532 | /admin/complaints | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/17.png) | Modul support ticket di luar scope tim (`3127e60`) |
| 05 | 18 Support ticket | 25:9679 | /admin/complaints/editor | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/18.png) | Di luar scope menurut `3127e60` |
| 05 | 19 Vouchers | 25:9812 | /admin/promotions | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/19.png) | Batas maksimum persen & per pelanggan |
| 05 | 20 Voucher editor | 25:9952 | /admin/promotions/{promotion}/edit | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/20.png) | Stacking/usage per pelanggan |
| 05 | 21 Website content | 25:10087 | /admin/content | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/21.png) | CMS hero/CTA/footer/Instagram bilingual penuh |
| 05 | 22 Reports | 25:10238 | /admin/reports | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/22.png) | Laporan refund/provider lanjutan |
| 05 | 23 Settings | 25:10396 | /admin/settings | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/23.png) | Preferensi global sistem belum persist |
| 05 | 24 Integrations | 25:10544 | /admin/settings/integrations | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/24.png) | Kredensial provider pembayaran/pengiriman |
| 05 | 25 RBAC | 25:10687 | /admin/settings/roles | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/25.png) | Perubahan role & audit role belum tersedia |
| 05 | 26 Activity | 25:10899 | /admin/settings/activity | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/26.png) | Audit log keseluruhan aktivitas |
| 05 | 27 Access denied | 25:11061 | /admin/settings/roles (403) | PASS | PASS | PASS | PASS | [adm](../admin-qa/sidebar-regression/frames/27.png) | — |
| 05 | 28 Orders tablet | 25:11769 | /admin/orders (1024px) | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/admin-orders-1024.jpg) | — |
| 05 | 29 Membership | 25:11161 | /admin/members | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/29.png) | Pendaftaran, eligibility & ledger member belum ada |
| 05 | 30 Membership discount | 25:11389 | /admin/members/discount | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/30.png) | Aturan diskon & kuota member belum ada |
| 05 | 31 Membership accessories | 25:11583 | /admin/members/accessories | PASS | PASS | PASS | BLOCKED | [adm](../admin-qa/sidebar-regression/frames/31.png) | Eligibility, klaim & stok hadiah aksesoris belum ada |
| 06 | 30 — Home · Indonesia · Mobile | 25:11940 | / | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/home-390.jpg) | Pill filter diperbaiki wrap 2 baris (P5-03) |
| 06 | 31 — Katalog semua produk · Mobile | 25:12346 | /katalog | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/catalog-390.jpg) | — |
| 06 | 32 — Detail produk & ukuran · Mobile | 25:12594 | /produk/{slug} | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/product-390.jpg) | Tautan brand eksternal & gambar khusus produk |
| 06 | 33 — Keranjang berisi · Mobile | 25:12739 | /keranjang | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/cart-33-05-390.jpg) | — |
| 06 | 35 — Checkout metode pembayaran · Mobile | 25:12854 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/payment-35-08-390.jpg) | Metode/provider produksi belum terverifikasi |
| 06 | 01 — Home sesuai dokumen · Mobile | 25:12984 | /?tampilan=ringkas | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/home-compact-390.jpg) | — |
| 06 | 04 — Produk stok & beli sekarang · Mobile | 25:13333 | /produk/{slug} | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/product-390.jpg) | — |
| 06 | 05 — Keranjang login wajib · Mobile | 25:13478 | /keranjang | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/cart-33-05-390.jpg) | Guest checkout tetap dipertahankan |
| 06 | 07 — Checkout pelanggan masuk · Mobile | 25:13592 | /checkout | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/checkout-07-signed-in-390.jpg) | Ongkir provider produksi belum diuji |
| 06 | 09 — Menunggu verifikasi pembayaran · Mobile | 25:13770 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/payment-pending-390.jpg) | Notifikasi provider produksi belum tersedia |
| 06 | 10 — Pembayaran terverifikasi · Mobile | 25:13863 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/payment-10-no-resi-390.jpg) | Verifikasi provider produksi belum diuji |
| 06 | 10 — Pembayaran berhasil · Mobile | 25:13956 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/payment-paid-390.jpg) | Transaksi produksi tidak diuji |
| 06 | 13 — Validasi stok berubah · Mobile | 25:14058 | /keranjang | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/cart-13-stock-changed-390.jpg) | — |
| 06 | Tracking pesanan · Mobile | 25:14164 | /pesanan/{token}?lacak=1 | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/order-tracking-390.jpg) | Peta perjalanan & ETA provider tidak tersedia |
| 06 | 27 — Pencarian tanpa hasil · Mobile | 25:14334 | /katalog?q=... | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/search-27-empty-390.jpg) | — |
| 06 | 28 — Keranjang kosong · Mobile | 25:14417 | /keranjang | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/cart-empty-390.jpg) | — |
| 06 | 26 — Pencarian produk · Mobile | 25:14492 | /katalog?q=... | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/search-390.jpg) | Favorit/wishlist belum memiliki kontrak |
| 06 | 25 — Panduan ukuran · Mobile | 25:14585 | /panduan-ukuran | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/sizeguide-390.jpg) | — |
| 06 | 34 — Checkout pengiriman · Mobile | 25:14728 | /checkout | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/checkout-34-guest-390.jpg) | Ongkir produksi belum terverifikasi |
| 06 | 08 — Pembayaran langsung · Mobile | 25:14929 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/payment-35-08-390.jpg) | Provider produksi belum terverifikasi |
| 07 | Kategori Lifestyle · Mobile | 25:15059 | /katalog?category=Lifestyle | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/07-category-lifestyle-390.jpg) | — |
| 07 | Kategori Running · Mobile | 25:15197 | /katalog?category=Running | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/07-category-running-390.jpg) | — |
| 07 | Kategori Aksesoris · Mobile | 25:15366 | /katalog?category=Aksesoris | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/07-category-accessories-390.jpg) | — |
| 07 | Brand Adidas · Mobile | 25:15507 | /brand?brand=Adidas | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/brand-adidas-390.jpg) | Duplikat CSS logo dibersihkan (P5-06) |
| 07 | Panel filter · Lifestyle | 25:15696 | /katalog?category=Lifestyle | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/07-filter-lifestyle-390.jpg) | — |
| 07 | Panel filter · Running | 25:15765 | /katalog?category=Running | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/07-filter-running-390.jpg) | — |
| 07 | Panel filter · Aksesoris | 25:15835 | /katalog?category=Aksesoris | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/07-filter-accessories-390.jpg) | — |
| 07 | Panel filter · Semua produk | 25:15905 | /katalog | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/catalog-filter-drawer-390.jpg) | — |
| 08 | 36 — Masuk akun · Mobile | 25:15976 | /masuk | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/login-390.jpg) | — |
| 08 | 37 — Akun pesanan saya · Mobile | 25:16069 | /akun#pesanan | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/08-account-orders-390.jpg) | — |
| 08 | 38 — Profil toko (koleksi) · Mobile | 25:16244 | /tentang?tampilan=profil | PASS | PASS | PASS | PASS | [p04](phase-04-qa/08-about-390.jpg) | — |
| 08 | 39 — Daftar event · Mobile | 25:16349 | /kegiatan | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/events-390.jpg) | — |
| 08 | 40 — Form pengaduan · Mobile | 25:16457 | /pengaduan | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/complaint-390.jpg) | Unggah/status tiket server belum tersedia |
| 08 | Akun — Profil saya · Mobile | 25:16569 | /akun#profil | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/account-profile-390.jpg) | — |
| 08 | Akun — Alamat tersimpan · Mobile | 25:16718 | /akun#alamat | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/08-account-address-saved-390.jpg) | — |
| 08 | Akun — Member saya · Mobile | 25:16885 | /akun#member | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/08-member-390.jpg) | Aturan benefit, aktivitas & diskon lengkap belum ada |
| 08 | Akun — Detail hadiah member · Mobile | 25:17054 | /akun#hadiah | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/08-member-gift-390.jpg) | Stok/hak alokasi/kode pengambilan belum tersedia |
| 08 | Akun — Pengaduan saya · Mobile | 25:17215 | /akun#pengaduan | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/08-account-complaints-390.jpg) | Tiket, unggah, balasan server belum tersedia |
| 08 | Akun — Pengaturan akun · Mobile | 25:17365 | /akun#pengaturan | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/08-account-settings-390.jpg) | Layanan notifikasi server belum tersedia |
| 08 | Akun — Keluar akun · Mobile | 25:17531 | /akun#keluar | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/08-account-logout-390.jpg) | — |
| 08 | 12 — Daftar akun · Mobile | 25:17654 | /daftar | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/register-390.jpg) | — |
| 08 | 13 — Lupa kata sandi · Mobile | 25:17748 | /akun/lupa-kata-sandi | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/08-forgot-390.jpg) | — |
| 08 | 14 — Tautan reset dikirim · Mobile | 25:17833 | /akun/lupa-kata-sandi | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/08-reset-confirmation-390.jpg) | Pengantaran email produksi belum diverifikasi |
| 08 | 17 — Detail & status pesanan · Mobile | 25:17909 | /pesanan/{token}?detail=1 | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/order-detail-390.jpg) | — |
| 08 | 18 — Alamat tersimpan alternatif · Mobile | 25:18028 | /akun?tampilan=ringkas#alamat | PASS | PASS | PASS | PASS | [p04](phase-04-qa/08-addresses-saved-390.jpg) | — |
| 08 | 22 — Detail event · Mobile | 25:18134 | /kegiatan/{slug} | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/08-event-detail-390.jpg) | Pendaftaran event/aturan izin belum diverifikasi |
| 08 | 24 — Status pengaduan · Mobile | 25:18245 | /pengaduan (draf) | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/08-complaint-status-390.jpg) | Status tiket dari admin belum tersedia |
| 08 | 15 — Pengaduan & kontak resmi · Mobile | 25:18339 | /pengaduan?tampilan=kontak | PASS | PASS | PASS | BLOCKED | [p04](phase-04-qa/08-complaint-contact-390.jpg) | Tiket dan lampiran server belum tersedia |
| 09 | 16 — Profil toko data Instagram · Mobile | 25:18450 | /tentang | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/about-390.jpg) | Jam operasional dan alamat resmi per cabang |
| 09 | 17 — Kontak & WhatsApp resmi · Mobile | 25:18562 | /kontak | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/09-contact-390.jpg) | — |
| 09 | 18 — Login sebelum checkout · Mobile | 25:18655 | /checkout/masuk | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/09-checkout-login-390.jpg) | — |
| 09 | 19 — Pembayaran gagal · Mobile | 25:18748 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/09-payment-failed-390.jpg) | Provider/retry pembayaran produksi belum terverifikasi |
| 09 | 20 — Pembayaran kedaluwarsa · Mobile | 25:18832 | /pesanan/{token} | PASS | PASS | PASS | BLOCKED | [s06](section-06-11-qa/09-payment-expired-390.jpg) | Integrasi kedaluwarsa provider belum terverifikasi |
| 09 | 21 — Lacak pengiriman · Mobile | 25:18917 | /pesanan/{token}?lacak=1 | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/order-tracking-390.jpg) | Data live kurir, ETA, atau peta belum tersedia |
| 10 | ID · Menu samping | 25:19018 | Shared dialog | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/mobile-menu-390.jpg) | — |
| 10 | ID · Menu samping — Kategori | 25:19058 | Shared dialog + Kategori | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/10-id-categories-390.jpg) | — |
| 10 | ID · Menu samping — Cabang | 25:19107 | Shared dialog + Cabang | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/10-id-branches-390.jpg) | — |
| 10 | EN · Menu samping | 25:19152 | Shared dialog + EN | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/10-en-menu-390.jpg) | — |
| 10 | EN · Menu samping — Categories | 25:19192 | Shared dialog + Categories | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/10-en-categories-390.jpg) | — |
| 10 | EN · Menu samping — Branches | 25:19241 | Shared dialog + Branches | PASS | PASS | PASS | PASS | [s06](section-06-11-qa/10-en-branches-390.jpg) | — |
| 11 | 36 — Masuk akun ringkas · Mobile | 25:19288 | /masuk?tampilan=ringkas | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/login-compact-390.jpg) | — |
| 11 | 37 — Akun pesanan saya ringkas · Mobile | 25:19375 | /akun?tampilan=ringkas#pesanan | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/account-orders-compact-390.jpg) | — |
| 11 | 38 — Profil toko ringkas · Mobile | 25:19476 | /tentang?tampilan=ringkas | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/about-compact-390.jpg) | — |
| 11 | 39 — Daftar event ringkas · Mobile | 25:19576 | /kegiatan?tampilan=ringkas | PASS | PASS | PASS | PASS | [after](phase-05-qa/after/events-compact-390.jpg) | Pendaftaran event belum terintegrasi |
| 11 | 40 — Form pengaduan ringkas · Mobile | 25:19676 | /pengaduan?tampilan=ringkas | PASS | PASS | PASS | BLOCKED | [after](phase-05-qa/after/complaint-compact-390.jpg) | Unggahan dan tiket server belum tersedia |

### Ringkasan status 148 referensi
- **PASS**: **74** referensi (visual, interaksi lokal, dan responsivitas lulus penuh)
- **BLOCKED**: **74** referensi (tergantung integrasi eksternal produksi, modul backend yang belum tersedia, data operasional toko yang belum dikonfirmasi, atau keputusan aturan bisnis)
- **FAIL**: **0**
- **NOT TESTED**: **0**

## 6. Keterbatasan & Blocker Backend/Produksi yang Tersisa

1. **Pembayaran & pengiriman produksi**: kredensial DOIT.id, verifikasi webhook produksi, provider kurir/ongkir live, timeline scan kurir, ETA, dan peta tracking.
2. **Fitur akun & layanan**: wishlist/favorit, aturan benefit & diskon membership, alokasi hadiah & kode pengambilan, tiket pengaduan + unggahan lampiran + balasan admin (dikeluarkan pada `3127e60`), preferensi notifikasi persisten di server, serta pendaftaran event.
3. **Konfirmasi data & kebijakan bisnis**: jam operasional dan alamat rinci resmi per cabang, aturan login wajib vs guest checkout (guest checkout tetap aktif), kebijakan reservasi stok, expiry/pembatalan/refund/retur, serta manajemen role/audit log/reset password admin menyeluruh.
4. **Cakupan uji yang belum dilakukan**: pengujian perangkat fisik nyata, pengiriman email SMTP produksi, transaksi payment gateway produksi, serta automated pixel-diff berbasis gambar Figma.

## 7. Verdict Final

**CONDITIONAL PASS**

Seluruh cakupan frontend lokal (148 referensi across Section 01–11, 14 lebar viewport termasuk batas `760/761px` dan `1100/1101px`, Chromium/Firefox/WebKit, 84 frontend tests, 89 Laravel tests, Vite/Vercel/Smoke build, 21/21 grup interaksi & klikabilitas lintas-browser, dan seluruh 6 suite regresi browser) **lulus tanpa defect kritis maupun temuan JS error**. Klaim kesiapan produksi penuh dan kesetaraan pixel-perfect atas data dinamis/integrasi eksternal belum dinyatakan sampai seluruh blocker backend dan keputusan bisnis pada bagian 6 diselesaikan.
