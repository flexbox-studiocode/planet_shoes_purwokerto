# Baseline Audit — GPS/Map, Chatbot Grounding & Biteship Origin

**Tanggal Audit:** 30 Desember 2026
**Branch Aktif:** `feature/brand-address-map-instant-delivery` (fast-forward dari `04091df` ke `8062d68`)
**Lingkungan Lokal:** `http://planet_shoes_purwokerto.test/` (PHP 8.4.28, Laravel 13, MySQL 8.4 via Lerd, Node 22.24.0, Vite 7.3.8)
**Production:** `https://planetshoes.id/` (**tidak disentuh**)

---

## 1. Kondisi Git & Struktur Awal

- `git branch --show-current`: `feature/brand-address-map-instant-delivery`
- `git rev-parse HEAD`: `8062d68e83562f3b61ac0e5685b74132b5cf39be` (`Merge pull request #116 from flexbox-studiocode/fix/seo-production-readiness`)
- `feature/brand-address-map-instant-delivery` sebelumnya berada di `04091df` (strict ancestor dari `main` `8062d68`) dan di-fast-forward ke `8062d68` tanpa force-push.
- Vite entry points aktual (`vite.config.js`):
  - `resources/css/app.css`, `resources/css/profile.css`, `resources/css/admin.css`
  - `resources/js/app.js` (memuat `storefront.js`, yang mengekspor lazy loader `window.__PLANET_SHOES_MAP_PICKER__ = () => import('./map-picker.js')` pada halaman `checkout`), `resources/js/account-hub.js` (mengimpor `map-picker.js` pada `/akun`), `resources/js/admin.js`, `resources/js/ai-chat.js`, `resources/js/error-language.js`.
- Library `leaflet` **belum terpasang** di `package.json`; map picker eksisting (`resources/js/map-picker.js`) menggunakan renderer slippy-tile manual.

---

## 2. Temuan Root Cause Sebelum Perbaikan

### Masalah 1 — Peta Alamat Gagal di Desktop (HTTP 403 / OSM Access Blocked)
1. **Tile Server Hardcoded ke Public Volunteer OSM**:
   - `resources/js/map-picker.js:153` menulis langsung `https://tile.openstreetmap.org/${z}/${wrappedX}/${y}.png` tanpa konfigurasi server terpusat (`config/maps.php` tidak ada).
2. **Header `Referrer-Policy: no-referrer` pada Rute Sensitif**:
   - `app/Http/Middleware/SecurityHeaders.php:28-45` menetapkan `Referrer-Policy: no-referrer` pada `/akun*` dan `/checkout*`. Request browser desktop tanpa `Referer` + pelanggaran kebijakan tile volunteer OSM menyebabkan CDN Varnish OSM mengembalikan header `x-blocked: Access denied. See https://operations.osmfoundation.org/policies/tiles/` dengan gambar PNG `403 Access blocked` (6.725 byte, bahkan dikirim dengan HTTP 200 sehingga event `img.onerror` tidak menangkapnya).
3. **CARTO Tanpa API Key Juga Tidak Layak**:
   - Probe langsung ke `https://a.basemaps.cartocdn.com/rastertiles/voyager/15/26327/17060.png` mengembalikan gambar watermark `API KEY REQUIRED` (2.049 byte).
4. **Tidak Ada Adapter Provider, Lifecycle Leaflet, dan Fallback Error UI**:
   - Ketika tile gagal dimuat, `.ps-map-tile.is-fallback` hanya menyembunyikan gambar (`opacity: 0`) tanpa notifikasi ke pengguna, tanpa penanganan status 403/404/429/500/offline/timeout, dan tanpa `invalidateSize()` berbasis Leaflet saat modal terbuka atau viewport berubah ukuran.

### Masalah 2 — GPS Permission UX Mobile & Desktop
1. **Header `Permissions-Policy` Memblokir Geolocation**:
   - `app/Http/Middleware/SecurityHeaders.php:24-26` menetapkan `Permissions-Policy: camera=(), microphone=(), geolocation=()` pada **seluruh** halaman termasuk `/akun` dan `/checkout`. Ini memblokir `navigator.geolocation` di browser modern sebelum prompt izin muncul.
2. **Tidak Ada Layar Penjelasan Izin (Permission Explainer)**:
   - Di `resources/js/account-hub.js:596`, `resources/views/checkout.blade.php:852`, dan `resources/js/map-picker.js:419`, klik `Gunakan Lokasi Saya` langsung memanggil `navigator.geolocation.getCurrentPosition()` tanpa dialog penjelasan tujuan lokasi terlebih dahulu (`Lanjutkan dan Izinkan Lokasi` / `Batal`).
3. **Konfigurasi & Akurasi GPS**:
   - Timeout saat ini `12000` ms (target `15000` ms).
   - Saat akurasi rendah (`> 150 m`), hanya teks peringatan yang tampil tanpa tombol aksi eksplisit `Coba GPS Lagi` dan `Tentukan Manual di Peta`.
   - Di `account-hub.js:607-611`, koordinat GPS langsung ditulis ke input form sebelum pengguna menekan `Konfirmasi Lokasi` pada dialog peta.

