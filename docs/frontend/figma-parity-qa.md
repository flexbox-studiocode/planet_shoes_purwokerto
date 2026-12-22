# Audit Paritas Figma & Visual QA — Planet Shoes

Tanggal audit: 22 Desember 2026
Branch kerja: `codex/figma-frontend-parity`
Base branch: `origin/main` (`cbae572`)
Sumber desain: [Figma Planet Shoes (`WRIPRKhhZwSr1NxxEvVTCR`)](https://www.figma.com/design/WRIPRKhhZwSr1NxxEvVTCR/Planet-Shoes?node-id=0-1&m=dev)

## 1. Ringkasan Pengerjaan per Tahap

| Tahap | Fokus | Implementasi Utama | Referensi Commit |
| --- | --- | --- | --- |
| 1 | Homepage & slider kategori | Penyelarasan rail kategori (23 kategori), scrollbar interaktif desktop, grid 2 kolom mobile, font Inter lokal (`400`/`500`), panel pencarian mobile `.assistant-panel` gelap `#171717`, penyederhanaan `.about` mobile, serta highlight warna default tile pertama `.social-grid`. | `973c960`, `62d7a49`, commit `fix(home)` |
| 2 | Product card, rating, warna, & jumlah terjual | Metadata kartu produk (`rating`, swatch warna dari `ProductVariant`, jumlah terjual), pencegahan overlap antara swatch dan metrik, serta penyesuaian spacing kartu mobile. | `973c960`, `62d7a49` |
| 3 | Katalog & detail produk | Sinkronisasi navigasi brand/katalog, tampilan awal katalog SSR (`catalog-initial.blade.php`), quick-view foto `#photo-dialog`, dan penyesuaian kontrol mobile drawer/cabang. | `973c960`, `62d7a49` |
| 4 | Keranjang, checkout, & pembayaran | Pratinjau voucher pada checkout (termasuk mode tamu), invalidasi otomatis saat kode diubah/tidak valid, dan route pratinjau promosi di `routes/web.php`. | `7ad8e91` |
| 5 | Tracking pesanan | Penyajian detail pengiriman, riwayat tracking, badge status, tautan tracking kurir, dan nomor resi yang dapat disalin pada `orders/show.blade.php`. | `7ad8e91` |
| 6 | Akun pelanggan | Pembaruan navigasi dan cakupan terjemahan ID ↔ EN untuk kontrol baru dan status tracking pada `resources/js/language.js`. | `2d10b32` |
| 7 | Profil toko, event, & bantuan | Menampilkan jam operasional, lokasi cabang, detail kontak, serta informasi event yang dikonfigurasi pada `about`, `contact`, `managed-event`, `storehours`, dan `storelocations`. | `4e536c6` |
| 8 | Dashboard Admin (Member) | Ringkasan keanggotaan aktif/nonaktif, filter status, pencarian member berdasarkan nama/email/telepon/`#id` akun, serta penambahan test fitur `test_member_list_uses_existing_membership_status_and_search`. | `c6d6a5e`, commit `fix(admin)` |
| 9 | Visual QA seluruh frame, dokumentasi, & PR | Capture dan perbandingan 146 frame Figma vs render website aktual, recapture 5 frame terdampak perubahan akhir (`25:110`, `25:572`, `25:11161`, `25:11940`, `25:12984`), verifikasi build + unit + feature + Playwright tests. | Commit `docs(qa)` |

## 2. Cakupan Visual QA 146 Frame Figma

Referensi Figma diekspor ke lingkungan QA lokal dan dibandingkan terhadap render website aktual (`http://127.0.0.1:8794`, PHP `8.4.15`, database SQLite uji terisolasi `database/figma-qa.sqlite` yang dihapus setelah QA selesai).

| Section | Jumlah Frame | Papan Perbandingan |
| --- | ---: | --- |
| `01` Desktop — Beranda & alur utama | 16 | [section-01.jpg](figma-parity-qa/section-01.jpg) |
| `02` Desktop — Katalog & alur belanja | 27 | [section-02.jpg](figma-parity-qa/section-02.jpg) |
| `03` Desktop — Akun pelanggan | 8 | [section-03.jpg](figma-parity-qa/section-03.jpg) |
| `05` Admin & tablet (`1024px`) | 30 | [section-05.jpg](figma-parity-qa/section-05.jpg) |
| `06` Mobile — Alur utama (`390px`) | 20 | [section-06.jpg](figma-parity-qa/section-06.jpg) |
| `07` Mobile — Katalog & panel filter | 8 | [section-07.jpg](figma-parity-qa/section-07.jpg) |
| `08` Mobile — Akun & layanan | 20 | [section-08.jpg](figma-parity-qa/section-08.jpg) |
| `09` Mobile — Kondisi khusus | 6 | [section-09.jpg](figma-parity-qa/section-09.jpg) |
| `10` Mobile — Menu samping ID & EN | 6 | [section-10.jpg](figma-parity-qa/section-10.jpg) |
| `11` Mobile — Alternatif ringkas | 5 | [section-11.jpg](figma-parity-qa/section-11.jpg) |
| **Total** | **146** | [frame-comparison.json](figma-parity-qa/frame-comparison.json) |

5 fragmen referensi non-halaman dikecualikan sesuai `frame-comparison.json`: `463:2413`, `463:2418`, `463:2462`, `463:2465`, `463:7201`.

### Ringkasan Metrik Perbandingan

- `frames`: **146**
- `render_errors`: **0** (`[]`)
- `overflow_frames`: **0**
- `broken_image_frames`: **0**
- `median_overlap_difference_pct`: **21.77%** (deskriptif; data contoh, jumlah produk, nominal, dan tinggi halaman aktual berbeda dari mockup Figma)
- `median_first_viewport_difference_pct`: **16.52%**

### Sorotan Bukti Visual Utama

| Tampilan | Artefak | Hasil Inspeksi |
| --- | --- | --- |
| Homepage Desktop (`1280px`) | [homepage-desktop.jpg](figma-parity-qa/homepage-desktop.jpg) | Tile pertama `.social-grid` tampil berwarna dengan border `#ffea00` secara default; rail kategori, kartu produk, community banner, search panel, about, bantuan, dan footer sejajar tanpa overflow. |
| Homepage Mobile (`390px`) | [homepage-mobile.jpg](figma-parity-qa/homepage-mobile.jpg) | Panel pencarian `.assistant-panel` tampil dalam grid 2 kolom `#171717`; `.about-motto` dan `.about-storefront` disembunyikan rapi di mobile; kartu produk & grid kategori bersih tanpa tumpang tindih. |
| Tracking Pesanan Desktop | [tracking-desktop.jpg](figma-parity-qa/tracking-desktop.jpg) | Stepper status, badge aksen kuning, tombol tracking kurir, resi yang dapat disalin, ringkasan pesanan, dan riwayat pengiriman tampil rapi. |
| Admin Member (`1200px`) | [member-admin.jpg](figma-parity-qa/member-admin.jpg) | Ringkasan total/aktif member, kolom pencarian nama/ID/email, filter status aktif/nonaktif, kolom `ID akun` (`#1`), dan peringatan transparan skema benefit tampil tanpa error. |
| Targeted Viewport & Checkout | [category-1280.jpg](figma-parity-qa/category-1280.jpg), [category-390.jpg](figma-parity-qa/category-390.jpg), [product-1280.jpg](figma-parity-qa/product-1280.jpg), [product-390.jpg](figma-parity-qa/product-390.jpg), [guest-checkout.jpg](figma-parity-qa/guest-checkout.jpg) | Diuji melalui `tests/Browser/figma-parity.mjs` pada lebar `320`, `390`, `430`, `1280`, dan `1440px`. |

## 3. Hasil Pengujian Otomatis

| Perintah / Suite | Hasil |
| --- | --- |
| `npm run build` | **PASS** (`vite build`, exit `0`, `4.31s`) |
| `npm test` (`tests/Frontend/*.test.mjs`) | **101 / 101 PASS** (`fail: 0`, `1962.9ms`) |
| `npm run build:vercel` | **PASS** (exit `0`, prerender `dist/` lengkap) |
| `npm run test:vercel` (`tests/Smoke/prerender-dist.mjs`) | **1 / 1 PASS** |
| `npm run test:smoke` (`tests/Smoke/preview-http.mjs`) | **1 / 1 PASS** |
| `vendor/bin/phpunit` (PHP `8.4.15`, `DB_CONNECTION=sqlite`, `DB_DATABASE=planet_shoes_testing`) | **132 / 132 PASS** (`542.625` assertions, `01:06.149`) |
| `tests/Browser/figma-parity.mjs` (`320`, `390`, `430`, `1280`, `1440px` + guest voucher checkout) | **PASS** (`errors: []`, `overflow: 0` di seluruh lebar, `categoryCount: 23`, `rating: 4.5`) — lihat [targeted-results.json](figma-parity-qa/targeted-results.json) |
| Recapture 5 frame terdampak (`25:110`, `25:572`, `25:11161`, `25:11940`, `25:12984`) | **5 / 5 PASS** (total `146`, `errors: 0`, `ov: 0`) |

## 4. Catatan Fitur yang Bergantung pada Skema Backend

- **Benefit & Hadiah Member Admin (`/admin/members`):** Daftar member aktif/nonaktif dan pencarian nama/email/telepon/`#id` sudah terhubung ke model `Customer`. Aturan diskon eksklusif, kelayakan, riwayat alokasi, serta hubungan stok hadiah aksesoris tetap ditandai secara jujur sebagai fitur yang membutuhkan skema backend khusus tanpa simulasi penyimpanan fiktif.
- **Pencarian/Asisten Beranda:** Panel pencarian beranda mempertahankan fungsi pencarian produk nyata (`+ Cari Produk`) tanpa klaim chatbot AI fiktif.
- **Peta Pengiriman Tracking:** Jika provider tidak menyediakan peta langsung, halaman menampilkan kartu tautan resmi `Buka tracking kurir` dan informasi resi yang tersimpan pada pesanan.
