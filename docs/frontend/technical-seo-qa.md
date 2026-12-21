# Technical SEO QA — Planet Shoes

Domain produksi resmi yang dikonfirmasi: `https://planetshoes.id`.

## Cakupan dan perubahan

Base: `2676cf5` (`origin/main`, saat branch dibuat). Implementasi menggunakan Laravel dan data katalog yang telah disediakan tim. Tidak ada migrasi, aturan checkout, pembayaran, inventaris, otorisasi atau database produksi yang diubah.

| Area | Temuan awal | Implementasi |
|---|---|---|
| Canonical dan indexing | Canonical dapat menggunakan HTTP atau domain preview, flag indexing dapat mengalahkan lingkungan aplikasi. | Origin HTTPS resmi, host request harus sama dengan canonical, lingkungan production, dan indexing gate. Preview Vercel/Netlify serta preview lokal memakai `noindex, nofollow`. |
| Sitemap | Daftar statis kategori/brand tidak mencerminkan katalog aktual dan tidak memuat produk maupun event publik. | XML memakai nama kategori/brand yang punya produk publik, slug `Product::public()` dan `Event::public()`. URL unik; halaman privat, filter pencarian, draft, arsip dan event konsep dikeluarkan. Endpoint stateless tanpa cookie sesi. |
| Metadata | Produk belum mengirim foto, harga, dan stok ke schema meski helper tersedia; metadata judul produk dapat berubah setelah JS berjalan. | Title dan deskripsi dari metadata produk yang tersedia (fallback konten), canonical slug, Open Graph produk, `Product`, `Offer` IDR dengan ketersediaan varian pada harga yang ditampilkan, dan `BreadcrumbList`. Judul server dipertahankan pada render awal. |
| Crawler dan aksesibilitas | Isi utama katalog dan produk baru tersedia setelah bundel JavaScript berjalan. | HTML awal memuat tautan produk, gambar, informasi dan harga dari database; JS menggunakan komponen interaksi yang sama. Breadcrumb produk dirender server. Drawer filter tetap berfungsi setelah penyesuaian layout mobile. |
| Ekosistem lokal | Informasi alamat detail dan jam buka belum dikonfirmasi pemilik. | Identitas kedua cabang di JSON-LD menggunakan data yang sudah ada; override cabang yang terverifikasi tetap dapat diisi melalui konfigurasi. Tidak menambahkan rating, alamat, jam atau kontak yang belum diverifikasi. |
| Performa | Hero sudah memakai WebP responsif; gambar utama PDP memakai lazy loading. | Gambar utama produk diprioritaskan, HTML awal dan gambar WebP hero tersedia lebih awal, responsif awal mengikuti layout yang sudah disetujui; filter katalog tidak mengambil ruang sebelum dipindah ke drawer. |

## Lingkungan dan metode QA

- Apache/Laravel production live belum diuji. Laravel lokal PHP 8.4.15 diuji dengan aplikasi asli, `APP_ENV=production` dan request host `planetshoes.id` yang disimulasikan melalui HTTP loopback. Request localhost tetap `noindex`.
- MySQL 8.4.3 pada `127.0.0.1:33316`, direktori data isolated QA. Database `planet_shoes_testing` untuk PHPUnit dan `planet_shoes_browser_qa` untuk browser. Migrasi yang sudah ada dijalankan pada schema browser QA. Mailer array dan pengiriman mock. Browser hanya menguji keranjang sesi, tanpa transaksi eksternal.
- 9 produk aktif dalam fixture QA, 2 memiliki rekaman gambar aktif. Gambar kosong pada produk fixture lainnya berasal dari ketidaklengkapan data fixture; tidak dibuatkan foto atau data produk palsu.
- `npm test` baseline 87 lulus; `npm run build` baseline berhasil. Pengukuran Lighthouse baseline sebelum perubahan tidak tersedia karena runtime PHP 8.4 belum tersedia saat audit awal. Perbandingan CLS yang dicatat berasal dari iterasi implementasi, bukan baseline produksi.

