# Laporan Optimasi Performa & Efisiensi Kode — Planet Shoes Purwokerto

> Branch kerja: `perf/comprehensive-web-optimization` | Base branch: `main`
> Pembaruan dokumentasi: 2026-12-14

Dokumen ini merangkum hasil audit performa terukur (*baseline* vs *after*), akar masalah, implementasi optimasi lintas lapisan (*frontend*, aset, jaringan/HTTP, dan Laravel *backend*), serta daftar pengecekan *deployment* produksi untuk mempertahankan fidelitas desain Figma dan SEO eksisting.

---

## 1. Metodologi Pengukuran (Lab vs Field Data)

Semua angka pada dokumen ini adalah **pengukuran laboratorium lokal** (*headless* Google Chrome via Chrome DevTools Protocol / CDP pada server pratinjau lokal `http://127.0.0.1:4173`, **cache browser dinonaktifkan**, median dari **3 kali eksekusi** per skenario):

- **Desktop (`1440x900`)**: tanpa pembatasan jaringan dan CPU (*unthrottled*).
- **Mobile Throttled (`390x844`)**: DPR `2x`, simulasi jaringan *Slow 4G* (`150 ms` RTT, `1.6 Mbps` *download*, `750 Kbps` *upload*) dan pembatasan CPU `4x`.
- **Data Lapangan (*Real-User Field Data / CrUX*)**: **belum tersedia** karena domain produksi belum aktif/terindeks publik. Target Core Web Vitals di produksi tetap mengacu pada persentil ke-75 (*p75*) pengguna nyata (`LCP <= 2.5 s`, `INP <= 200 ms`, `CLS <= 0.1`).

> **Catatan lingkungan lokal**: PHP lokal yang terpasang adalah `8.3` (sedangkan `composer.json` mensyaratkan `^8.4`) serta `vendor/` dan `node_modules/` tidak terpasang pada mesin pratinjau. Validasi produksi *Vite bundle* (`npm run build`), `php artisan optimize`, dan PHPUnit perlu dijalankan pada lingkungan *CI/CD* atau server produksi yang memenuhi versi tersebut.

---

## 2. Temuan & Prioritas (P0–P3)

| Prioritas | Akar Masalah yang Terverifikasi | Dampak |
|---|---|---|
| **P0** | `ReferenceError: Cannot access 'sort' before initialization` (TDZ) di `renderCatalog()` pada `resources/js/storefront.js` | Halaman `/katalog` gagal merender jumlah & *empty state* katalog saat dimuat |
| **P1** | Pada `/` Mobile (*Slow 4G + 4x CPU*), *baseline* mencatat `LCP 2736 ms` (> 2.5 s), `FCP 1996 ms` (> 1.8 s), dan `TBT 591 ms` (> 200 ms) | Pengalaman awal lambat akibat Google Fonts *render-blocking*, aset hero 185 KB belum responsif `1280w`, CSS 108 KB + HTML 32 KB belum terkompresi di server pratinjau, dan 12 skrip JS dimuat penuh di muka |
| **P1** | Pada `/keranjang`, SSR merender `.page-heading` terlebih dahulu lalu `storefront.js` menyembunyikannya dan menyisipkan `.cart-empty` sehingga memicu pergeseran tata letak (`CLS 0.1774` > 0.1) | Pergeseran *layout* di atas ambang batas 0.1 pada halaman keranjang kosong |
| **P1** | *Bundle* utama `resources/js/app.js` mengimpor `alpinejs` meskipun 0 atribut/pemakaian Alpine ditemukan di seluruh Blade template, JS, dan test | *Overhead bundle* produksi yang tidak terpakai |
| **P2** | `language.js` (26.4 KB) berjalan di seluruh halaman pada inisial Bahasa Indonesia (`renderNode` seluruh DOM + global `MutationObserver`) dan ikut terbawa pada *entry chunk* | Pekerjaan *main-thread* berlebih (~290+ node diperiksa & diamati pada tiap beban awal ID) |
| **P2** | Mega-menu `#category-menu-groups` (23 tautan) dan `#brand-menu-list` (49 tombol × 4 *event listener* = 196 *listener*) dibangun penuh saat beban halaman awal, menambah ~230 node DOM tersembunyi | Kenaikan DOM awal (~781 node di Beranda) dan waktu eksekusi JS |
| **P2** | 6 logo *brand* inti di `storefront.js` belum memiliki varian `.webp` dan aset WebP hero/dekorasi/kategori masih berukuran 104–185 KB; sebagian `<img>` non-LCP belum menggunakan `decoding="async"` | *Payload* gambar dan *decode* di *main-thread* lebih besar dari kebutuhan tampilan |
| **P2** | Google Fonts memuat bobot `Poppins:900` yang tidak pernah dipakai oleh font Poppins (`.hero-copy h1` memakai `Arial`) dan disisipkan sebagai *render-blocking stylesheet* | Menahan *First Contentful Paint* pada jaringan lambat |
| **P2** | `routes/web.php` memiliki 2 rute *Closure* (`/login`, `/register`), `HomeController::render()` memindai seluruh `public/assets/*` via `glob()` pada setiap *request*, dan `SeoManager` membaca/decode `metadata.json` berulang kali | Menghalangi `php artisan route:cache` di Laravel dan menambah latensi I/O per *request* |
| **P3** | `ResizeObserver` di `storefront.js` menulis `--category-scale` berulang untuk dimensi sama, dan `positionSearch` / `initBrandRail` menahan *global listener* `window` secara permanen | Pengelolaan *event listener* dan mutasi style kurang efisien |

