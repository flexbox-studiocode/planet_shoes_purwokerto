# Audit Aksesibilitas (WCAG 2.1 AA) — Planet Shoes

Tanggal audit: 22 Desember 2026
Branch kerja: `a11y/wcag-aa-audit`
Base branch: `origin/main` (`8c37b7e`, pasca PR #40, #41, #42, dan #43)

## 1. Ringkasan Eksekutif

Audit aksesibilitas otomatis dan verifikasi keyboard/fokus dijalankan pada **40 route** (`25` storefront desktop `1280×800`, `5` storefront mobile `390×844`, dan `10` admin desktop `1200×800`) menggunakan `tests/Browser/accessibility-wcag-audit.mjs` terhadap lingkungan QA lokal terisolasi (`http://127.0.0.1:8797`, PHP `8.4.15`, SQLite sementara `database/a11y-audit.sqlite`).

| Metrik | Sebelum Perbaikan | Sesudah Perbaikan |
| --- | ---: | ---: |
| Route diaudit | 40 | **40** |
| Sampel kontras teks diuji | 3.033 | **3.034** |
| Keyboard & focus checks lulus | 11 / 13 | **13 / 13** |
| Total pelanggaran WCAG 2.1 AA | 61 *(59 nyata + 2 detektor)* | **0** |

---

## 2. Daftar Temuan & Perbaikan (`A11Y-01` – `A11Y-06`)

| ID | Kriteria WCAG | Temuan & Nilai Sebelum | Perbaikan & Nilai Sesudah | File |
| --- | --- | --- | --- | --- |
| `A11Y-01` | **1.4.3 Contrast (AA)** | Pita diskon `.discount` memakai teks putih `#fff` di atas `#ff0000` (**4.00:1** < 4.5:1) pada `/`, `/katalog` (desktop & mobile). | Ubah latar belakang `.discount` menjadi `#cc0000` (**5.89:1** dengan `#fff`, tetap merah terang). | `resources/css/storefront.css` |
| `A11Y-02` | **1.4.3 Contrast (AA)** | Label bagian sidebar admin `.admin-nav-label` memakai `#777` di atas `#141414` (**4.11:1** < 4.5:1) di seluruh halaman admin. | Ubah warna menjadi `#9a9a9a` (**6.6:1** di atas `#141414`). | `resources/css/admin.css` |
| `A11Y-03` | **1.4.3 Contrast (AA)** | Chip ukuran nonaktif (`.size-buttons input:disabled+span`) memakai warna dasar `#777` di atas `#f5f5f2` (**4.10:1** < 4.5:1). | Ubah warna dasar menjadi `#595959` (**6.41:1** di atas `#f5f5f2`). | `resources/css/pages.css` |
| `A11Y-04` | **1.3.1 Info & Relationships** | Halaman `/katalog` melompati level heading `h1 → h3` (kartu produk) pada desktop & mobile. | Tambahkan `<h2 class="sr-only">Daftar produk</h2>` di atas `#catalog-grid` dan `tabindex="-1"` pada `<main id="main">`. | `resources/views/catalog.blade.php` |
| `A11Y-05` | **2.5.8 Target Size (AA)** | Pada mobile `390px`, tautan/tombol `.footer-policies` (`18px`), tombol `Panduan Ukuran` footer (`21px`), dan tombol `Panduan ukuran` PDP (`18px`) memiliki tinggi `< 24px` (41 temuan di 5 halaman mobile). | Tambahkan `display: inline-flex; align-items: center; min-height: 24px;` pada `.footer-policies a/button`, `.site-footer .footer-grid button`, dan `[data-page="product"] [data-size-guide]`. | `resources/css/policies.css`, `resources/css/section-six.css` |
| `A11Y-06` | **2.4.1 Bypass Blocks** | Halaman `/admin/login` belum memiliki skip link, dan `<main id="main">` di `home.blade.php` belum memiliki `tabindex="-1"`. | Tambahkan `<a class="admin-skip" href="#main">Lewati ke formulir masuk</a>` + `id="main" tabindex="-1"` pada `/admin/login`, serta `tabindex="-1"` pada `<main id="main">` beranda. | `resources/views/admin/login.blade.php`, `resources/views/home.blade.php` |

*Catatan penyesuaian skrip auditor (bukan defect aplikasi):*
1. `#category-scrollbar` sudah menggunakan elemen native `<input type="range" min="0" max="1000" aria-label="Geser daftar kategori" aria-controls="category-grid">` yang memiliki implicit ARIA role `slider`; auditor disesuaikan agar menerima semantik native HTML.
2. Detektor `heading-order` diperbarui agar menyertakan heading `.sr-only` yang dibacakan pembaca layar.
3. Uji `Tab` pertama pada beranda dijalankan pada load baru agar fokus mulai dari atas dokumen (bukan dari tombol `#cookie-banner` di bagian bawah DOM), dan penutupan `#size-dialog` menunggu pelepasan kelas `has-modal-open` selesai.

---

## 3. Cakupan Keyboard, Fokus, & Dialog yang Lulus (`13 / 13`)

- `#branch-dialog` — tutup dengan `Escape` & hapus `has-modal-open`
- `#cookie-dialog` (dibuka dari `#cookie-banner` dan dari footer `[data-cookie-settings]`) — tutup dengan `Escape`, hapus `has-modal-open`, & fokus kembali ke tombol pemicu
- `#photo-dialog` — tutup dengan `Escape`, hapus `has-modal-open`, & fokus kembali ke pemicu
- `#size-dialog` — tutup dengan `Escape`, hapus `has-modal-open`, & fokus kembali ke pemicu
- `#mobile-nav-dialog` (`390px`) — tutup dengan `Escape`, hapus `has-modal-open`, & fokus kembali ke tombol menu
- `#admin-confirm-modal` — tutup dengan `Escape` & fokus kembali ke `[data-bulk-action]`
- Skip link storefront & admin memindahkan fokus ke `#main`
- Indikator `:focus-visible` terlihat jelas pada kontrol interaktif
- `#category-scrollbar` memiliki semantik native `<input type="range">` dengan `min`/`max`/`value`/`aria-label`/`aria-controls`
- Live region `#toast` (`role="status"`) dan `#promotion-message` (`aria-live="polite"`)

---

## 4. Hasil Pengujian & Regresi

| Suite / Perintah | Hasil |
| --- | --- |
| `tests/Browser/accessibility-wcag-audit.mjs` (`A11Y_ASSERT=1`) | **PASS** (`40` route, `3.034` sampel kontras, `13 / 13` keyboard checks, **`0` violations**) |
| `npm run build` | **PASS** (`4.59s`) |
| `npm test` (termasuk `tests/Frontend/accessibility-wcag.test.mjs` baru) | **106 / 106 PASS** (`fail: 0`) |
| `npm run build:vercel` | **PASS** |
| `npm run test:vercel` & `npm run test:smoke` | **1 / 1 PASS** masing-masing |
| `node --test tests/Browser/policies.mjs` | **1 / 1 PASS** (`3593.2ms`) |
| `tests/Browser/figma-parity.mjs` (`320`–`1440px` + guest voucher checkout) | **PASS** (`exit 0`) |
| `vendor/bin/phpunit` (PHP `8.4.15`, SQLite `planet_shoes_testing`) | **148 / 148 PASS** (`542.757` assertions, `01:10.931`) |

---

## 5. Catatan Keterbatasan

- Pengujian ini mencakup verifikasi otomatis DOM/ARIA/kontras/target-size serta alur keyboard & fokus di Chromium. Pengujian manual singkat dengan pembaca layar nyata (NVDA/Windows atau VoiceOver/macOS/iOS) tetap disarankan untuk *final sign-off* pra-peluncuran.
