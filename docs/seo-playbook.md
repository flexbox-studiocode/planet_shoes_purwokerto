# Planet Shoes Purwokerto — SEO Playbook, Keyword Strategy & Growth Roadmap

Dokumen ini mendokumentasikan arsitektur SEO teknis, hasil riset kata kunci & kompetitor lokal Banyumas/Purwokerto, panduan aktivasi ekosistem Google saat rilis production, serta roadmap monitoring 30/60/90 hari.

---

## 1. Keyword Research & Keyword-to-Page Mapping (Anti-Cannibalization)

Pemetaan disusun berdasarkan search intent, kedekatan geografis (Purwokerto, Banyumas, Purbalingga), dan struktur halaman aktual repository. *Volume pencarian bulanan dan tingkat kesulitan numerik tidak dicantumkan karena akun Google Keyword Planner / Google Search Console belum terhubung pada tahap pre-launch.*

| Target Keyword Cluster | Search Intent | Halaman Target (Canonical) | Status Kesiapan Konten |
|---|---|---|---|
| `Planet Shoes Purwokerto`, `Planet Shoes`, `toko sepatu Purwokerto`, `toko sepatu Banyumas`, `toko sepatu olahraga Purwokerto`, `perlengkapan olahraga Purwokerto` | Navigational + Local Commercial | `/` (`home`) | Title, meta description, H1, `Organization` + `WebSite` + `SportingGoodsStore` JSON-LD aktif |
| `toko sepatu terdekat`, `Planet Shoes Purbalingga`, `alamat Planet Shoes Purwokerto`, `kontak WhatsApp Planet Shoes` | Local Visit / Action | `/cabang` (`branches`) | Dua `SportingGoodsStore` JSON-LD, tombol Google Maps, WhatsApp & Instagram; **alamat jalan & jam buka menunggu konfirmasi (PRD §12)** |
| `kategori sepatu olahraga`, `sepatu olahraga terlengkap Purwokerto` | Commercial Browsing | `/kategori` (`categories`) | SSR 23 tautan kategori + `CollectionPage` & `ItemList` JSON-LD |
| `daftar brand sepatu olahraga`, `sepatu Specs Purwokerto`, `Ortuseight Purwokerto`, `Mills Purwokerto`, `Adidas Purwokerto` | Brand Discovery | `/brand` & `/brand?brand=<Nama>` (`Adidas` -> canonical `/brand`) | SSR 49 tautan brand + halaman landing dinamis per brand |
| `sepatu bola Purwokerto`, `sepatu futsal Purwokerto`, `sepatu running Purwokerto`, `sneakers Purwokerto`, `toko sepatu original Purwokerto` | Category Transactional | `/katalog?category=<Kategori>` (mis. `Sepak Bola`, `Futsal`, `Running`, `Lifestyle`) | Title, deskripsi, canonical, `BreadcrumbList` dinamis per kategori |
| `tentang Planet Shoes`, `panduan ukuran sepatu`, `cara cek stok Planet Shoes` | Brand Trust / FAQ | `/tentang` (`about`) | `AboutPage` + `FAQPage` JSON-LD (3 FAQ terlihat) |
| `komunitas lari Purwokerto`, `event lari Purwokerto`, `Sunday 5K Run` | Community / Informational | `/kegiatan` & `/kegiatan/sunday-5k-run` | `CollectionPage` / `WebPage` + `BreadcrumbList` (tanpa schema `Event` sebelum tanggal & lokasi final terkonfirmasi) |
| Halaman utilitas, filter, & akun | Non-Indexable Utility | `/keranjang`, `/masuk`, `/daftar`, `/katalog?q=...`, filter size/harga/sort | `noindex` + `X-Robots-Tag`, canonical ke root relevan (`/katalog` / `/brand`) |

### Aturan Pencegahan Kanibalisasi
1. `/katalog?brand=<Brand>` disetel `noindex, follow` dan mengarah ke canonical `/brand?brand=<Brand>` (atau `/brand` untuk `Adidas`), sehingga pencarian nama merek terfokus pada halaman landing Brand.
2. `/brand?brand=Adidas` mengarah ke canonical `/brand` karena tampilan default `/brand` sudah menampilkan fitur Adidas.
3. Parameter kombinasi pencarian internal (`?q=`), ukuran (`?size=`), rentang harga (`?minimum`/`?maximum`), dan urutan (`?sort=`) selalu `noindex, follow` dan tidak dimasukkan ke `sitemap.xml`.

