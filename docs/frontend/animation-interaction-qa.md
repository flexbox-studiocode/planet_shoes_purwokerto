# Audit Animasi & Full Clickability Sweep — Planet Shoes

Tanggal audit: 21 Desember 2026
Branch kerja: `codex/animation-interaction-qa`
Base branch: `origin/main` (`5de8c18`, setelah PR #35 merged)

## 1. Ruang Lingkup & Metodologi

Audit ini menutup celah pengujian runtime pasca optimasi performa PR #33–#35 dengan menjalankan sweep otomatis `tests/Browser/animation-interaction-sweep.mjs` pada **3 browser engine (Chromium, Firefox, WebKit)** menggunakan interaksi pointer dan keyboard nyata (tanpa `force: true` maupun synthetic JS click):

- **Mode animasi normal (`reducedMotion: 'no-preference'`)** dan **reduced motion (`reducedMotion: 'reduce'`)**.
- **49 kombinasi route-viewport** dan **3.781 scan kontrol interaktif per engine** (`11.343` scan lintas 3 browser): memeriksa tidak adanya tautan mati (`href="#"`, `href=""`, `javascript:`) serta pengujian `document.elementFromPoint(cx, cy)` untuk mendeteksi tombol/link/input yang tertutup overlay (hitbox occlusion).
- **Lingkungan terisolasi:** `MySQL 8.4.3` (`127.0.0.1:33316`: `planet_shoes_browser_qa` & `planet_shoes_testing`) + `Laravel PHP 8.4.15` (`127.0.0.1:8765`). Database bisnis `planet_shoes` (`3306`) tidak disentuh.

---

## 2. Defect Terkonfirmasi & Perbaikan yang Diterapkan

| ID | Prioritas | Temuan & Akar Masalah | Perbaikan | File |
| --- | --- | --- | --- | --- |
| AI-01 | P1 | **Animasi modal admin tetap berjalan saat `prefers-reduced-motion: reduce` (`animationName=modalIn`).** Blok `@media (prefers-reduced-motion: reduce)` berada di baris 199 `admin.css`, *sebelum* deklarasi `.admin-modal-content { animation: modalIn 180ms ... }` di baris 306 dengan spesifisitas sama sehingga aturan reduced-motion kalah oleh cascade. | Pindahkan blok `@media (prefers-reduced-motion: reduce) { .button { transition: none; } .admin-modal-content { animation: none; } }` ke bagian akhir `resources/css/admin.css`. | `resources/css/admin.css` |
| AI-02 | P1 | **Tombol aksi massal `[data-bulk-action]` di `/admin/products` tetap tampil meskipun tidak ada baris dipilih (`hidden=false`).** Deklarasi `.button { display: inline-flex; }` menimpa aturan default UA `[hidden] { display: none; }`. | Tambahkan `[hidden] { display: none !important; }` di bagian dasar `resources/css/admin.css` agar seluruh tombol dan elemen flex/grid menghormati atribut HTML `hidden`. | `resources/css/admin.css` |
| AI-03 | P2 | **Fokus tidak kembali ke tombol pemicu saat `#admin-confirm-modal` ditutup di WebKit/Safari (`focus=false`).** `openAdminConfirm` hanya menyimpan `document.activeElement`, padahal WebKit tidak memindahkan fokus ke `<button>` saat diklik mouse sehingga `activeElement` tetap `<body>`. | Tambahkan opsi eksplisit `triggerEl` pada `openAdminConfirm()` (fallback ke `document.activeElement`), lalu kirim `triggerEl: actionBtn` dari `initAdminBulk` dan `triggerEl: event.submitter || form.querySelector('button[type="submit"]')` dari `bindInlineDeleteForms`. | `resources/js/admin.js` |

Test regresi unit untuk ketiga perbaikan ditambahkan di `tests/Frontend/admin-ui.test.mjs`.

---

## 3. Cakupan Pemeriksaan per Kelompok (`211` Check / Engine)

| Kelompok | Jumlah Check | Hal yang Diverifikasi | Status (3 Engine) |
| --- | ---: | --- | --- |
| `animation` | 20 | Header `.is-scrolled` saat scroll turun/naik & scroll-reveal `IntersectionObserver` selesai di `opacity: 1` / `transform: none` pada `/`, `/katalog`, `/brand`, `/cabang`, `/tentang`; hero carousel WAAPI (`next`, `prev`, double-click cepat) desktop `1280px` & mobile `390px`; badge `#cart-count` settle tanpa animasi menggantung; `pointer-events: none` pada `<dialog>` tertutup & `.toast`; `prefers-reduced-motion: reduce` pada hero WAAPI, `scroll-behavior`, & modal admin (`animationName === 'none'`). | **PASS (20/20)** |
| `interaction` | 21 | Mega-menu Kategori & Brand + mutual exclusion + pencarian merek `#brand-menu-query` + dropdown Cabang + search overlay + `Escape`; toggle bahasa ID ↔ EN desktop & mobile; drawer menu mobile `#mobile-nav-dialog` (buka, ekspansi submenu, ID ↔ EN, `Escape`); filter pills homepage; sort & reset `/katalog`; filter drawer mobile `/katalog`; detail produk (ukuran, kuantitas `+`/`-`, 3 tab `aria-selected`, dialog panduan ukuran + `Escape`); keranjang SSR (`+`, panduan ukuran, `-`, `Hapus` → CTA kosong `Mulai belanja`); tracking `Salin resi`; toggle password `/masuk` & `/daftar`; 8 tab `/akun` & lazy region init `#alamat`. | **PASS (21/21)** |
| `admin` | 6 | `<details>` `Lupa kata sandi?` (klik & `Enter`); bulk bar `/admin/products` (`[data-bulk-all]`, awal `hidden`, aktif saat dicentang, `hidden` kembali saat dilepas, modal `opacity: 1`, `Batal`, `Escape`, restorasi fokus termasuk WebKit, cancel `form[data-confirm]` tanpa mutasi DB); toggle tipe voucher `percent` ↔ `fixed` (`Rp`/`%`); estimasi live `/admin/inventory/1/adjust`; filter `/admin/orders`; toggle menu mobile admin `390px` & `syncMenu()` saat resize `390 ↔ 1200`. | **PASS (6/6)** |
| `storefront-desktop` | 32 | Dead-link & hitbox occlusion audit pada 16 route storefront desktop (`/`, `/katalog`, `/brand?brand=Nike`, `/produk/...`, `/keranjang`, `/checkout`, `/pesanan/{paid}?lacak=1`, `/kategori`, `/cabang`, `/tentang`, `/kontak`, `/pengaduan`, `/kegiatan`, `/panduan-ukuran`, `/masuk`, `/akun#alamat`). | **PASS (32/32)** |
| `storefront-mobile` | 6 | Dead-link & hitbox occlusion audit pada 3 route storefront mobile `390px` (`/`, `/katalog`, `/produk/...`). | **PASS (6/6)** |
| `admin-desktop` | 60 | Dead-link & hitbox occlusion audit pada 30 route panel admin (`/admin/login`, `/admin`, `/admin/products`, `/create`, `/1/edit`, `/categories`, `/brands`, `/inventory`, `/1/adjust`, `/orders`, `/{token}`, `/payments`, `/customers`, `/events`, `/editor`, `/complaints`, `/promotions`, `/create`, `/content`, `/reports`, `/settings`, `/integrations`, `/roles`, `/activity`, `/banners`, `/branches`, `/reviews`, `/members`, `/discount`, `/accessories`). | **PASS (60/60)** |
| `navigation` | 66 | Seluruh navigasi mengembalikan HTTP `200` yang diharapkan. | **PASS (66/66)** |

---

## 4. Hasil Lintas-Browser & Suite Regresi

### Sweep Animasi & Klikabilitas Baru (`tests/Browser/animation-interaction-sweep.mjs`, `SWEEP_ASSERT=1`)

| Engine | Checks | Passed | Findings | Console Errors | Page Errors | Dead Links | Hitbox Issues | Kontrol Di-scan |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Chromium | 211 | **211** | 0 | 0 | 0 | 0 | 0 | 3.781 |
| Firefox | 211 | **211** | 0 | 0 | 0 | 0 | 0 | 3.781 |
| WebKit | 211 | **211** | 0 | 0 | 0 | 0 | 0 | 3.781 |
| **Total** | **633** | **633** | **0** | **0** | **0** | **0** | **0** | **11.343** |

### Suite Regresi & Build Produksi

| Suite / Perintah | Hasil |
| --- | --- |
| `npm run build` (Vite production) | **PASS** (`4.08s`, `admin-CHCHJags.css` `20.45 kB` / gzip `5.00 kB`, `admin-yp9q7np0.js` `6.28 kB` / gzip `2.31 kB`) |
| `npm test` (`tests/Frontend/*.test.mjs`, +2 test baru di `admin-ui.test.mjs`) | **93 / 93 PASS** |
| `npm run build:vercel` | **PASS** |
| `npm run test:vercel` (`tests/Smoke/prerender-dist.mjs`) | **PASS (1 / 1)** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **PASS (1 / 1)** |
| `vendor/bin/phpunit` (PHP `8.4.15`, `planet_shoes_testing:33316`) | **107 / 107 PASS** (`542,496` assertions) |
| `tests/Browser/storefront-phase-five.mjs` (Chromium, 14 lebar `320–1920`) | **429 checks, 0 findings, 0 errors, 7 actions** |
| `tests/Browser/storefront-phase-five.mjs` (Firefox, 9 lebar) | **126 checks, 0 findings, 0 errors, 7 actions** |
| `tests/Browser/storefront-phase-five.mjs` (WebKit, 9 lebar) | **126 checks, 0 findings, 0 errors, 7 actions** |
| `tests/Browser/admin-sidebar.mjs` (Firefox) | **31 frames, 13 / 13 checks, `errors: []`** |
| `tests/Browser/admin-sidebar.mjs` (WebKit) | **31 frames, 13 / 13 checks, `errors: []`** |

> **Catatan `admin-sidebar.mjs` Chromium:** Pada environment Windows dengan klien `playwright` terbaru dan binary `chromium-1255`, `admin-sidebar.mjs` menyelesaikan seluruh 31 screenshot (termasuk `27.png` pada check terakhir), namun proses berhenti saat menutup zip di `context.tracing.stop()`. Suite tersebut tidak diubah agar tetap sesuai ruang lingkup; verifikasi penuh `exit 0` diperoleh pada Firefox & WebKit (`31 frames, 13/13 checks, errors: []`), dilengkapi sweep Chromium `211/211 PASS` dan Phase 5 Chromium `429 checks, 0 errors`.

---

## 5. Catatan Fitur yang Memang Nonaktif (Tanpa Backend)

Kontrol yang belum memiliki kontrak backend (wishlist/favorit, lampiran & tiket pengaduan penuh, aturan diskon & klaim hadiah aksesoris member, pendaftaran event publik) tetap ditampilkan secara jujur dalam kondisi nonaktif/terkunci tanpa simulasi sukses fiktif.
