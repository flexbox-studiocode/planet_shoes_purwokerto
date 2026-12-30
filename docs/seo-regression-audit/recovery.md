# Reputasi domain, Local SEO, dan rencana pemulihan

Status Phase 2 adalah Pending Domain Normalization. Mulai setelah pemilik mengonfirmasi bahwa normalisasi selesai dan versi yang memuat perbaikan Phase 1 sudah terpasang pada production.

## Bukti riwayat domain

- Wayback Availability API pada tanggal audit menemukan capture `20250120042348` dengan URL asal `http://www.planetshoes.id/` dan status arsip 200. Replay capture, indeks CDX apex, dan indeks CDX www merespons 429. Konten perjudian pada tanggal tersebut berasal dari informasi pemilik. Isi capture belum terverifikasi independen. [Wayback Availability](https://archive.org/wayback/available?url=planetshoes.id&timestamp=20250120) dan [replay arsip](https://web.archive.org/web/20250120042348id_/http://www.planetshoes.id/).
- [Laporan domain 27 Desember](../DOMAIN-BLOCK-AND-TLS-RECOVERY-REPORT-2026-12-27.md) mencatat temuan TrustPositif pada tanggal sebelumnya. Alasan pemblokiran resmi belum diperoleh. Verifikasi ulang status TrustPositif, DNS, domain apex, TLS dan konektivitas ISP ditempatkan pada Phase 2.
- Pencarian string judi/slot/togel/casino pada source aplikasi tidak menemukan kecocokan untuk indikator yang diperiksa. Crawl membandingkan respons HTTP, judul, canonical, dan tautan HTML untuk browser dan User-Agent Googlebot pada enam URL lokal termasuk 404. Hasil ini mewakili checkout dan fixture yang diperiksa. Pemeriksaan log akses dan data CMS production masih Pending.
- Backlink historis, daftar URL spam selain URL asal snapshot, Search Console Links, Manual Actions, dan Security Issues berstatus Blocked. Belum ada ekspor atau otorisasi properti. Tautan profil publik dan direktori lokal yang ditemukan hanya dipakai sebagai bukti penelusuran brand.

## Penanganan URL historis

| Bukti dan kondisi | Respons |
| --- | --- |
| Root historis sekarang merupakan beranda toko resmi yang sah | Pertahankan canonical beranda dan konten toko. Setelah Phase 2, bandingkan HTML saat ini dengan snapshot bertanggal dan periksa URL di Search Console. |
| URL spesifik lama terkonfirmasi sebagai spam tanpa halaman pengganti | 404 melalui fallback Laravel, atau 410 untuk daftar URL yang sengaja ditarik dan telah disetujui. Biarkan crawler membaca status tersebut. |
| URL lama merupakan halaman toko sah dengan pengganti setara | 301 langsung ke URL pengganti yang benar-benar ekuivalen. Pastikan target merespons 200 dan canonical-nya konsisten. |
| URL belum terkonfirmasi | Simpan URL, host, waktu, sumber, respons teramati, dan keputusan secara terpisah. Tunda aturan khusus sampai ada bukti. |

Ambil daftar historis dari ekspor Links dan Page Indexing, log akses yang diotorisasi, serta indeks arsip ketika dapat diakses. Bandingkan sumber, jenis halaman, dan anchor text. Ajukan peninjauan hanya ketika Search Console benar-benar melaporkan tindakan manual atau masalah keamanan dan sebabnya telah diselesaikan. Pertimbangkan disavow sesuai kriteria Google bila ada jumlah tautan manipulatif yang material dan tindakan manual aktual atau risiko yang dapat didukung dengan bukti. [Kebijakan spam Google](https://developers.google.com/search/docs/essentials/spam-policies), [status crawl dan soft 404](https://developers.google.com/search/docs/crawling-indexing/troubleshoot-crawling-errors/), dan [kriteria disavow](https://support.google.com/webmasters/answer/2648487).

## Pemetaan intent dan kata kunci

Prioritas bersifat kualitatif berdasarkan kecocokan produk, lokasi, dan tipe situs yang muncul dalam penelusuran. Pencarian lokal memunculkan profil sosial toko dan direktori, serta toko spesialis olahraga seperti Mega Sport di Purbalingga. Kueri produk generik juga bersaing dengan situs merek dan penjual nasional. Urutan ranking, volume pencarian, jumlah pencarian bulanan, dan CTR belum tersedia. [Profil resmi terhubung Purwokerto](https://linktr.ee/planetshoespwt.id), [direktori lokal Purwokerto](https://visitpurwokerto.com/toko-sepatu-planet-shoes-purwokerto/), [publikasi Mega Sport](https://www.youtube.com/watch?v=Jp26jRARhJA), dan [direktori merek Ortuseight](https://www.ortuseight.com/id/find-store).

| Prioritas | Intent | Kata kunci | Halaman dan arah internal link |
| --- | --- | --- | --- |
| 1 | Navigasi merek | Planet Shoes Purwokerto, Planet Shoes Purbalingga | Beranda `/` sebagai identitas toko dengan tautan ke `/cabang#purwokerto` dan `/cabang#purbalingga`. |
| 1 | Kunjungan lokal | Toko sepatu Purwokerto, toko sepatu Purbalingga | `/cabang` saat ini mencakup kedua lokasi. Dua halaman cabang mandiri merupakan kandidat berikutnya jika NAP serta konten tiap lokasi sudah disetujui. Fragmen pada halaman tunggal membantu navigasi. |
| 1 | Transaksi kategori | Toko sepatu running, toko sepatu futsal | `/katalog?category=Sepatu%20Running` dan `/katalog?category=Sepatu%20Futsal` untuk cabang utama jika berisi produk. Cabang sekunder memakai query `cabang` saat kategori tersedia. Tautkan dari beranda/kategori ke daftar dan dari PDP ke breadcrumb kategori. |
| 2 | Eksplorasi katalog | Toko sepatu olahraga, toko perlengkapan olahraga | `/katalog` dan `/kategori`. Prioritaskan kategori yang memiliki inventaris aktif seperti bola, kaos kaki atau tas saat data produk mendukung. |
| 2 | Merek dan transaksi | Nama brand + sepatu olahraga/running/futsal | `/brand?brand={nama}`, sesuai koleksi aktual. Tautkan produk dari direktori merek dan kategori relevan. |
| 2 | Produk dan varian | Brand + model + cabang/ukuran jika relevan | PDP `/produk/{slug}` atau canonical bercabang. Pertahankan nama, varian, harga, stok, alt foto, CTA, dan breadcrumb dari data yang sah. |

### Audit NAP dan Google Business Profile

Nama dan alamat cabang tersedia dalam `BranchSeeder` serta tabel `branches`. Dalam fixture, JSON-LD mengambil data cabang yang aktif dan memakai konfigurasi SEO atau metadata statis sebagai fallback. Kartu cabang masih memakai tampilan lokasi dan tautan kontak statis. Alamat Purwokerto yang dipublikasikan direktori menyebut Glempang dan Purwokerto Lor, sementara detail jalan memakai penulisan yang tidak identik dengan seeder. Telepon Purbalingga, jam khusus hari libur, status kepemilikan serta kelengkapan profil kedua cabang masih Blocked. Konfirmasi nama, alamat lengkap, nomor cabang, pin, kategori utama, jam operasional dan tautan situs dari dashboard masing-masing sebelum menyelaraskan data di seluruh permukaan. [Google Business Profile tentang peringkat lokal](https://support.google.com/business/answer/7091).

## Gate dan checklist production

1. Konfirmasi normalisasi resmi dan deployment build Phase 1. Catat waktu, commit, dan target environment.
2. Periksa TrustPositif secara resmi. Verifikasi A/AAAA/CNAME yang berlaku, HTTPS, sertifikat dan redirect HTTP/www ke HTTPS apex dari jaringan normal yang sebelumnya terdampak.
3. Ulangi crawl sitemap aktual, robots, canonical, robots header, media/OG, pagination, cabang, checkout, akun, dan admin. Pastikan endpoint publik merespons 200 dan URL nonpublik terproteksi. Gunakan Live URL Test untuk akses Googlebot.
4. Verifikasi properti domain Search Console dan audit Page Indexing, Crawl Stats, Sitemaps, Manual Actions, Security Issues, dan Core Web Vitals. Bandingkan canonical yang dinyatakan dengan canonical pilihan Google.
5. Validasi sitemap sebelum submit ulang. Inspeksi beranda, direktori kategori, halaman cabang, dan sampel katalog/PDP kedua cabang. Ajukan indexing seperlunya satu kali per URL prioritas dengan akses dan persetujuan pemilik.
6. Untuk perubahan production yang diperlukan, gunakan `fix/production-seo-recovery` dan PR terpisah. Simpan alasan, bukti sebelum/sesudah, dan cakupan data. [Panduan sitemap](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap), [permintaan recrawl](https://developers.google.com/search/docs/crawling-indexing/ask-google-to-recrawl), dan [Core Web Vitals](https://developers.google.com/search/docs/appearance/core-web-vitals).

## Monitoring dari hari normalisasi dan deployment

| Hari | Pengecekan | Data yang disimpan |
| --- | --- | --- |
| 7 | Akses ISP, robots, sitemap, Live Test dan kategori URL historis | Uptime, HTTP, tanggal last crawl, canonical pilihan Google jika tersedia, status sitemap dan keamanan. |
| 14 | Bandingkan URL diindeks dan pengecualian tiap template | Indexed pages, alasan exclusion, crawl requests, 4xx/5xx dan sampel URL prioritas. |
| 30 | Baseline organik, lokal dan CWV awal | Impressions, clicks, CTR, average position per query/halaman/perangkat, Organic Search dan konversi yang sudah sah dicatat, metrik GBP bila tersedia. Laporkan CrUX LCP/INP/CLS p75 bila datanya cukup. |
| 60 | Bandingkan jendela 28 hari sebanding dan segmentasi brand/non-brand | Perubahan impressions, clicks, CTR dan posisi, cakupan kategori, performa Purwokerto/Purbalingga, kontribusi Maps/GBP serta status URL historis. |
| 90 | Evaluasi pemulihan dan reprioritasi berdasarkan data | Tren kesenjangan index, query lokal utama, Organic Search dan konversi, keputusan konten/cabang atau perbaikan teknis dengan pemilik. |

Gunakan label Blocked saat akses belum diberikan dan Not Tested untuk pengecekan yang belum dijalankan. Simpan ekspor Search Console per tanggal dan segmen. Catat sumber serta rentang tanggal setiap perbandingan. Permintaan indexing dan peninjauan dicatat agar tidak diulang tanpa alasan.
