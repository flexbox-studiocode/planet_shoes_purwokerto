# Planet Shoes Purwokerto & Purbalingga — SEO Playbook, Keyword Strategy & Growth Roadmap

Dokumen ini mendokumentasikan arsitektur SEO teknis, riset kata kunci aktual pasar Purwokerto–Purbalingga–Banyumas, peta kata kunci anti-kanibalisasi, analisis kompetitor lokal, strategi otoritas lokal & off-page, panduan aktivasi Google Search Console / GA4 / GBP / Merchant Center, serta roadmap monitoring 30/60/90 hari.

---

## 1. Keyword Research & Keyword-to-Page Mapping (Anti-Cannibalization)

Pemetaan disusun berdasarkan search intent aktual (navigational, local commercial, transactional, informational), cakupan geografis (Purwokerto, Kabupaten Banyumas, Purbalingga, Banyumas Raya, dan pasar online Indonesia), serta arsitektur URL kanonis di repository.  
*Catatan integritas data: angka volume pencarian bulanan, keyword difficulty numerik, dan peringkat rata-rata tidak dicantumkan karena akses akun Google Keyword Planner / Google Search Console produksi belum tersedia.*

| Halaman Target (Canonical URL) | Search Intent | Primary Keyword | Secondary & Long-Tail Keywords | Elemen SEO & Schema Aktif |
|---|---|---|---|---|
| `/` (`home`) | Navigational + Local Commercial | `Planet Shoes Purwokerto` | `toko sepatu Purwokerto`, `toko sepatu olahraga Purwokerto`, `toko sepatu Banyumas`, `Planet Shoes`, `perlengkapan olahraga Purwokerto`, `toko sepatu original Purwokerto` | Title & meta dinamis, 1× `<h1>`, `Organization` (`subOrganization`), `WebSite` (`SearchAction`), 2× `SportingGoodsStore` |
| `/cabang` (`branches`) | Local Visit / Maps Action | `Planet Shoes Purbalingga` | `toko sepatu Purbalingga`, `toko sepatu olahraga Purbalingga`, `alamat Planet Shoes Purwokerto`, `alamat Planet Shoes Purbalingga`, `toko sepatu terdekat Purwokerto`, `WhatsApp Planet Shoes` | 2× `SportingGoodsStore` (sinkron DB `branches` + `.env`), `BreadcrumbList`, tautan Google Maps, WhatsApp & Instagram per cabang |
| `/kategori` (`categories`) | Commercial Browsing | `kategori sepatu olahraga Purwokerto` | `jenis sepatu olahraga lengkap`, `perlengkapan olahraga Banyumas`, `toko sepatu lari futsal bola voli Purwokerto` | SSR 23 tautan kategori + `CollectionPage` & `ItemList` (23 item) + `BreadcrumbList` |
| `/katalog` (`catalog`) | Transactional Catalog | `katalog sepatu olahraga Purwokerto` | `beli sepatu olahraga online Purwokerto`, `harga sepatu olahraga original`, `toko sepatu olahraga online Banyumas`, paginasi `?page=2+` (`rel="prev"`/`rel="next"`) | `CollectionPage` + `ItemList` produk terender, paginasi self-canonical, filter/search tetap `noindex, follow` |
| `/katalog?category=Sepatu%20Running` | Category Transactional | `sepatu running Purwokerto` | `sepatu lari Purwokerto`, `sepatu running Purbalingga`, `sepatu lari original Purwokerto`, `sepatu running Ortuseight Nineten Purwokerto` | Title/meta & canonical kategori khusus + `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/katalog?category=Sepatu%20Futsal` | Category Transactional | `sepatu futsal Purwokerto` | `sepatu futsal Purbalingga`, `sepatu futsal Specs Purwokerto`, `sepatu futsal Ortuseight Mills Purwokerto`, `toko sepatu futsal Banyumas` | Title/meta & canonical kategori khusus + `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/katalog?category=Sepatu%20Voli` | Category Transactional | `sepatu voli Purwokerto` | `sepatu voli Purbalingga`, `sepatu voli Mizuno Fixch Asics Purwokerto`, `sepatu voli indoor Banyumas` | Title/meta & canonical kategori khusus + `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/katalog?category=Sepatu%20Bola` | Category Transactional | `sepatu bola Purwokerto` | `sepatu sepak bola Purwokerto`, `sepatu bola Purbalingga`, `sepatu bola Specs Ortuseight Mills Purwokerto` | Title/meta & canonical kategori khusus + `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/katalog?category=Sepatu%20Badminton` | Category Transactional | `sepatu badminton Purwokerto` | `sepatu bulu tangkis Purwokerto`, `sepatu badminton Purbalingga`, `sepatu badminton Yonex Li-Ning Hundred` | Title/meta & canonical kategori khusus + `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/katalog?category=Sepatu%20Basket` | Category Transactional | `sepatu basket Purwokerto` | `sepatu basket original Purwokerto`, `sepatu basket Purbalingga` | Title/meta & canonical kategori khusus + `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/katalog?category=Sepatu%20Lifestyle` | Category Transactional | `sneakers Purwokerto` | `sepatu lifestyle Purwokerto`, `sepatu kasual original Purwokerto & Purbalingga` | Title/meta & canonical kategori khusus + `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/katalog?category=<16 Kategori Lain>` | Long-Tail Category | `sepatu trail run / padel / mini soccer / tennis / spike / hyrox / jersey / sandal / tas / sarung tangan kiper Purwokerto` | Variasi + `Purbalingga`, + `Banyumas` | Dinamis dari DB `categories` & `metadata.json`, hanya kategori berproduk publik yang masuk sitemap |
| `/brand` & `/brand?brand=<Brand>` | Brand Commercial | `sepatu Specs Purwokerto`, `Ortuseight Purwokerto`, `Mills Purwokerto`, `Mizuno Purwokerto`, `Nineten Purwokerto`, `Adidas Purwokerto`, `Nike Purwokerto`, `Yonex Purwokerto` | `<Nama Brand> original Purwokerto & Purbalingga`, daftar 49 brand olahraga (`Fixch`, `Asics`, `Puma`, `Li-Ning`, `Hundred`, `Eagle`, `KANKY`, `Piero`, dll.) | SSR 49 tautan brand, judul & deskripsi dinamis per brand + kategori aktif, `CollectionPage` + `ItemList` + `BreadcrumbList` |
| `/produk/{slug}` (`product`) | Product Transactional | `<Nama Produk> <Brand>` | `harga <Nama Produk>`, `<Nama Produk> Purwokerto`, `ukuran EU <Nama Produk>` | Judul & meta otomatis dari DB (nama, brand, harga IDR, ukuran EU, stok), OG `product:*`, LCP preload, `Product` / `ProductGroup` + `Offer` + `MerchantReturnPolicy` + `OfferShippingDetails` + `AggregateRating` & `Review` asli + 4-level `BreadcrumbList` + Image Sitemap |
| `/tentang` & `/sertifikat/{slug}` | Brand Trust / E-E-A-T | `tentang Planet Shoes Purwokerto` | `Planet Shoes original atau tidak`, `sertifikat kemitraan Planet Shoes`, `jam buka Planet Shoes` | `AboutPage` + `FAQPage` (sinkron 100% dengan 3 FAQ terlihat) + `BreadcrumbList`; sertifikat terindeks di sitemap |
| `/panduan-ukuran` (`sizeguide`) | Informational / Pre-Purchase | `panduan ukuran sepatu EU ke cm` | `cara mengukur panjang kaki sepatu`, `tabel ukuran sepatu EU UK US` | `WebPage` + `BreadcrumbList` |
| `/kegiatan` & `/kegiatan/{slug}` | Community / Local Event | `event lari Purwokerto`, `komunitas lari Purwokerto` | `Sunday 5K Run Purwokerto`, `kegiatan olahraga Planet Shoes Banyumas` | `CollectionPage` / `WebPage` + schema `Event` otomatis **hanya** jika tanggal & lokasi terkonfirmasi |
| `/asisten-ai` (`ai.chat`) | Conversational Support | `Planet AI asisten belanja sepatu` | `konsultasi ukuran sepatu Planet Shoes`, `cek stok sepatu Purwokerto` | `WebPage` + `BreadcrumbList` |
| `/kontak` & 6 Halaman Kebijakan (`/kebijakan-*`, `/syarat-dan-ketentuan`) | Trust & Support | `kontak WhatsApp Planet Shoes`, `kebijakan retur Planet Shoes`, `pengiriman Planet Shoes` | `cara retur ukuran sepatu Planet Shoes`, `garansi produk Planet Shoes` | `ContactPage` / `WebPage` + `BreadcrumbList` |
| Utilitas, Auth, Pencarian, Filter & Admin | Non-Indexable Utility | — | `/keranjang`, `/checkout`, `/masuk`, `/daftar`, `/akun/*`, `/pengaduan`, `/admin/*`, `/katalog?q=...`, filter size/warna/harga/sort, `?page=1`, halaman di luar batas | `noindex` + `X-Robots-Tag`, canonical ke koleksi bersih, dikecualikan dari `sitemap.xml` |