### Masalah 3 — Chatbot Tidak Branch-Grounded & Potensi Halusinasi
1. **Seluruh Query Katalog Chatbot Mengabaikan `BranchContext`**:
   - `app/Services/Chatbot/ChatbotToolService.php`: `searchProducts()`, `getProductDetail()`, `checkProductStock()`, `getProductVariants()`, dan `getActivePromotions()` men-query `Product::query()->public()` dan `Promotion::query()->active()` secara global **tanpa** `->forBranch($branch)`.
   - `app/Services/Chatbot/ChatbotFallbackEngine.php`: `productDiscovery()`, `productRecommendation()`, `productSearch()`, `productDetail()`, `productPrice()`, `productStock()`, `productVariant()`, `brandSearch()`, `productsForActivity()`, dan `findProduct()` semuanya query global **tanpa** `->forBranch($branch)`.
   - `app/Services/Chatbot/ChatbotService.php`: `productCards()` men-query `Product::query()->public()->whereIn('id', $ids)` **tanpa** branch scope; `systemPrompt()` tidak memuat cabang aktif maupun guardrail anti-branch-tampering; `reply()` tidak meneruskan `Branch` dari `BranchContext` ke engine maupun tool.
2. **Info Pengiriman Chatbot Hardcoded & Tidak Branch-Aware**:
   - `ChatbotToolService::getShippingInformation()` mengembalikan daftar statis `['JNE', 'J&T', 'SiCepat', 'AnterAja', 'Instant Planet Shoes']`, yang tidak cocok dengan kurir aktual (`GrabExpress`, `J&T Express`, `JNE`, `J&T Cargo`) dan tetap menyebut `Instant Planet Shoes` meski pelanggan berada di cabang Purbalingga.
3. **Pesan Tidak Ditemukan & Stok Habis Belum Menyebut Konteks Cabang / Error Tool**:
   - Ketika produk tidak ditemukan pada cabang aktif, pesan belum menyebut nama cabang aktif.
   - Ketika tool atau DB error pada path LLM, belum ada isolasi error yang eksplisit agar LLM tidak mengubah kegagalan tool menjadi klaim stok habis/produk tidak ada.
   - Tidak ada proteksi eksplisit terhadap prompt injection yang meminta perubahan cabang / pengabaian branch scope.

### Masalah 4 — Biteship Origin Configuration (`koordinat asal wajib`)
1. **Root Cause Data Cabang di Database Eksisting**:
   - Migration `2026_12_22_000001_add_branch_coordinates.php` menambahkan kolom `branches.latitude` dan `branches.longitude` sebagai `nullable` **tanpa backfill data**.
   - Migration `2026_12_31_000004_add_instant_delivery_operations_schema.php` hanya memperbarui `instant_delivery_enabled` dan `instant_eta_text`, **tidak** mem-backfill `latitude`, `longitude`, `code`, maupun `address`.
   - Akibatnya, database yang menjalankan `php artisan migrate` tanpa menjalankan `BranchSeeder` (seperti terlihat pada database lokal `planet_shoes` yang masih memiliki `address: ""` dan tanpa koordinat, atau lingkungan staging/prod yang bermigrasi bertahap) memiliki `branches.latitude = NULL` dan `longitude = NULL`.
   - `Branch::shippingOrigin()` mengembalikan `latitude: null, longitude: null` (karena sengaja tidak fallback ke global env), sehingga `BiteshipProvider::rates()` melempar `ShippingUnavailableException('Biteship belum dikonfigurasi lengkap: koordinat asal wajib.')` langsung ke UI checkout pelanggan!
2. **Kelemahan Validasi Origin & Fallback Alamat Tujuan**:
   - `ShippingService::originFor()` masih jatuh ke `config('shipping.origin')` bila `$branch` tidak ditemukan (meski cart memiliki `branch_id`), dan tidak memvalidasi rentang numerik koordinat (`-90..90`, `-180..180`).
   - `BiteshipProvider::rates()` melempar pesan konfigurasi internal mentah ke pelanggan ketika koordinat asal kosong/invalid (seharusnya log detail internal di server dan tampilkan pesan aman ke pelanggan, atau fallback aman bila valid).
   - Ketika pelanggan tidak mengisi koordinat GPS maupun `postal_code` di form checkout, `CheckoutController::shippingRates()` belum mencoba melengkapi `postal_code` dari tabel `villages` yang sudah dipilih di rantai wilayah (`province -> regency -> district -> village`), sehingga kurir reguler Biteship bisa gagal padahal wilayah administratif sudah lengkap.
   - `BiteshipProvider::rates()` hanya mengirim `origin_latitude`/`origin_longitude` tanpa `origin_postal_code` (padahal Biteship mendukung keduanya dan `origin_postal_code` tersedia dari `Branch::shippingOrigin()`).

---

## 3. Baseline Pengujian Sebelum Perubahan

| Suite | Status Baseline | Catatan |
|---|---|---|
| `npm test` | **PASS (231/231)** | 848ms |
| `npm run build` | **PASS** | 46 modul Vite (1.56s) |
| `vendor/bin/pint --test` | **FAIL (43 file legacy)** | Termasuk `doit.id-module/` dan file lama di luar scope |
| `vendor/bin/phpunit --stop-on-failure` | **1 FAIL di 387/618** | `EmailLinkAuditTest` sensitif terhadap `APP_URL` worktree karena `welcome.blade.php` memakai `route()` sementara tes mengubah `config('app.url')` tanpa `URL::forceRootUrl` |
