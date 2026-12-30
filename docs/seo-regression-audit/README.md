# Planet Shoes | Audit SEO Phase 1

Audit lokal 30 Desember 2026 WIB. Base main di 9e3a7516488b265ae49b1832acd3475ad5d9b116 dan branch fix/seo-regression-audit. Phase 2 berstatus Pending Domain Normalization.

Sitemap dan canonical produk Purbalingga sebelumnya mengarah ke URL yang menjawab 404 tanpa sesi. URL produk, koleksi, sitemap, canonical, Open Graph, JSON-LD, dan tautan kartu kini memakai konteks cabang yang konsisten. Pengujian After mengonfirmasi 59 URL sitemap valid serta Lighthouse SEO 100 pada 61 URL publik di masing-masing profil mobile dan desktop.

- [Temuan sebelum implementasi, prioritas dan root cause](baseline.md)
- [Inventaris URL, metadata, status HTTP dan indexability](evidence/routes.csv)
- [Lighthouse Before dan After per URL, termasuk percobaan awal](evidence/lighthouse.csv)
- [LCP, CLS, TBT, accessibility dan best practices pada tujuh sampel](evidence/lab-samples.csv)
- [Validasi teknis, image SEO dan structured data](evidence/validation.json)
- [Sitemap Before](evidence/before-sitemap.xml) dan [Sitemap After](evidence/after-sitemap.xml)
- [Keyword mapping, NAP, reputasi domain, production checklist dan monitoring hari 7–90](recovery.md)

## Hasil terukur

| Pemeriksaan | Before | After |
| --- | ---: | ---: |
| URL sitemap HTTP 200, indexable, canonical sama | 56/57 | 59/59 |
| URL fixture diperiksa melalui HTTP | 105 | 103 |
| Tautan internal unik pada template yang dicrawl | 188 | 190 |
| Tujuan tautan internal menghasilkan HTTP 4xx/5xx | 2 | 0 |
| Duplikat title dan description pada halaman sitemap HTTP 200 | 0 / 0 | 0 / 0 |
| Halaman sitemap HTTP 200 dengan satu main dan satu H1 | 56/56 | 59/59 |
| Gambar dan kandidat responsive lokal diperiksa melalui HTTP HEAD | 57/57 HTTP 200 | 57/57 HTTP 200 |
| Tag img halaman sitemap HTTP 200 dengan alt dan dimensi | 1.312/1.312 | 1.382/1.382 |
| Pemeriksaan sintaks dan kontrak JSON-LD lokal | 56 halaman, 0 error kontrak | 59 halaman, 0 error kontrak |
| Lighthouse SEO mobile 100, hasil akhir | 59/59 | 61/61 |
| Lighthouse SEO desktop 100, hasil akhir | 59/59 | 61/61 |

Fixture loopback memakai dua cabang, 23 produk publik, satu acara terpublikasi, dan satu foto uji. Lighthouse 13.9.1 memakai Chrome, profil mobile bawaan dan preset desktop. Matriks mencakup sitemap dan dua URL paginasi. Before juga mengukur PDP Purbalingga dengan parameter cabang. URL produk tanpa parameter yang merespons 404 dicatat terpisah pada crawl.

Sebagian pengukuran awal Before mendapat skor 92 ketika fetch robots.txt Lighthouse gagal, sementara HTTP langsung mengembalikan aturan robots yang valid. Pada pengukuran awal After, Chrome yang dipakai ulang membawa cookie cabang Purbalingga ke navigasi berikutnya. Retest menghapus cookie sebelum setiap navigasi. CSV mempertahankan hasil percobaan awal. Lighthouse dapat memberi 100 pada suatu PDP walaupun canonical mengarah ke URL yang menjawab 404, jadi skor dan validasi HTTP perlu dibaca bersama.

## Perbaikan