## Hasil pengujian

| Pemeriksaan | Hasil |
|---|---|
| Frontend unit/regression (`npm test`) | 88 lulus |
| Laravel feature suite (`phpunit`) | 105 lulus, 542.473 assertions pada database pengujian terisolasi |
| SEO feature (`phpunit --filter SeoTest`) | 5 lulus, 70 assertions |
| Production build (`npm run build`) | Lulus |
| Prerender Vercel dan smoke (`npm run build:vercel`, `npm run test:vercel`, `npm run test:smoke`) | Lulus |
| Pint (file PHP yang berubah) | Lulus |
| Crawl sitemap simulated official host | 33 URL (9 halaman utama, 7 kategori, 7 brand, 9 produk, 1 event), HTTP 200, canonical sesuai URL, robots index; juga cek utilitas privat, 404, dan preview noindex |
| Browser | Chromium, Firefox, WebKit: 10 lebar 320/360/390/430/768/1024/1200/1280/1440/1920; homepage, katalog, detail produk, cabang. 120 pemeriksaan halaman responsif + 6 pemeriksaan interaksi. Pointer ke produk, varian, tambah keranjang, reload, dan drawer filter mobile. |
| Browser targeted regression | 33 pemeriksaan tambahan pada 390/1200 px di ketiga engine; title server dipertahankan setelah JS, UTM tetap ada saat sorting, dan cart persisten. |

Browser QA dapat dijalankan ulang dengan `tests/Browser/technical-seo.mjs`; gunakan `STOREFRONT_QA_URL`, `STOREFRONT_QA_PRODUCT`, `STOREFRONT_QA_OUTPUT` dan opsional `STOREFRONT_QA_ENGINES`, `STOREFRONT_QA_WIDTHS`, serta path executable browser. Server fixture harus lokal dan mengaktifkan SEO hanya untuk host resmi yang disimulasikan. Script menghasilkan JSON hasil dan screenshot untuk 390/1200 px. Tidak menulis data bisnis.

Bukti yang dihasilkan dari QA lokal:

- [Hasil crawl dan browser lengkap (JSON)](technical-seo-qa/browser-results.json)
- [Pengujian targeted title, attribution, filter, dan cart (JSON)](technical-seo-qa/browser-targeted-results.json)
- [Homepage mobile 390 px](technical-seo-qa/mobile-home.png)
- [Detail produk desktop 1200 px](technical-seo-qa/desktop-product.png)

### Core Web Vitals — pengukuran lab browser

Berikut sampel Chromium dengan aset produksi lokal dan database QA. LCP dan akumulasi layout shift sebelum interaksi diambil dari `PerformanceObserver`; angka bersifat lab tanpa throttling, bukan CrUX field data atau INP. Sampel CLS untuk katalog 390 px sempat 0,33 pada iterasi awal, serta PDP 390 px sempat 0,77 pada iterasi setelah perubahan SSR. Setelah filter mobile, breadcrumb dan geometri gallery disesuaikan, sampel terakhir turun menjadi 0 untuk keduanya.

| Halaman | LCP 390 px | CLS 390 px | LCP 1200 px | CLS 1200 px |
|---|---:|---:|---:|---:|
| Beranda | 836 ms | 0,02 | 904 ms | 0 |
| Katalog | 868 ms | 0 | 900 ms | 0 |
| Detail produk | 804 ms | 0 | 860 ms | 0 |
| Cabang | 608 ms | 0 | 644 ms | 0 |

### Lighthouse mobile — simulasi throttling

Lighthouse 13.9.1 menggunakan Chromium dari Microsoft Edge pada server Laravel loopback, kategori Performance. Skor ini merupakan pengukuran simulasi mobile yang terpisah dari tabel browser di atas. LCP masih melampaui target Google 2,5 detik pada ketiga halaman. CLS 0 dalam ketiga run.

