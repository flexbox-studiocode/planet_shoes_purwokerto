# Laporan Audit Keamanan Akhir — Planet Shoes Multi-Cabang & Pengiriman (30 Desember 2026)

- **Repository**: `flexbox-studiocode/planet_shoes_purwokerto`
- **Branch**: `feature/brand-address-map-instant-delivery` (base `main`)
- **Lingkungan Uji**: Lokal (`http://planet_shoes_purwokerto.test/`, MySQL `planet_shoes_testing` / `planet_shoes`, PHP 8.4.28, Laravel 13)
- **Production**: **TIDAK DISENTUH** (`https://planetshoes.id/` aman, tidak ada destructive test di production)
- **Status Keamanan Keseluruhan**: **PASS — 0 Temuan Critical / High Terbuka**

---

## 1. Ringkasan Eksekutif

Audit keamanan dilakukan menyeluruh pada 17 vektor sesuai Milestone 12, mencakup perubahan profil pelanggan (`birth_date`), penghapusan alamat asinkron, GPS & Map Location Picker, pemisahan role admin 3 identitas (`Super Admin`, `Admin Purwokerto`, `Admin Purbalingga`), perpindahan cabang pelanggan, Instant Planet Shoes khusus Purwokerto, Instant Admin CMS, dan aktivasi J&T Cargo pada Biteship.

Semua temuan kritikal/tinggi yang ditemukan saat review awal dan selama implementasi telah ditutup dan diverifikasi oleh test otomatis (611 PHPUnit tests, 230 frontend unit/contract tests, 13 Playwright E2E desktop+mobile assertions, `composer audit`, dan `npm audit`).

---

## 2. Matriks Verifikasi 17 Vektor Keamanan

| # | Vektor Keamanan | Status | Mekanisme Pengamanan & Bukti Verifikasi |
|---|---|---|---|
| 1 | **Authentication** | **PASS** | Guard terpisah (`customer` vs `web` admin), session regeneration pada login/logout, email verification wajib pada route sensitif (`customer.verified`), throttling login customer (`20,1`) dan admin (`20,1`). |
| 2 | **Branch Isolation** | **PASS** | `ResolveAdminBranch` selalu mengekstrak konteks cabang dari identitas terverifikasi `User` di backend dan membersihkan tampering session `admin.branch_id` bagi admin cabang non-Super Admin. Seluruh controller cabang (`Product`, `Order`, `Payment`, `Banner`, `Event`, `Promotion`, `Resource`, `Notification`, `Review`, `Operations`) memvalidasi `branch_id`. |
| 3 | **Authorization** | **PASS** | `User::canAccessGlobalAdmin()`, `User::canManageBranch()`, `User::canViewInstantDelivery()`, `User::canManageInstantDelivery()` memisahkan secara ketat Super Admin, Admin PUR, dan Admin PBG. Admin PBG mendapat HTTP `403` pada seluruh endpoint `/admin/pengiriman/instant/*`. |
| 4 | **IDOR (Cross-Customer & Cross-Branch)** | **PASS** | `CustomerAddressController` mewajibkan ownership (`abort_unless($address->customer_id === $customer->id, 404)`). Admin cabang tidak dapat membaca/mengubah/bulk-archive/reconcile/export order, payment, produk, banner, review, event, promo, atau notifikasi milik cabang lain (`AdminStrictRoleSeparationTest`: 4/4 PASS). |
| 5 | **CSRF Protection** | **PASS** | Seluruh form web & admin memakai `@csrf`; request `DELETE` alamat asinkron dan `POST /pilih-cabang` mengirim header `X-CSRF-TOKEN` dari meta token Laravel dan diverifikasi middleware web Laravel. |
| 6 | **XSS Prevention** | **PASS** | Scan statis seluruh Blade baru/terubah (`section-profile`, `section-addresses`, `checkout`, `orders/show`, `admin/instant/*`, `admin/shipments/*`) memastikan **0 penggunaan `{!! !!}`** pada input pengguna; DOM modal/map picker di JS memakai `textContent` untuk teks dinamis. |
| 7 | **SQL Injection** | **PASS** | Scan statis seluruh controller & shipping service baru/terubah memastikan **0 query raw SQL** (`DB::raw`/`whereRaw`/`orderByRaw`/`selectRaw`); seluruh akses memakai Eloquent parameterized query builder. |
| 8 | **Location Privacy** | **PASS** | GPS tidak pernah diminta otomatis saat halaman dimuat (`address-gps-map-picker.test.mjs`). Koordinat hanya disimpan saat pelanggan mengonfirmasi secara eksplisit; histori alamat order disimpan sebagai snapshot terpisah sehingga perubahan saved address tidak mengubah order lama. |
| 9 | **GPS Manipulation** | **PASS** | Validasi server ketat pada `latitude` (`numeric`, `-90..90`), `longitude` (`numeric`, `-180..180`), `location_source` whitelist (`gps`, `map_pin`, `manual`), `location_accuracy_meters` (`0..100000`), dan `required_with` berpasangan. Frontend tidak pernah dipercaya sebagai sumber jarak atau tarif. |
| 10 | **Shipping Fee Manipulation** | **PASS** | `CheckoutController::store()` selalu menghitung ulang ongkir di sisi server melalui `ShippingService::resolveSelectedRate()` menggunakan data keranjang, berat produk DB, origin cabang master, dan koordinat/kode pos tujuan; nilai `shipping_cost` dari payload klien diabaikan. |
| 11 | **Instant Radius Bypass** | **PASS** | `InstantDeliveryProvider` selalu mengambil origin dari master cabang Purwokerto (`-7.416791134734331, 109.24327861071106`), menghitung jarak Haversine di backend, menolak jarak `> radius` (15 km inklusif), menolak Purbalingga secara absolut, dan menolak saat luar jam operasional / melewati cutoff / fitur nonaktif. |
| 12 | **Courier Tampering** | **PASS** | `BiteshipProvider` memfilter kode internal (`planet_shoes_instant`, `instant_planet_shoes`) agar tidak pernah dikirim ke API Biteship. `ShippingService` memverifikasi courier & service terhadap katalog resmi (`grab`, `jnt`, `jne`, `jntcargo` untuk Biteship; `planet_shoes_instant` khusus provider internal Purwokerto). |
| 13 | **Admin Role Escalation** | **PASS** | Admin cabang tidak memiliki akses `manage-users`, `manage-settings`, atau mengubah `branch_id`/`role` sendiri. Dropdown pemilihan cabang dihapus dari login dan header admin (`07`, `08`, `10` screenshot evidence). |
| 14 | **Session Security** | **PASS** | `AuthController::login()` meregenerasi session ID; `ResolveAdminBranch` menghapus `admin.branch_id` dari session bila akun terikat ke satu cabang sehingga session tampering tidak dapat mengalihkan konteks cabang. |
| 15 | **Rate Limiting** | **PASS** | Throttling aktif pada login (`20,1`), register (`15,1`), OTP/verifikasi (`5-10,1`), update profil (`10,1`), CRUD alamat (`30,1`), branch switch (`60,1`), shipping rates & voucher (`30,1`), checkout (`20,1`), pembayaran & bukti transfer (`15-20,1`), pengaduan (`10-20,1`), dan chatbot (`15-60,1`). |
| 16 | **File Upload (Bukti Serah Terima Instant)** | **PASS** | `InstantDeliveryController::updateStatus()` memvalidasi `file`, `image`, `mimes:jpg,jpeg,png,webp`, maksimal 5 MB. File disimpan di disk privat `local` (bukan `public`), hanya dapat diakses melalui endpoint terautentikasi & terotorisasi Purwokerto dengan header `X-Content-Type-Options: nosniff`, dan otomatis dibersihkan bila transaksi gagal atau bukti diganti. |
| 17 | **Shipment Status Tampering** | **PASS** | `InstantDeliveryShipmentService` menegakkan state machine 8 status (`pending`, `preparing`, `courier_assigned`, `picked_up`, `in_transit`, `delivered`, `failed`, `cancelled`) dengan matriks transisi valid di server. Transisi mundur/ilegal atau keluar dari terminal state ditolak dengan `DomainException`. Setiap perubahan mencatat `actor_user_id`, `actor_name`, timestamp, dan riwayat di `shipment_tracking_histories`. |