---

## 2. Analisis Kompetitor Lokal (Purwokerto & Banyumas)

Berdasarkan pencarian web langsung pada pasar ritel sepatu dan olahraga Purwokerto:

| Kompetitor | Fokus & Keunggulan Terlihat | Peluang & Diferensiasi Planet Shoes |
|---|---|---|
| **Four Kicks Store** (`fourkicks.id`, Jl. Riyanto No. 18 Sumampir, Purwokerto Utara) | Kuat pada *sneakers & streetwear*, memiliki situs e-commerce mandiri, jam buka & WA konsisten (09.00–21.00 WIB), klaim jaminan keaslian seumur hidup. | Planet Shoes jauh lebih kuat di spektrum olahraga tim & performance (bola, futsal, mini soccer, voli, badminton, padel, kiper) dari 49 brand lokal & global (Specs, Ortuseight, Mills, Mizuno, Nike, Adidas, Yonex). |
| **Sports Station (Rita Supermall Purwokerto)** | Keunggulan lokasi mall utama (Jl. Jend. Soedirman), brand global mapan (Nike, Adidas, New Balance, Skechers, Puma, Reebok). | Kompetitor minim visibilitas organik hiper-lokal di luar direktori mall dan tidak berfokus pada brand performance Indonesia favorit futsal/bola. |
| **Liga Sports Purwokerto** & **JL Sport** | Populer di segmen futsal/bola/jersey (Shopee & komunitas mahasiswa Purwokerto Utara). | Sebagian besar masih mengandalkan marketplace pihak ketiga; website mandiri Planet Shoes memberi kendali penuh atas SERP Google, katalog 49 brand, dan informasi 2 cabang (Purwokerto + Purbalingga). |
| **Toko Sepatu Cinderella** & **Cahaya Baru Sport & Music** | Toko legendaris Purwokerto Timur (umum/campuran sport, kasual, formal, musik). | Planet Shoes lebih terspesialisasi sebagai toko sepatu & perlengkapan olahraga modern dengan pengalaman web mobile-first dan kalkulasi ongkir nasional saat Paket 2 rilis. |

### Temuan Krusial Konsistensi NAP (Name, Address, Phone)
Pada hasil pencarian direktori pihak ketiga ditemukan **dua alamat berbeda** untuk Planet Shoes Purwokerto:
- `Jl. Dr. Angka, Glempang, Purwokerto Lor, Purwokerto Timur, Banyumas 53114` (selaras dengan tampilan aset peta di footer).
- `Jl. Jend. Gatot Subroto No.16C, Pesayangan, Sokanegara, Purwokerto Timur 53131` (tercatat pada sejumlah direktori web seperti tempat.info).

**Tindakan wajib pemilik bisnis (PRD §12):** Pastikan alamat resmi aktif masing-masing cabang (Purwokerto & Purbalingga), koordinat Google Maps, nomor WhatsApp resmi, dan jam buka terverifikasi, lalu samakan di `.env`, Google Business Profile, Instagram, Shopee, dan Tokopedia.

---

## 3. Checklist Deployment Production (Wajib Sebelum Go-Live)