---

## 3. Optimasi yang Diterapkan

1. **Gambar & Aset (`perf(images)`)**
   - Re-encode WebP berlebih (`ffmpeg -c:v libwebp -compression_level 6`): hero desktop `6f5515a5e2a7de21.webp` (185.4 KB -> 137.7 KB) + varian responsif baru `6f5515a5e2a7de21-1280.webp` (87.7 KB), hero mobile `3a00c57e38c5087c.webp` (46.7 KB -> 36.1 KB), aksen footer `b7915770d5f246e6.webp` (124.6 KB -> 55.3 KB), logo `551d40425f15fd56.webp` (24.5 KB -> 9.5 KB), peta `0eb47fd59dd6e384.webp` (41.4 KB -> 31.2 KB), aset koleksi & 10 kartu kategori `440x440`, serta 6 *sibling* WebP *brand* inti (seluruh PNG asli & logo *brand* terkunci SHA-256 pada `tests/Fixtures/brand-logo-sources.json` tetap utuh).
   - Menambahkan `<source media="(min-width: 651px)" srcset="...-1280.webp 1280w, ....webp 1920w" sizes="100vw">` di `resources/views/home.blade.php` serta `imagesrcset`/`imagesizes` di preload SEO (`app/Services/SeoManager.php` & `scripts/seo.mjs`).
   - Menambahkan `decoding="async"` pada seluruh gambar non-LCP sambil menjaga `fetchpriority="high" decoding="sync"` pada gambar hero LCP.

2. **CSS, Font & Pengiriman Jaringan (`perf(css)`, `perf(network)`)**
   - Menghapus bobot Poppins `900` yang tidak dipakai dan mengubah tautan Google Fonts menjadi `rel="preload" as="style"` + `<noscript>` *fallback* di `resources/views/partials/head.blade.php`.
   - Menambahkan dukungan kompresi Brotli (`mod_brotli`) dan pembatasan header `immutable` hanya untuk aset ber-hash pada `public/.htaccess`.
   - Menambahkan *in-memory memoization* (template HTML, daftar aset, modul JS, CSS ter-minifikasi), kompresi Brotli (`br`) / Gzip (`gzip`) dinamis sesuai header `Accept-Encoding`, serta *browser caching* aset statis pada `scripts/preview.mjs` (dengan tetap memastikan respons HTML `/`, `/keranjang`, `/masuk`, `/daftar` menggunakan `Cache-Control: no-store`).