---

## 3. Audit Dependensi

- **`composer audit`**: `No security vulnerability advisories found.` (**0 advisories**)
- **`npm audit`**: `found 0 vulnerabilities` (**0 vulnerabilities**)

---

## 4. Temuan Yang Ditutup Selama Audit

1. **Cross-branch scoping gaps pada controller admin (High — CLOSED)**
   - Ditutup di `PaymentController` (reconcile/batch), `BannerController`, `ProductController` (`bulkArchive`), `EventController`, `PromotionController`, `ResourceController`, `NotificationController`, `ReviewController`, dan `OperationsController`.
   - Diverifikasi oleh `tests/Feature/AdminStrictRoleSeparationTest.php`.
2. **Dropdown branch switcher pada header & login admin (High — CLOSED)**
   - Dihapus dari `resources/views/admin/layout.blade.php` & `resources/views/admin/login.blade.php`; diganti identitas badge tetap (`SUPER ADMIN`, `ADMIN PURWOKERTO`, `ADMIN PURBALINGGA`) yang bersumber dari database.
3. **Geolocation otomatis tanpa interaksi pada checkout (Medium — CLOSED)**
   - Dihapus dari `resources/views/checkout.blade.php`; diganti tombol eksplisit `Gunakan Lokasi Saya` dan `Pilih di Peta`.
4. **Rate limiting endpoint mutasi alamat & perpindahan cabang (Low — CLOSED)**
   - Ditambahkan `throttle:30,1` pada `POST/PUT/DELETE /akun/alamat*` dan `throttle:60,1` pada `/pilih-cabang` di `routes/web.php`.

---

## 5. Kesimpulan

Tidak terdapat temuan keamanan berstatus **Critical** atau **High** yang terbuka pada branch `feature/brand-address-map-instant-delivery`. Seluruh kontrol keamanan backend, otorisasi cabang, integritas ongkir/koordinat, dan privasi lokasi telah diverifikasi secara otomatis dan manual.
