# Final QA — GPS/Map, Chatbot Grounding & Biteship Origin Recovery

**Tanggal:** 31 Desember 2026
**Branch:** `feature/brand-address-map-instant-delivery`
**Production:** Tidak diakses atau diubah

## Ringkasan Hasil

| Area | Status | Bukti / batasan |
|---|---|---|
| Root cause peta 403 | **PASS** | Tile OSM volunteer sebelumnya dipakai langsung; kebijakan tile server memblokir aplikasi ini. Pada respons tertentu halaman blokir tampak seperti image, sehingga `img.onerror` tidak cukup untuk mendeteksinya. Header `Referrer-Policy: no-referrer` pada halaman akun/checkout juga menghilangkan referrer. |
| Provider peta | **PARTIAL** | Leaflet memakai Esri ArcGIS World Street Map, dengan attribution dan konfigurasi provider terpusat. Tile berhasil diambil dari browser QA. [Item resmi Esri](https://www.arcgis.com/sharing/rest/content/items/3b93337983e9436f8db950e38a8629af?f=pjson) menandai World Street Map raster ini dalam mature support dan dijadwalkan pensiun Desember 2029; [World Basemap v2](https://basemaps.arcgis.com/arcgis/rest/services/World_Basemap_v2/VectorTileServer?f=pjson) adalah vector tile layer baru, bukan drop-in XYZ raster untuk adapter saat ini. Hak penggunaan komersial, kuota, dan cakupan akun Esri Planet Shoes belum diverifikasi. |
| Peta desktop | **PASS** | Chromium lokal, 1280×720, 1366×768 @125%, 1440×900 @150%, dan 1920×1080: masing-masing 6 tile HTTP 200, 0 HTTP 403, 0 request ke `tile.openstreetmap.org`, tidak ada error inisialisasi. |
| Peta mobile | **PASS** | Chromium viewport 390×844: 6 tile HTTP 200, tidak ada 403 dan tidak ada horizontal overflow. Ini emulasi viewport, bukan pengujian perangkat fisik. |
| Izin GPS | **PASS** | Explainer berbahasa Indonesia ditampilkan; Batal tidak mengubah koordinat; izin browser dan koordinat GPS dimock; input baru tersimpan setelah pengguna menekan “Konfirmasi Lokasi”. Pada HTTP `.test`, UI menjelaskan kebutuhan HTTPS. GPS fisik tidak diuji. |
| Persistensi alamat | **PASS** | Uji order memastikan koordinat alamat tujuan masuk ke snapshot pengiriman dan tetap sama meski alamat tersimpan diedit kemudian. |
| Grounding cabang chatbot | **PASS** | Feature tests memverifikasi cabang aktif berasal dari server, prompt/body tidak dapat mengganti cabang, dan produk cabang lain tidak bocor pada pencarian maupun kartu produk. |
| Akurasi produk, harga, stok | **PASS** | Uji database mencakup harga/stok yang berbeda per cabang, ukuran, katalog kosong, produk arsip, dan respons aman saat provider/tool gagal. Jawaban faktual di jalur yang diuji berasal dari data katalog server. |
| Origin Biteship | **PASS — mock** | Migration idempoten mengisi kode, alamat kosong, serta koordinat cabang yang kosong/tidak valid tanpa menimpa nomor telepon/jam operasional atau koordinat valid admin. Uji memverifikasi origin PUR/PBG dan penolakan fallback lintas cabang/global. |
| Tarif Biteship | **PASS — mock + sandbox; production BLOCKED** | `Http::fake` memverifikasi payload origin, postal code wilayah sebagai fallback, area lookup, dan kegagalan upstream tanpa tarif palsu. Satu request tarif langsung ke API Biteship sandbox (key test) untuk paket sintetis dan alamat uji menghasilkan 5 pilihan: JNE REG Rp90.000, JNE JTR Rp400.000, JNE YES Rp130.000, J&T EZ Rp70.000, dan J&T JND Rp130.000. Tidak ada order/transaksi dibuat. Key live dan verifikasi origin/kurir merchant produksi tidak dilakukan. |
| Instant Planet Shoes | **PASS — regression tests** | Matriks checkout menguji PUR/PBG dengan/tanpa koordinat GPS; instant hanya tersedia untuk PUR yang memenuhi radius/konfigurasi, tidak dikirim sebagai kode kurir Biteship, dan tarif instant tetap tersedia saat provider kurir gagal. Pengantaran nyata tidak dilakukan. |
| Checkout regression | **PASS** | Semua 643 PHPUnit tests lulus; termasuk validasi koordinat tujuan, postal fallback, snapshot ongkir, dan cabang. |
| Security review | **PASS untuk kontrol yang diuji; bukan pentest produksi** | API key privat peta tidak dirender ke JavaScript; koordinat/geocode divalidasi; endpoint tile dan reverse-geocode dibatasi laju; cabang chatbot dan kepemilikan order dibatasi server-side; origin shipping diambil dari cabang cart, bukan input pelanggan; uji menolak harga/rate palsu. Tidak ada pengujian destruktif atau akses production. |

## Pengujian

| Perintah | Hasil |
|---|---|
| `composer test` | **PASS** — 643 tests, 545,688 assertions |
| `npm test` | **PASS** — 233 tests |
| `npm run build` | **PASS** — Vite build sukses; dua referensi aset lama tidak ditemukan saat build dan tetap diselesaikan saat runtime |
| `node tests/Browser/gps-map-chatbot-biteship-qa.mjs` | **PASS** — 9/9 skenario Chromium desktop/mobile |
| `npm run test:smoke` | **PASS** — 1/1 |
| `npm run test:vercel` | **PASS** — 1/1 |
| `composer audit` | **PASS** — tidak ada advisori |
| `npm audit` | **PASS** — 0 vulnerabilities |
| `vendor/bin/pint --test` | **PASS** — seluruh file PHP, termasuk DOIT module, sudah diformat; semua file PHP yang berubah telah diperiksa sintaksnya dan suite PHPUnit lulus setelah formatting |
| `php artisan test` | **N/A** — command tidak terdaftar pada aplikasi ini; `composer test` adalah skrip proyek yang menjalankan PHPUnit lengkap |

## Temuan Keamanan dan Batasan Tersisa

- Tile langsung Esri berhasil pada browser QA, tetapi entitlement penggunaan komersial, kuota, dan kebutuhan API key/referer restriction untuk produksi harus dipastikan dengan akun Planet Shoes. Config mendukung proxy dengan `MAPS_API_KEY` server-side dan public key terbatas domain bila provider mengharuskannya.
- Esri menandai raster World Street Map yang dipakai sebagai mature support dan pensiun pada Desember 2029. Sebelum tanggal itu, migrasikan adapter ke layanan map yang didukung dan entitlement-nya terkonfirmasi; World Basemap v2 yang ditemukan adalah vector tile, bukan endpoint raster yang bisa langsung dipasang ke Leaflet TileLayer.
- Esri menyatakan map item tersebut terikat Esri Master License Agreement. Browser QA hanya membuktikan tile tersedia dari jaringan/perangkat uji, bukan persetujuan legal untuk akun Planet Shoes atau kuota produksi. Jangan menganggap status item publik sebagai lisensi komersial tanpa batas.
- Browser QA menggunakan Chromium lokal, geolokasi/permission yang dimock, dan satu lingkungan tile/provider. Hasil ini tidak membuktikan perilaku semua browser, perangkat fisik, jaringan, atau ketersediaan tile global.
- Biteship diuji memakai HTTP fake dan satu request tarif sandbox yang berhasil. Tarif dan status ketersediaan production belum dibuktikan; jangan mengaktifkan layanan production sampai kredensial live, origin merchant, kurir, serta webhook diverifikasi.
- Pint memformat file legacy di luar scope agar `vendor/bin/pint --test` global lulus. Tidak ada perubahan fitur yang diniatkan; seluruh suite PHP, frontend, dan build dijalankan ulang setelah formatting.
- Perubahan lama lokal pada `package-lock.json` (penghapusan metadata `libc`) sengaja dipertahankan dan tidak dimasukkan ke commit fitur.
- Migration origin belum dijalankan pada production dan tidak mengubah konfigurasi production.

## Commit dan Push

Semua commit berikut sudah dipush secara fast-forward ke `feature/brand-address-map-instant-delivery`:

- `3ce7e71` — `fix(map): replace blocked commercial tile source and improve GPS picker`
- `ab12704` — `fix(chatbot): enforce branch-grounded product answers`
- `fe5d6de` — `fix(shipping): recover branch origins and preserve courier rates`
- `f50233f` — `test(qa): add map chatbot and shipping regression coverage`

Branch tidak di-merge ke `main`.