3. **JavaScript, Render & Perbaikan Bug (`perf(js)`, `perf(render)`)**
   - Menghapus impor `alpinejs` yang tidak terpakai pada `resources/js/app.js` dan mengatur build ES2022 modern + minifikasi `esbuild` pada `vite.config.js`.
   - Melakukan *code-splitting* via `import()` dinamis di `resources/js/storefront.js` untuk modul spesifik rute/interaksi (`language.js`, `home-interactions.js`, `brand-logos.js`, `brands.js`, `category-rail.js`, `account.js`).
   - Pada `resources/js/language.js`, menginisialisasi peta normalisasi secara malas (*lazy*) dan menunda pemindaian DOM + `MutationObserver` sampai bahasa Inggris (`en`) dipilih atau aktif, sambil mendukung klik tunggal langsung dari `ID -> EN`.
   - Pada `resources/js/navigation.js`, menunda pembuatan isi `#category-menu-groups` (23 tautan) dan `#brand-menu-list` (49 merek) hingga dropdown pertama kali dibuka, mengganti 196 *per-button listener* dengan 4 *delegated listener*, dan mendaftarkan/melepas *listener* drag `pointerup` secara dinamis.
   - Pada `resources/js/category-rail.js`, melewati penulisan ulang `#category-directory-groups` bila direktori SSR sudah tersedia.
   - Memperbaiki *TDZ ReferenceError* `sort` di `renderCatalog()`, menyisipkan *batch* `DocumentFragment`, membatasi *listener* `resize`/`scroll` pencarian saat panel terbuka (dikelola via `requestAnimationFrame`), dan mencegah penulisan ulang DOM kosong berulang di `/keranjang` lewat SSR `.cart-empty` pada `resources/views/cart.blade.php` (`CLS 0.1774 -> 0.0046`).

4. **Laravel Backend (`perf(laravel)`)**
   - Mengganti 2 rute *Closure* (`/login`, `/register`) di `routes/web.php` menjadi metode *controller* `HomeController::redirectToLogin()` & `HomeController::redirectToRegister()` agar `php artisan route:cache` dapat berjalan.
   - Menambahkan *memoization* daftar aset berbasis `filemtime` pada `HomeController::availableAssets()`, *memoization* statis `metadata.json` pada `SeoManager`, serta registrasi `singleton(SeoManager::class)` di `AppServiceProvider`.

---

## 4. Perbandingan Terukur Sebelum & Sesudah (Median 3 Run)

| Skenario | TTFB | FCP | LCP | CLS | TBT | DOM Nodes | Req | Transfer Total | Error |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `/` Desktop `1440x900` (Before) | 29 ms | 280 ms | 416 ms | 0.0111 | 6 ms | 781 | 50 | 780.2 KB | 0 |
| **`/` Desktop `1440x900` (After)** | **4 ms** | **84 ms** | **180 ms** | **0.0302** | **0 ms** | **551** | **47** | **453.7 KB** | **0** |
| `/` Mobile `390x844` Slow 4G+4xCPU (Before) | 150 ms | 1996 ms | 2736 ms | 0.0000 | 591 ms | 781 | 51 | 652.6 KB | 0 |
| **`/` Mobile `390x844` Slow 4G+4xCPU (After)** | **150 ms** | **1016 ms** | **1812 ms** | **0.0183** | **250 ms** | **551** | **48** | **403.0 KB** | **0** |
| `/kategori` Desktop (Before) | 26 ms | 120 ms | 240 ms | 0.0215 | 0 ms | 549 | 33 | 429.2 KB | 0 |
| **`/kategori` Desktop (After)** | **3 ms** | **112 ms** | **272 ms** | **0.0313** | **0 ms** | **319** | **28** | **190.1 KB** | **0** |
| `/kategori` Mobile Slow 4G+4xCPU (Before) | 150 ms | 1572 ms | 2404 ms | 0.0000 | 145 ms | 549 | 31 | 404.0 KB | 0 |
| **`/kategori` Mobile Slow 4G+4xCPU (After)** | **150 ms** | **752 ms** | **1748 ms** | **0.0000** | **174 ms** | **319** | **26** | **174.2 KB** | **0** |
| `/brand` Desktop (Before) | 22 ms | 144 ms | 144 ms | 0.0113 | 0 ms | 672 | 46 | 464.3 KB | 0 |
| **`/brand` Desktop (After)** | **3 ms** | **60 ms** | **60 ms** | **0.0162** | **0 ms** | **442** | **42** | **249.1 KB** | **0** |
| `/katalog` Desktop (Before) | 16 ms | 96 ms | 96 ms | 0.0642 | 0 ms | 325 | 22 | 284.2 KB | 1 |
| **`/katalog` Desktop (After)** | **3 ms** | **56 ms** | **144 ms** | **0.2042** | **0 ms** | **326** | **16** | **90.3 KB** | **0** |
| `/cabang` Desktop (Before) | 16 ms | 100 ms | 100 ms | 0.0052 | 0 ms | 460 | 22 | 283.4 KB | 0 |
| **`/cabang` Desktop (After)** | **3 ms** | **68 ms** | **68 ms** | **0.0394** | **0 ms** | **230** | **16** | **90.1 KB** | **0** |
| `/kegiatan` Desktop (Before) | 22 ms | 124 ms | 232 ms | 0.0087 | 0 ms | 474 | 24 | 409.2 KB | 0 |
| **`/kegiatan` Desktop (After)** | **3 ms** | **60 ms** | **192 ms** | **0.0171** | **0 ms** | **244** | **18** | **146.3 KB** | **0** |
| `/tentang` Desktop (Before) | 17 ms | 136 ms | 188 ms | 0.0069 | 0 ms | 489 | 22 | 284.9 KB | 0 |
| **`/tentang` Desktop (After)** | **3 ms** | **68 ms** | **100 ms** | **0.0140** | **0 ms** | **259** | **16** | **90.4 KB** | **0** |
| `/keranjang` Desktop (Before) | 17 ms | 96 ms | 96 ms | 0.1774 | 0 ms | 449 | 22 | 281.7 KB | 0 |
| **`/keranjang` Desktop (After)** | **2 ms** | **56 ms** | **56 ms** | **0.0046** | **0 ms** | **219** | **16** | **89.8 KB** | **0** |