| Halaman | Performance | LCP | CLS | TBT |
|---|---:|---:|---:|---:|
| Beranda | 88 | 3,587 s | 0 | 106 ms |
| Katalog | 88 | 3,542 s | 0 | 177 ms |
| Detail produk | 74 | 10,977 s | 0 | 125 ms |

[Bukti ringkasan laporan Lighthouse (JSON)](technical-seo-qa/lighthouse-summary.json). Audit penemuan gambar LCP detail produk lulus untuk initial document, `fetchpriority=high` dan eager loading. Gambar PNG fixture 1.762.003 byte mendominasi transfer dengan potensi penghematan estimasi 1.734.684 byte melalui format modern/kompresi. CSS produksi 214,64 kB sebelum kompresi (38,45 kB gzip menurut Vite), server loopback mengambil waktu respons sekitar 600 ms dan tidak menggunakan konfigurasi cache/kompresi Apache production. Optimasi media upload WebP/AVIF/responsive derivatives perlu dikoordinasikan dengan pemilik backend/storage tanpa mengubah atau menimpa foto yang sudah tersimpan. Ulangi Lighthouse dan PageSpeed Insights pada hosting resmi setelah aktivasi, termasuk header cache/kompresi yang tersedia di `public/.htaccess`. Tidak ada skor field INP yang dapat diverifikasi saat ini.

## Aktivasi produksi dan Google

| Prioritas | Status | Tindak lanjut |
|---|---|---|
| P0 — DNS/HTTPS/hosting | BLOCKED | Pemeriksaan HTTPS domain dari jaringan ini gagal pada handshake TLS; query DNS publik Google untuk A dan NS mengembalikan Status 2 (SERVFAIL) tanpa answer. Verifikasi DNS authoritative, konfigurasi hosting Laravel, dan sertifikat serta redirect HTTP/www. |
| P0 — Search Console | BLOCKED | Pemilik domain verifikasi Domain property `planetshoes.id` melalui DNS TXT atau URL-prefix melalui meta token. Setelah situs live, aktifkan indexing (`SEO_INDEXABLE=true`) dan submit `https://planetshoes.id/sitemap.xml`. Cek URL Inspection untuk homepage, kategori, brand dan produk. |
| P1 — Google Business Profile | BLOCKED | Pemilik profil cabang Purwokerto dan Purbalingga memasukkan domain resmi dan memverifikasi NAP (nama, alamat, telepon), jam buka serta pin Maps. Gunakan data aktual dan jangan membuat profil duplikat. |
| P1 — Rich Results / Merchant Center | BLOCKED | Validasi URL live dan schema menggunakan Rich Results Test. Produk tanpa foto atau harga aktif, serta cabang dengan alamat tidak lengkap, belum memenuhi semua prasyarat rich results. Konfirmasi kebijakan toko dan feed sebelum Merchant Center. |
| P1 — Analytics dan CWV field | BLOCKED | Konfigurasi GA4 yang sah bila disetujui. GSC/CrUX field data baru dapat dipantau setelah URL live memiliki data cukup; ukur LCP, INP, CLS persentil 75. |

Referensi: [Google Search Essentials](https://developers.google.com/search/docs/essentials), [SEO e-commerce](https://developers.google.com/search/docs/specialty/ecommerce/), [struktur URL e-commerce](https://developers.google.com/search/docs/specialty/ecommerce/designing-a-url-structure-for-ecommerce-sites), [Product structured data](https://developers.google.com/search/docs/appearance/structured-data/product), [Core Web Vitals](https://developers.google.com/search/docs/appearance/core-web-vitals), [blok indexing melalui noindex](https://developers.google.com/search/docs/crawling-indexing/block-indexing).

## Verdict

CONDITIONAL PASS untuk kesiapan fungsi technical SEO lokal. Performa LCP mobile Lighthouse masih perlu optimasi media dan verifikasi hosting nyata. Aktivasi serta verifikasi produksi membutuhkan akses domain/hosting dan akun Google yang sah. Peringkat Google akan ditentukan oleh data setelah rilis.
