# Audit Interaksi & Klikabilitas Menyeluruh — Planet Shoes

Tanggal audit: 22 Desember 2026
Branch kerja: `fix/full-interaction-audit`
Base branch: `origin/main` (`13e72e8`, setelah PR #40 dan PR #41 merged)

## 1. Ringkasan Eksekutif

Audit ini memeriksa seluruh halaman aktif dan interaksi utama website Planet Shoes (storefront desktop, storefront mobile, 6 halaman kebijakan, cookie consent banner/dialog, autentikasi & akun pelanggan, keranjang/checkout/voucher/pesanan/tracking, serta panel admin) pada **3 browser engine nyata (Chromium, Firefox, WebKit)** menggunakan `tests/Browser/animation-interaction-sweep.mjs` (`SWEEP_ASSERT=1`) di lingkungan QA terisolasi (`http://127.0.0.1:8796`, PHP `8.4.15`, SQLite sementara `database/interaction-audit.sqlite` yang dihapus setelah audit selesai).

- **Total route diaudit per engine:** **66** (`28` storefront desktop, `4` storefront mobile `390px`, `34` admin desktop)
- **Total scan kontrol interaktif:** **5.533 / engine** (**16.599** total lintas 3 engine)
- **Total check lintas 3 engine:** **1.044 / 1.044 PASS** (`348 / engine`)
- **Defect aplikasi ditemukan:** **0** (`0` findings, `0` console errors, `0` page errors, `0` dead links, `0` hitbox occlusion issues, `0` horizontal overflow)

---

## 2. Hasil Lintas-Browser (`tests/Browser/animation-interaction-sweep.mjs`)

| Engine | Checks | Passed | Findings | Console Errors | Page Errors | Dead Links | Hitbox Issues | Overflow Issues | Route Audits | Kontrol Di-scan |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Chromium | 348 | **348** | 0 | 0 | 0 | 0 | 0 | 0 | 66 | 5.533 |
| Firefox | 348 | **348** | 0 | 0 | 0 | 0 | 0 | 0 | 66 | 5.533 |
| WebKit | 348 | **348** | 0 | 0 | 0 | 0 | 0 | 0 | 66 | 5.533 |
| **Total** | **1.044** | **1.044** | **0** | **0** | **0** | **0** | **0** | **0** | **198** | **16.599** |

### Distribusi Check per Kelompok (per Engine)

| Kelompok | Jumlah Check | Status (3 Engine) |
| --- | ---: | --- |
| `navigation` (HTTP `200` pada seluruh route yang diaudit) | 88 | **PASS (88/88)** |
| `storefront-desktop` (dead links, hitbox occlusion, zero overflow — 28 route) | 84 | **PASS (84/84)** |
| `storefront-mobile` (dead links, hitbox occlusion, zero overflow — 4 route `390px`) | 12 | **PASS (12/12)** |
| `admin-desktop` (dead links, hitbox occlusion, zero overflow — 34 route) | 102 | **PASS (102/102)** |
| `interaction` (interaksi storefront, kebijakan, cookie consent, checkout, akun, mobile drawer) | 35 | **PASS (35/35)** |
| `animation` (header `.is-scrolled`, scroll-reveal, hero carousel WAAPI, reduced motion) | 20 | **PASS (20/20)** |
| `admin` (login details, bulk bar/modal/focus restore, voucher toggle, inventory estimate, filter member `#id`, orders filter, mobile admin nav) | 7 | **PASS (7/7)** |
| **Total** | **348** | **PASS (348/348)** |

---

## 3. Daftar Lengkap 66 Route yang Diaudit

Seluruh route berikut lulus pemeriksaan **HTTP 200**, **0 dead link** (`href=""`, `href="#"`, `javascript:`), **0 hitbox occlusion** (`elementFromPoint`), dan **0 horizontal overflow** (`scrollWidth <= innerWidth`) di Chromium, Firefox, dan WebKit:

### Storefront Desktop (`1280×800`) — 28 Route
- `/` (`273` kontrol), `/katalog` (`176`), `/brand?brand=Nike` (`166`), `/produk/contoh-sepatu-running-lite` (`127`), `/keranjang` (`114`), `/checkout` (`124`)
- `/pesanan/{paid}?lacak=1` (`110`), `/pesanan/{pending}` (`109`), `/pesanan/{paid}?detail=1` (`108`)
- `/kategori` (`140`), `/cabang` (`112`), `/tentang` (`122`), `/kontak` (`109`), `/pengaduan` (`119`), `/kegiatan` (`107`), `/kegiatan/sunday-5k-run` (`109`), `/kegiatan/qa-audit-event` (`109`), `/panduan-ukuran` (`108`)
- `/kebijakan-privasi` (`115`), `/syarat-dan-ketentuan` (`116`), `/kebijakan-retur` (`114`), `/kebijakan-pengiriman` (`114`), `/kebijakan-cookie` (`114`), `/kebijakan-garansi` (`115`)
- `/masuk` (`113`), `/checkout/masuk` (`111`, dalam context tamu terpisah), `/akun/lupa-kata-sandi` (`108`), `/akun#alamat` (`184`)

### Storefront Mobile (`390×844`) — 4 Route
- `/` (`273`), `/katalog` (`176`), `/produk/contoh-sepatu-running-lite` (`127`), `/kebijakan-privasi` (`115`)

### Panel Admin Desktop (`1200×800`) — 34 Route
- `/admin/login` (`6`), `/admin` (`28`), `/admin/products` (`48`), `/admin/products/create` (`32`), `/admin/products/1/edit` (`106`)
- `/admin/categories` (`107`), `/admin/brands` (`107`), `/admin/brands/1/edit` (`28`)
- `/admin/inventory` (`117`), `/admin/inventory/1/adjust` (`27`)
- `/admin/orders` (`38`), `/admin/orders/{adminToken}` (`23`), `/admin/payments` (`26`)
- `/admin/customers` (`24`), `/admin/customers/1` (`24`)
- `/admin/events` (`30`), `/admin/events/editor` (`33`), `/admin/complaints` (`22`), `/admin/complaints/editor` (`27`)
- `/admin/promotions` (`29`), `/admin/promotions/create` (`31`), `/admin/promotions/1/edit` (`32`)
- `/admin/content` (`38`), `/admin/reports` (`26`), `/admin/settings` (`32`), `/admin/settings/integrations` (`30`), `/admin/settings/roles` (`24`), `/admin/settings/activity` (`24`)
- `/admin/banners` (`21`), `/admin/branches` (`27`), `/admin/reviews` (`34`)
- `/admin/members` (`27`), `/admin/members/discount` (`36`), `/admin/members/accessories` (`32`)

---

## 4. Cakupan Interaksi yang Diverifikasi

- **Cookie Consent & Kebijakan (PR #41):** banner muncul di load pertama desktop & mobile, tombol `Tolak opsional` menyembunyikan banner dan bertahan setelah reload, tombol footer & `/akun#pengaturan` membuka `#cookie-dialog`, checkbox `#cookie-analytics` dapat diubah dan disimpan, `Escape` menutup dialog, seluruh 6 halaman kebijakan memiliki 1 `aria-current="page"` dan 6 tautan kebijakan di footer.
- **Beranda, Katalog & Produk (PR #40):** header mega-menu Kategori/Brand/Cabang dengan mutual exclusion dan `Escape`, overlay pencarian, toggle bahasa ID ↔ EN desktop & mobile, hero carousel (next, prev, double-click cepat, keyboard arrow, reduced-motion), scrollbar `#category-scrollbar` (klik & tombol `Home`), quick-view `#photo-dialog` (`open` & `Escape`), pill filter beranda, sort/reset katalog, pemilihan ukuran & kuantitas `+/-`, 3 tab info produk, dialog panduan ukuran, mobile hero CTA `.hero-mobile-cta` membuka grup cabang pada `#mobile-nav-dialog`, dan drawer filter mobile.
- **Keranjang, Checkout & Pesanan:** tambah ke keranjang dari PDP, update `#cart-count`, tombol `+`/`-`/panduan ukuran/`Hapus` pada keranjang SSR, pratinjau voucher `CONTOH10` dan invalidasi otomatis saat diganti `INVALID`, checkbox persetujuan kebijakan (`input[name="terms"]`) dapat dicentang/dilepas, serta tombol `Salin resi` pada tracking pesanan.
- **Akun Pelanggan:** toggle lihat kata sandi pada `/masuk` & `/daftar`, login & perpindahan 8 tab `/akun`, lazy load opsi provinsi pada `#alamat`, serta proteksi otorisasi `OrderStatusController::authorizeOrderAccess` (menolak pelanggan lain mengakses pesanan milik `customer_id` berbeda dengan HTTP `404`).
- **Admin Panel:** toggle `<details>` `Lupa kata sandi?`, bulk bar & modal konfirmasi `/admin/products` (animasi normal, `Batal`, `Escape`, restorasi fokus termasuk WebKit, cancel delete tanpa mutasi DB, reduced-motion), toggle tipe voucher `percent` ↔ `fixed`, estimasi live `/admin/inventory/1/adjust`, filter status & pencarian `#1` pada `/admin/members`, filter `/admin/orders`, serta toggle & resize `syncMenu()` navigasi mobile admin `390 ↔ 1200px`.

---

## 5. Suite Pendamping & Regresi Otomatis

| Suite / Perintah | Hasil |
| --- | --- |
| `npm run build` | **PASS** (`3.49s`) |
| `npm test` (`tests/Frontend/*.test.mjs`) | **101 / 101 PASS** (`fail: 0`) |
| `npm run build:vercel` | **PASS** (termasuk 6 halaman kebijakan) |
| `npm run test:vercel` (`tests/Smoke/prerender-dist.mjs`) | **1 / 1 PASS** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **1 / 1 PASS** |
| `tests/Browser/figma-parity.mjs` (`320`, `390`, `430`, `1280`, `1440px` + guest voucher checkout) | **PASS** (`exit 0`) |
| `node --test tests/Browser/policies.mjs` | **1 / 1 PASS** (`5209.9ms`) |
| `npm run test:storefront-language` (dengan `STOREFRONT_LANGUAGE_BASE=http://127.0.0.1:8796`) | **2 / 2 PASS** (`0` skipped, `43.4s`) |
| `vendor/bin/phpunit` (PHP `8.4.15`, SQLite `planet_shoes_testing`) | **138 / 138 PASS** (`542.673` assertions, `01:12.390`) |

---

## 6. Catatan Jujur & Penyesuaian Skrip Audit

Selama penyusunan skrip audit yang diperluas, terdapat 3 penyesuaian pada skrip uji (bukan bug aplikasi):
1. Audit `/checkout/masuk` dipisahkan ke browser context tamu tersendiri karena `showCheckoutLogin` secara sengaja menyimpan `url.intended = /checkout` sehingga login berikutnya dari `/masuk` diarahkan kembali ke `/checkout`.
2. Respons HTTP `422` yang disengaja saat menguji kode voucher `INVALID` ditandai `page._ignoreConsoleError = true` hanya selama klik tersebut.
3. Selector submit pencarian `/admin/members` dibatasi ke `main form.admin-filters` agar tidak mengenai tombol logout pada sidebar admin.

Selain itu:
- Pengujian lokal berjalan dengan `SHIPPING_PROVIDER=mock`, `PAYMENT_MOCK_ENABLED=true`, dan `DOIT_ENABLED=false`; koneksi live ke DOIT.id, Biteship, dan SMTP tetap perlu diverifikasi pada staging/produksi.
- Benefit & hadiah member pada `/admin/members` tetap berstatus menunggu skema backend khusus.