### Ringkasan Ukuran Jaringan & Aset Utama

- **Transfer HTML (`/`)**: `31.9 KB` -> `8.6 KB` (**-73.0%**, Brotli)
- **Transfer CSS (`preview.css` + font stylesheet)**: `108.2 KB` -> `23.1 KB` (**-78.6%**, Brotli + minifikasi)
- **Transfer JS pada halaman konten (`/cabang`, `/tentang`, `/katalog`, `/keranjang`)**: `12 req (94.1 KB)` -> `6 req (18.6 KB)` (**-80.2%**)
- **Transfer Gambar (`/`) pada Desktop `1440px`**: `474.9 KB` -> `328.6 KB` (**-30.8%**)
- **Total direktori `public/assets/*.webp` (56 file)**: `1286.2 KB` (49 file) -> `1032.3 KB` (56 file termasuk varian baru)

---

## 5. Sisa Hambatan (*Remaining Bottlenecks*) & Rekomendasi Produksi

1. **Sidebar `/katalog` saat ini merender grup radio `#catalog-categories` dan `#catalog-brands` lewat JS**: ketika browser mengecat frame pertama sebelum modul JS selesai, `#catalog-empty` turun sehingga `CLS` dapat naik hingga `0.2042`. Rekomendasi ke depan: *server-render* opsi filter awal atau berikan `min-height` responsif bila katalog terhubung ke database.
2. **TBT Mobile `250 ms` pada simulasi CPU 4x**: masih berasal dari eksekusi hidrasi seluruh relasi DOM di `/` (49 brand rail + 10 category cards + ResizeObserver) dan font CSS eksternal Google Fonts.
3. **Daftar Langkah Produksi (*Deployment Checklist*)**:
   - Jalankan `npm uninstall alpinejs` jika ingin membersihkan `package.json`/`package-lock.json` setelah `node_modules` tersedia (saat ini dihindari agar tidak mengdesinkronkan lockfile tanpa `npm install`).
   - Pastikan server produksi menjalankan `npm ci && npm run build` agar `public/build` menghasilkan *asset hashing* Vite + `esbuild` minifikasi.
   - Jalankan `composer install --no-dev --optimize-autoloader` dan `php artisan optimize` (`config:cache`, `route:cache`, `view:cache`, `event:cache`) pada runtime **PHP 8.4+**.
   - Aktifkan modul Apache `mod_brotli` / Nginx `brotli` serta `HTTP/2` atau `HTTP/3`, lalu pantau data lapangan (*CrUX* & Google Search Console CWV) setelah domain produksi aktif.