1. Konfigurasi `.env` production:
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://planetshoes.id
   SEO_CANONICAL_URL=https://planetshoes.id
   SEO_INDEXABLE=true
   SEO_GSC_VERIFICATION=
   # Isi token jika menggunakan verifikasi HTML, atau gunakan DNS TXT untuk Domain property.
   SEO_BING_VERIFICATION=
   SEO_GA4_MEASUREMENT_ID=
   ```
2. Isi variabel cabang yang telah dikonfirmasi (`SEO_BRANCH_PURWOKERTO_STREET`, `POSTAL`, `LAT`, `LNG`, `HOURS`, `MAPS_URL` dan pasangan `PURBALINGGA`). Nilai yang dikosongkan otomatis dihilangkan dari JSON-LD agar Google tidak menerima data tidak terverifikasi.
3. Pastikan DNS dan sertifikat TLS domain berfungsi. Redirect HTTP dan alias `www` secara permanen di web server menuju https://planetshoes.id serta pertahankan path/query. Aktifkan `SEO_INDEXABLE=true` hanya di server Laravel resmi. Preview Vercel/Netlify menerima `X-Robots-Tag: noindex, nofollow` dan harus tetap dilindungi dari publikasi yang tidak disengaja. Build aset frontend di server dengan `npm ci && npm run build` serta pastikan modul Apache `mod_rewrite`, `mod_deflate`, `mod_expires`, dan `mod_headers` (atau padanan Nginx) aktif agar `public/.htaccess` dan header caching bekerja.
4. Verifikasi pasca-deploy:
   - `GET https://<domain>/robots.txt` -> HTTP 200, menampilkan `Allow: /` dan baris `Sitemap: https://<domain>/sitemap.xml` (tidak berisi `localhost`/`127.0.0.1`).
   - `GET https://<domain>/sitemap.xml` -> HTTP 200 XML valid berisi halaman utama, `/kategori`, kategori dan brand aktif yang memiliki produk publik, serta `/produk/{slug}` dan event yang sudah dipublikasikan (tanpa `/keranjang`, `/masuk`, `/daftar`, `/katalog?q=`).
   - Pastikan halaman `/masuk`, `/daftar`, `/keranjang` mengembalikan meta `<meta name="robots" content="noindex, ...">` dan header `X-Robots-Tag`.
   - Uji beberapa URL di **Google Rich Results Test** (`https://search.google.com/test/rich-results`): `/` (`Organization`, `WebSite`, `SportingGoodsStore`), `/cabang` (2× `SportingGoodsStore` + `BreadcrumbList`), `/tentang` (`FAQPage`), `/kategori` (`CollectionPage` + `ItemList`).

---

## 4. Panduan Ekosistem Google (GSC, GA4, GBP, Merchant Center, Bing)

### A. Google Search Console (GSC)
1. Buka `https://search.google.com/search-console`.
2. Tambahkan properti **Domain** (disarankan, via DNS TXT record) atau **URL-prefix**. Jika menggunakan verifikasi HTML tag, salin token `content="..."` ke `SEO_GSC_VERIFICATION` di `.env` tanpa hardcode di kode sumber.
3. Buka menu **Sitemaps**, masukkan `sitemap.xml`, lalu klik **Submit**.
4. Gunakan **URL Inspection** pada `/`, `/kategori`, `/brand`, `/katalog`, dan `/cabang` untuk memverifikasi status render HTML dan mengajukan *Request Indexing* saat peluncuran awal.

### B. Google Analytics 4 (GA4)
1. Buat properti GA4 baru untuk website Planet Shoes (`Indonesia / Asia/Jakarta / IDR`).
2. Salin Measurement ID (`G-XXXXXXXXXX`) ke `SEO_GA4_MEASUREMENT_ID`. Skrip `gtag.js` hanya aktif otomatis saat `APP_ENV=production` dan `SEO_INDEXABLE=true`.
3. Lacak event konversi utama: klik WhatsApp (`wa.me/628981103354`), klik Google Maps cabang, klik Instagram, submit pencarian katalog, `add_to_cart`, dan `purchase` (saat katalog & DOIT.id aktif).

### C. Google Business Profile (GBP) — Cabang Purwokerto & Purbalingga
1. Klaim/verifikasi satu profil terpisah untuk **masing-masing lokasi fisik nyata** (jangan membuat profil duplikat untuk alamat yang sama).
2. Kategori utama: **Shoe store** (`Toko Sepatu`); kategori sekunder: **Sporting goods store**, **Sportswear store**.
3. Lengkapi informasi resmi: alamat persis sesuai papan toko, pin peta akurat, jam operasional harian, nomor telepon/WhatsApp, URL landing page (`https://planetshoes.id/cabang#purwokerto` dan `https://planetshoes.id/cabang#purbalingga`).
4. Unggah foto asli bagian depan toko, rak sepatu bola/futsal/running, interior, dan logo.
5. Kumpulkan ulasan pelanggan asli secara organik pasca-pembelian di kasir/WhatsApp (QR ulasan resmi) dan balas seluruh ulasan dengan cepat.
6. Bangun kutipan lokal (*local citations*) & backlink relevan secara konsisten (Instagram bio, Shopee, Tokopedia, media/komunitas lari Purwokerto-Banyumas).