| Temuan | Perubahan |
| --- | --- |
| SEO-01 dan SEO-02 | app/Services/SeoManager.php menyaring produk cabang nonaktif, menyelaraskan URL sitemap, canonical, breadcrumb, ItemList dan Offer, serta menentukan ketersediaan kategori dan merek berdasarkan cabang. Cabang sekunder memakai parameter cabang eksplisit. app/Http/Controllers/Storefront/HomeController.php menyediakan URL itu untuk storefront dengan aturan pemilihan cabang dan inventaris yang sama. |
| SEO-03 | app/Http/Middleware/RedirectWwwToApex.php dan bootstrap/app.php menerapkan 301 untuk GET/HEAD alias www yang sesuai konfigurasi production dengan path dan query asli. |
| SEO-04 | resources/views/home.blade.php memakai nama kategori kanonis. resources/views/partials/catalog-initial.blade.php, resources/js/catalog.js, resources/js/components/product/ProductCard.js dan resources/js/storefront.js mempertahankan query cabang pada tautan PDP dan alur beli. |
| SEO-05 | app/Http/Middleware/PreventUnintendedIndexing.php mengecualikan endpoint ulasan JSON, chatbot dan utilitas pemilih cabang dari indeks. |
| SEO-06 | resources/js/brands.js menjaga judul dari server ketika canonical tersedia. Deskripsi halaman katalog berpaginasi juga mencantumkan nomor halaman. |
| SEO-07 | Sitemap menerbitkan image:loc dan menghapus image:title yang sudah dihentikan Google. Alt HTML dan metadata foto database tetap digunakan. |
| Regresi | tests/Feature/SeoTest.php mencakup isolasi cabang, redirect dan JSON noindex. tests/Frontend/frontend-experience.test.mjs memverifikasi tautan kategori. tests/Browser/technical-seo.mjs mencocokkan canonical query dan mengikuti alur keranjang yang berjalan. |

## Technical SEO

- HTML awal menyajikan heading, daftar dan tautan PDP tanpa JavaScript. Paginasi bersih halaman 2 memakai self-canonical, tautan navigasi dan deskripsi tersendiri. Pencarian, sort aktif, ukuran/warna/harga, filter gabungan, page=1 duplikat, kategori kosong dan nomor di luar batas diuji. Nomor di luar batas tetap memberi 200 dengan noindex sesuai kontrak katalog saat ini.
- Rute auth, admin, akun, checkout, order, review JSON dan chatbot diperiksa melalui HTTP. robots.txt dan X-Robots-Tag untuk preview/localhost diuji dengan Host lokal. Sitemap Laravel bersifat stateless. Direktori admin juga memakai autentikasi dan middleware, dengan aturan robots terpisah untuk halaman login.
- URL yang tidak dikenal atau tidak terpublikasi merespons 404 pada sampel produk, acara, sertifikat dan rute umum. Tautan internal dan tujuan redirect masing-masing ada di bukti crawl. Redirect www di aplikasi mengarah langsung ke HTTPS apex. Infrastruktur redirect production masuk Phase 2.
- HTML awal untuk browser dan User-Agent Googlebot sintetis memiliki status, judul, canonical dan tautan yang sama pada enam sampel. Live URL Test Googlebot dan Google-selected canonical masuk checklist production.
- Bahasa Indonesia dan Inggris berbagi URL melalui pilihan bahasa di browser. HTML awal berbahasa Indonesia. Hreflang memerlukan URL persisten terpisah, yang belum tersedia.
- Open Graph dan metadata berbagi tersedia pada semua 59 URL sitemap After. Canonical, OG URL, dan URL di Product/Offer dibandingkan untuk PDP cabang.

## Gambar, structured data, dan CWV