### Aturan Pencegahan Kanibalisasi & Penghematan Crawl Budget
1. `/katalog?brand=<Brand>` selalu `noindex, follow` dengan canonical ke `/brand?brand=<Brand>` (atau `/brand` untuk `Adidas`). Seluruh tautan internal brand (termasuk drawer pencarian header dan banner admin) diarahkan langsung ke `/brand?brand=<Brand>`.
2. `/brand?brand=Adidas` mengarah ke canonical `/brand` karena tampilan default `/brand` menampilkan koleksi Adidas.
3. Parameter filter faceted (`?q=`, `?size=`, `?color=`, `?minimum=`, `?maximum=`, `?sort=`, kombinasi brand+kategori, dan parameter UTM) tidak pernah masuk sitemap dan tidak menghasilkan URL duplikat terindeks.
4. Paginasi katalog `?page=2+` bersifat self-canonical + `rel="prev"`/`rel="next"` hanya dalam rentang halaman valid (`<= lastPage`); `?page=1` dan halaman di luar batas selalu `noindex, follow` mengarah ke halaman 1 bersih.

---

## 2. Analisis Kompetitor Lokal (Purwokerto, Banyumas & Purbalingga)

Berdasarkan penelusuran SERP langsung pada pasar sepatu & olahraga Purwokerto dan Purbalingga:

### Pasar Purwokerto & Banyumas
| Kompetitor | Lokasi / Kanal Utama | Kekuatan Terlihat | Peluang Diferensiasi Planet Shoes |
|---|---|---|---|
| **RANK Sports Purwokerto** (`ranksports.id`) | Jl. Jend. Gatot Subroto No. 16C, Pesayangan, Sokanegara, Purwokerto Timur | Website mandiri modern, kuat di futsal, sepak bola, running, apparel & brand lokal seperti Ortuseight. | Planet Shoes unggul pada cakupan 2 kota (Purwokerto + Purbalingga), katalog 49 brand termasuk kategori voli/badminton/padel/trail run, halaman brand dedicated, dan schema `ProductGroup` + ulasan terverifikasi. |
| **Four Kicks Store** (`fourkicksstore.com`) | Jl. Riyanto No. 18, Sumampir, Purwokerto Utara | Kuat pada *sneakers & streetwear* global (Nike, Jordan, Adidas Samba, New Balance, Asics, Puma), situs e-commerce mandiri dengan klaim keaslian kuat. | Planet Shoes mendominasi segmen olahraga performa (futsal, bola, voli, badminton, mini soccer, kiper) serta brand performa lokal favorit Indonesia (Specs, Ortuseight, Mills, Nineten, Fixch). |
| **Liga Sports Purwokerto** | Shopee & komunitas futsal Purwokerto | Kuat di pencarian marketplace untuk sepatu bola/futsal (Specs, promo futsal). | Website mandiri Planet Shoes memberi kendali penuh atas SEO organik Google, Google Shopping / Merchant Center, dan pengalaman belanja tanpa komisi marketplace. |
| **Toko Olimpiade** | Jl. Jend. Sudirman No. 574, Purwokerto Kulon | Toko olahraga legendaris untuk kebutuhan sekolah, klub, voli, badminton, dan alat fitness. | Planet Shoes lebih unggul di pengalaman mobile-first, filter ukuran EU/stok real-time, panduan ukuran, dan visibilitas digital terstruktur. |
| **JL Sport & Apparel / KS Sport** | Media sosial & direktori lokal Purwokerto | Rujukan komunitas badminton, running, dan jersey tim. | Katalog web terindeks + konten komunitas (`Sunday 5K Run`) memperkuat otoritas lokal Planet Shoes. |
| **Sports Station (Rita Supermall)** | `sportsstation.id` / Rita Supermall Purwokerto | Kekuatan merek ritel nasional dan footfall mal. | Minim optimasi halaman lokal spesifik Purwokerto/Banyumas; Planet Shoes lebih agile pada kata kunci hiper-lokal & brand lokal. |