### D. Google Merchant Center & Bing Webmaster Tools
- **Google Merchant Center:** Hubungkan setelah deployment Laravel terverifikasi. Halaman produk sudah menggunakan metadata harga, ketersediaan varian, dan foto dari katalog. Uji kelayakan Product snippets/Merchant listings, kebijakan pengiriman dan retur, verifikasi domain, dan feed sebelum mengaktifkan free listings.
- **Bing Webmaster Tools:** Impor langsung properti terverifikasi dari GSC atau gunakan `SEO_BING_VERIFICATION` (`msvalidate.01`), lalu submit `sitemap.xml`.

---

## 5. Roadmap SEO 30 / 60 / 90 Hari (Pasca-Rilis Production)

### Hari 1–30: Foundation, Indexing & Local NAP Alignment
- **Teknis (Deploy):** Verifikasi GSC, submit `sitemap.xml`, aktifkan GA4, pastikan nol `404`/`5xx` baru pada Search Console Pages Report, dan uji Core Web Vitals field + lab PageSpeed Insights.
- **Bisnis/Marketing:** Konfirmasi alamat, koordinat, dan jam buka 2 cabang lalu update `.env` & GBP; seragamkan NAP di direktori/marketplace; publikasikan foto toko terbaru.
- **KPI:** Pantau perubahan jumlah URL terindeks terhadap URL sitemap, penyebab pengecualian dan error canonical yang dapat diperbaiki, serta Core Web Vitals persentil 75 (LCP ≤ 2,5 dtk, INP ≤ 200 ms, CLS ≤ 0,1).

### Hari 31–60: Katalog Produk Live, On-Page Intent & Rich Results Produk
- **Teknis & Konten:** Tinjau title/meta description, foto dan teks alternatif, serta validasi JSON-LD `Product` + `Offer` setelah domain resmi aktif. Lengkapi deskripsi unik pada 5 kategori teratas (`Sepak Bola`, `Futsal`, `Running`, `Lifestyle`, `Badminton`) serta halaman 10 brand terpopuler.
- **Lokal:** Tambah panduan singkat memilih sepatu bola/futsal/running serta ukuran EU-cm pada konten atau blog resmi jika disetujui scope.
- **KPI:** Pertumbuhan impresi & klik non-branded (`sepatu bola Purwokerto`, `sepatu futsal Purwokerto`, `sepatu running Purwokerto`, nama model/brand); CTR halaman kategori; klik tombol WhatsApp & Google Maps dari `/cabang`.

### Hari 61–90: Optimasi CTR, Merchant Center & Otoritas Lokal
- **Evaluasi Data GSC:** Identifikasi query berimpresi tinggi dengan posisi 5–20 atau CTR rendah; perhalus meta title/description dan internal linking dari beranda & kategori.
- **Ekspansi Lokal & Kolaborasi:** Publikasikan jadwal resmi kegiatan komunitas (`Sunday 5K Run` + schema `Event` hanya setelah jadwal & lokasi terkonfirmasi), dorong tautan balik dari komunitas lari/futsal Purwokerto-Banyumas, dan hubungkan Google Merchant Center Free Listings jika katalog online aktif penuh.
- **KPI:** Tren kenaikan klik organik & klik non-branded per kategori, peningkatan konversi kunjungan toko (klik arah Google Maps) dan konsultasi/order via WhatsApp, serta skor Core Web Vitals CrUX 75th percentile bertahan di zona **Good**.


## Lampiran implementasi technical SEO

Domain resmi dikonfirmasi `planetshoes.id`. Hasil pengujian dan kondisi rilis terbaru tersedia di [technical-seo-qa.md](frontend/technical-seo-qa.md). Data produk, stok, kategori, brand, dan event yang masuk sitemap mengikuti aturan publik yang sudah berjalan di Laravel. Jumlah URL berubah sesuai katalog; kategori atau brand kosong tidak dipromosikan dalam sitemap. Nama, alamat, jam buka, dan koordinat cabang perlu diverifikasi bersama pengelola sebelum melengkapi schema lokal.

Rujukan teknis resmi: [SEO e-commerce Google](https://developers.google.com/search/docs/specialty/ecommerce/), [URL e-commerce](https://developers.google.com/search/docs/specialty/ecommerce/designing-a-url-structure-for-ecommerce-sites), [Product structured data](https://developers.google.com/search/docs/appearance/structured-data/product), [Core Web Vitals](https://developers.google.com/search/docs/appearance/core-web-vitals).