- Inventaris mencatat 300 gambar statis. Ada 84 PNG dan berkas PNG terbesar berukuran sekitar 4,31 MB. Nama aset historis sebagian berupa hash. Hero beranda menggunakan picture dengan kandidat WebP responsif dan fetch priority tinggi. Ukuran inventaris sumber berbeda dari byte yang benar-benar dikirim ke browser. Tidak ada kompresi ulang atau perubahan aset desain atau produk dalam patch ini.
- Foto JPEG fixture menampilkan alt deskriptif dari database dan prioritas tinggi di PDP. Letaknya di luar prefix upload produk, sehingga crawl menggunakan jalur original fallback. Perilaku WebP upload di prefix products/ dibuktikan oleh ProductImageDeliveryTest dalam suite PHP. Daftar media database production masih Blocked.
- Validasi lokal memeriksa JSON-LD, properti Organization, SportingGoodsStore, BreadcrumbList, Product/ProductGroup dan Offer, termasuk URL kanonis, harga, mata uang dan stok. Tes PHP memverifikasi Review yang disetujui serta pengecualian ulasan menunggu moderasi.
- Rich Results Test URL production masih Pending. Beberapa Offer menyertakan shippingDetails negara tujuan tanpa biaya atau waktu tiba yang terverifikasi. Jam bisnis memakai openingHours dan belum memiliki openingHoursSpecification Google. Keduanya tercatat sebagai celah enhancement opsional untuk dikonfirmasi dari data yang berwenang.
- Pada After, LCP mobile tujuh sampel berada pada 2,22–4,14 detik. CLS seluruh sampel After di bawah 0,02. TBT merupakan pengukuran lab. INP dan data CWV lapangan berstatus Not Tested karena belum ada CrUX/Search Console yang dapat diakses. Perbedaan OPcache dan kontensi proses antara Before dan After membatasi atribusi perubahan performance.

## Tes regresi dan screenshot

- PHPUnit After lulus 596 tes dan 545.257 asersi. Baseline pertama memakai APP_URL localhost dan satu tes allowlist tautan email gagal. After memakai APP_URL produksi untuk format tautan saja, dengan database terisolasi dan mailer lokal.
- Frontend lulus 222 tes. Vite build, build prerender, preview smoke test dan prerender smoke test lulus. Pint melaporkan drift format yang juga ada pada baseline. Format ulang file lama tidak dimasukkan.
- Suite teknis Playwright lulus 59 URL sitemap dan 69 pemeriksaan pada Chromium, Firefox, dan WebKit di lebar 320, 390, 768, 1.200 dan 1.440 px. Pengujian WebKit menunggu pemilih cabang siap sebelum reload setelah reproduksi pembatalan modul pada baseline dan After. [Hasil browser](evidence/browser-results.json) dan [hasil sesi terautentikasi](evidence/private-browser-summary.json).
- Playwright menghasilkan 16 screenshot Before dan 16 After pada 390 px dan 1.350 px. Sampel mencatat nol exception halaman dan nol gambar rusak pada elemen yang diperiksa. QA sesi browser memeriksa login pelanggan, alamat, modal keranjang, checkout berisi produk dan dashboard admin, termasuk noindex setelah login.
- Beranda mobile [Before](evidence/before-mobile-home.png) dan [After](evidence/after-mobile-home.png).
- PDP Purbalingga desktop dengan parameter cabang [Before](evidence/before-desktop-purbalingga-pdp.png) dan [After](evidence/after-desktop-purbalingga-pdp.png).

Rujukan primer [robots meta](https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag), [paginasi](https://developers.google.com/search/docs/specialty/ecommerce/pagination-and-incremental-page-loading), [JavaScript SEO](https://developers.google.com/search/docs/crawling-indexing/javascript/javascript-seo-basics), [image sitemap](https://developers.google.com/search/docs/crawling-indexing/sitemaps/image-sitemaps), [merchant listings](https://developers.google.com/search/docs/appearance/structured-data/merchant-listing), [LocalBusiness](https://developers.google.com/search/docs/appearance/structured-data/local-business), dan [CWV](https://developers.google.com/search/docs/appearance/core-web-vitals).