### Pasar Purbalingga
| Kompetitor | Fokus & Kanal | Peluang Diferensiasi Planet Shoes Purbalingga |
|---|---|---|
| **HK Sport Purbalingga** | Spesialis voli, badminton, running (Fixch, Mizuno, Asics, Hundred, Ortuseight) di Shopee/Toco. | Belum memiliki situs e-commerce lokal terstruktur; Planet Shoes dapat menguasai query `toko sepatu Purbalingga`, `sepatu running Purbalingga`, dan `sepatu voli Purbalingga` lewat halaman `/cabang#purbalingga` & metadata dual-city. |
| **Mega Sport Purbalingga** & **Delima Sport Shop** | Sepatu voli, lari, sepak bola, badminton, dan jersey (YouTube/Lazada/offline). | Kehadiran website resmi dengan stok & harga transparan + ulasan terverifikasi memberi keunggulan kepercayaan & konversi. |
| **Toko Sepatu Virgo** & **Bata Store Purbalingga** | Sepatu harian, sekolah, kasual, dan formal di Jl. Jend. Sudirman. | Tidak bersaing langsung pada sepatu olahraga performa & brand sport spesialis. |

### Temuan Kritis Konsistensi NAP (Name, Address, Phone)
- Penelusuran web mengonfirmasi bahwa alamat `Jl. Jend. Gatot Subroto No. 16C, Pesayangan, Sokanegara, Purwokerto Timur` adalah alamat **RANK Sports Purwokerto**, bukan Planet Shoes. Beberapa direktori pihak ketiga sempat mencampuradukkan alamat tersebut dengan Planet Shoes Purwokerto (yang berada di kawasan **Jl. Dr. Angka / Glempang, Purwokerto Lor, Purwokerto Timur**).
- **Tindakan wajib pemilik bisnis:** Konfirmasi alamat jalan resmi, kode pos, nomor WhatsApp/telepon, jam operasional, dan tautan Google Maps untuk **kedua cabang (Purwokerto & Purbalingga)**, lalu perbarui secara seragam di tabel `branches` (Admin Panel) / `.env`, Google Business Profile, Instagram, Shopee, Tokopedia, dan ajukan koreksi pada direktori lokal yang keliru.

---

## 3. Strategi Off-Page SEO, Local Citations & Otoritas Website (White-Hat)

Prinsip ketat: **tanpa pembelian backlink, link farm, PBN, doorway pages, maupun ulasan palsu.**

1. **Konsistensi Local Citations (Purwokerto & Purbalingga):**
   - Pastikan NAP identik + tautan `https://planetshoes.id` terpasang di profil resmi: Google Business Profile (Purwokerto & Purbalingga), Instagram (`@planetshoespwt.id`, `@planetshoespurbalingga`), Shopee, Tokopedia, TikTok, YouTube, dan direktori bisnis lokal terverifikasi (Apple Business Connect, Bing Places, Foursquare/Swarm).
2. **Kolaborasi Komunitas Olahraga & Event Lokal Banyumas Raya:**
   - Aktivasi acara komunitas nyata (seperti *Sunday 5K Run*, klinik futsal/bola kampus Unsoed & UMP, turnamen voli/badminton antar-kecamatan Purwokerto–Purbalingga) dan publikasikan halaman dokumentasi di `/kegiatan/{slug}` dengan schema `Event`.
   - Dorong penyebutan dan tautan editorial alami dari media lokal (*Radar Banyumas*, *Suara Merdeka Banyumas*, portal komunitas lari Banyumas/Purwokerto Runners).
3. **Kemitraan Brand & Distributor Resmi:**
   - Minta pencantuman Planet Shoes Purwokerto & Purbalingga pada halaman *Store Locator / Authorized Dealer* brand mitra resmi (Specs, Ortuseight, Mills, Nineten, Fixch, Mizuno, Yonex, dll.) yang bernilai otoritas sangat tinggi.
4. **Ulasan Pelanggan Asli (Website + Google Maps):**
   - Kirim pengingat ulasan pasca-pesanan selesai untuk ulasan terverifikasi di halaman produk (otomatis memperkuat `AggregateRating` & `Review` JSON-LD).
   - Pasang QR code resmi di kasir cabang Purwokerto & Purbalingga menuju form ulasan Google Business Profile masing-masing cabang dan balas seluruh ulasan secara responsif.

---

## 4. Checklist Deployment Production & Aktivasi Ekosistem Google

### A. Konfigurasi `.env` & Server Produksi
```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://planetshoes.id
SEO_CANONICAL_URL=https://planetshoes.id
SEO_INDEXABLE=true
SEO_GSC_VERIFICATION=
SEO_BING_VERIFICATION=
SEO_GA4_MEASUREMENT_ID=
```
- Lengkapi data cabang terverifikasi melalui Admin Panel (`branches`) atau variabel `SEO_BRANCH_PURWOKERTO_*` dan `SEO_BRANCH_PURBALINGGA_*`.
- Pastikan sertifikat TLS valid, redirect permanen 301 dari `http://` dan `www.planetshoes.id` ke `https://planetshoes.id`, serta modul kompresi (`mod_brotli`/`mod_deflate`) & cache (`mod_expires`/`mod_headers`) aktif.
- Jalankan `npm ci && npm run build` serta `php artisan optimize` saat deploy.

