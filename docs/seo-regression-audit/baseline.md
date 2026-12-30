# Baseline SEO Phase 1 sebelum perbaikan

Audit dimulai 30 Desember 2026 WIB pada `origin/main` di `9e3a7516488b265ae49b1832acd3475ad5d9b116`. Fixture memakai Laravel, PHP 8.4.15, MySQL 8.4.3, aset hasil build, dua cabang dan 23 produk sintetis. HTTP mengirim header Host produksi hanya ke server loopback. Chrome membuka proxy gzip loopback. Bukti pra-perubahan disimpan di folder `before`.

## Temuan terverifikasi sebelum perubahan

| ID | Prioritas | Bukti awal | Penyebab |
| --- | --- | --- | --- |
| SEO-01 | P1 | URL produk Purbalingga yang tercantum di sitemap merespons 404 tanpa sesi. Saat parameter `cabang=purbalingga` diberikan, halaman merespons 200 dengan canonical yang kembali ke URL 404. Pengujian browser lama berhenti pada asersi sitemap ini. | Commit infrastruktur cabang `22604f3` membatasi katalog/PDP pada cabang aktif. Sitemap, canonical dan JSON-LD masih menyusun path produk tanpa konteks cabang. |
| SEO-02 | P1 | `/katalog?category=Sepatu%20Trail%20Run` menjawab 200 dan dapat diindeks dengan 0 kartu SSR saat satu-satunya produk kategori berada di cabang lain. `/brand?brand=Ortuseight` memakai metadata Ortuseight sambil menyajikan kartu merek default. | Keanggotaan kategori/merek dalam sitemap dan SEO ditentukan secara global. Koleksi SSR memakai cabang aktif dan fallback merek. |
| SEO-03 | P1 | GET `/katalog?page=2` dengan Host `www.planetshoes.id` memberi 200 dan noindex. | Kelas dari `3c622ac` belum terdaftar di bootstrap dan tidak menggunakan pembandingan host request. |
| SEO-04 | P2 | Tautan beranda `/katalog?category=Running` memberi paginasi SSR kosong dan canonical ke katalog umum. | Tautan memakai label presentasi, sedangkan data bernama `Sepatu Running`. |
| SEO-05 | P2 | REST GET `/produk/{slug}/ulasan` dan `/chatbot/status` merespons 200 tanpa `X-Robots-Tag`. | Rute JSON ini tidak melewati renderer storefront dan belum masuk kebijakan middleware noindex. |
| SEO-06 | P2 | Judul JSON-LD/SSR untuk brand diganti dari JavaScript di `brands.js` ketika query merek tersedia. | Logika judul lama yang dipakai preview juga berjalan di Laravel. |
| SEO-07 | P3 | Image sitemap masih memancarkan `image:title`. | Output dan kontrak pengujian lama mempertahankan elemen yang sudah dihentikan oleh Google Images. |
| SEO-08 | P2 | NAP pada kartu cabang, footer, dan JSON-LD berasal dari gabungan teks Blade, tabel cabang dan fallback SEO. | Sumber data bercampur. NAP produksi dan GBP belum tersedia untuk konfirmasi, sedangkan perubahan konten yang terlihat memerlukan persetujuan. |
| SEO-09 | P0 eksternal | Pemblokiran historis tercatat di laporan domain repo. Wayback Availability mengembalikan timestamp `20250120042348`, URL `http://www.planetshoes.id/`, dan status snapshot 200. Pengambilan isi dan CDX mendapat HTTP 429. | Alasan resmi dan konten arsip memerlukan bukti akses, laporan Komdigi, atau ekspor pemilik. |
| SEO-10 | P2 | URL katalog `?page=99999` memberi 200 dan `noindex, follow` dengan 0 kartu. | Kebijakan koleksi lama memang memisahkan URL tidak sah melalui noindex. Perubahan status harus mempertimbangkan fallback katalog dan kontrak lama. |

Rujukan historis ada di `docs/frontend/seo-baseline-102.md` dan `docs/frontend/advanced-seo-audit-report.md`. Skor historis berasal dari checkout, ukuran dataset, dan kondisi runtime lain. Angka sebelum dan sesudah pada Phase 1 memakai pengujian ulang dari fixture ini.

- [Google Search Central tentang struktur URL e-commerce](https://developers.google.com/search/docs/specialty/ecommerce/designing-a-url-structure-for-ecommerce-sites)
- [Google Search Central tentang canonical](https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls)
- [Google Search Central tentang image sitemap](https://developers.google.com/search/docs/crawling-indexing/sitemaps/image-sitemaps)
- [Google Search Central tentang pengendalian pengindeksan](https://developers.google.com/search/docs/crawling-indexing/block-indexing)