### B. Google Search Console (GSC) & Bing Webmaster Tools
1. Verifikasi properti **Domain** `planetshoes.id` via DNS TXT record (direkomendasikan) atau meta tag `SEO_GSC_VERIFICATION`.
2. Submit `https://planetshoes.id/sitemap.xml` pada menu **Sitemaps** GSC dan impor properti ke Bing Webmaster Tools.
3. Lakukan **URL Inspection** pada `/`, `/kategori`, `/brand`, `/katalog`, `/cabang`, `/tentang`, dan 5 halaman produk utama.
4. Validasi URL live pada **Google Rich Results Test** (`https://search.google.com/test/rich-results`) dan **Schema Markup Validator** (`https://validator.schema.org/`) untuk memverifikasi `Product`/`ProductGroup`, `MerchantReturnPolicy`, `SportingGoodsStore`, `FAQPage`, dan `BreadcrumbList`.

### C. Google Analytics 4 (GA4) & Google Merchant Center
- Setel `SEO_GA4_MEASUREMENT_ID` untuk melacak konversi organik: klik WhatsApp, klik Google Maps per cabang, pencarian katalog, `add_to_cart`, `begin_checkout`, dan `purchase`.
- Hubungkan **Google Merchant Center** setelah katalog produk nyata berfoto lengkap aktif di domain produksi untuk membuka *Free Product Listings* di Google Shopping & Google Search.

---

## 5. Roadmap Monitoring & Pertumbuhan SEO 30 / 60 / 90 Hari

### Hari 1–30: Launch, Indexing & Fondasi Lokal
- **Fokus:** Aktivasi DNS/HTTPS, verifikasi GSC & GA4, submit `sitemap.xml`, koreksi NAP di kedua GBP (Purwokerto & Purbalingga) dan direktori lokal.
- **Pemeriksaan Mingguan:** Laporan *Pages / Indexing* GSC (nol error `5xx`, nol `404` pada URL sitemap, canonical terpilih sesuai canonical deklaratif), *Enhancements* (Product snippets, Merchant listings, Breadcrumbs), dan PageSpeed Insights URL live.
- **Target Operasional:** Seluruh URL sitemap utama terindeks bersih; nol error schema kritis; kedua GBP terverifikasi dengan tautan `https://planetshoes.id/cabang#purwokerto` dan `#purbalingga`.

### Hari 31–60: Ekspansi Katalog, Optimasi CTR & Sinyal Produk
- **Fokus:** Lengkapi foto produk asli, deskripsi unik (minimal 100–150 kata pada produk unggulan), dan aktifkan pengumpulan ulasan pembeli asli agar `AggregateRating` & `Review` mulai tampil di SERP.
- **Evaluasi GSC:** Analisis query dengan impresi tinggi dan posisi 5–20 pada klaster *toko sepatu Purwokerto*, *toko sepatu Purbalingga*, *sepatu running/futsal/bola/voli Purwokerto*, dan nama brand (Specs, Ortuseight, Mills, Nineten, Mizuno). Perhalus `meta_title`/`meta_description` pada halaman dengan CTR rendah.
- **Evaluasi Konten (dengan persetujuan pemilik):** Tambahkan copy pengantar singkat pada kategori teratas dan panduan outsole di `/panduan-ukuran`.

### Hari 61–90: Otoritas Lokal, Core Web Vitals Field & Pertumbuhan Konversi
- **Fokus:** Evaluasi data **CrUX / Core Web Vitals lapangan persentil 75** di GSC (`LCP <= 2.5s`, `INP <= 200ms`, `CLS <= 0.1`), aktivasi Google Merchant Center Free Listings, serta publikasi event komunitas nyata (`/kegiatan/{slug}` dengan schema `Event`).
- **Off-Page:** Audit backlink & brand mention di GSC *Links Report*, perluas pencantuman pada store locator brand resmi, dan tingkatkan volume ulasan asli di kedua GBP.
- **KPI Berkelanjutan:** Tren pertumbuhan klik organik non-branded (Purwokerto, Purbalingga, Banyumas, dan nasional), rasio konversi organik (klik WhatsApp, klik arah Google Maps, checkout online), serta kesehatan indexing & CWV lapangan.

---

## Lampiran Teknis

Laporan audit detail, metrik Before vs After, dan bukti screenshot Lighthouse tersedia di [advanced-seo-audit-report.md](frontend/advanced-seo-audit-report.md).
