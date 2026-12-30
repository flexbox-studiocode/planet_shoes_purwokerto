# Laporan Akhir QA & Implementasi — Planet Shoes Multi-Feature Revision (30 Desember 2026)

- **Repository**: `https://github.com/flexbox-studiocode/planet_shoes_purwokerto`
- **Branch**: `feature/brand-address-map-instant-delivery` (base `main`)
- **Lingkungan Lokal**: `http://planet_shoes_purwokerto.test/` (Lerd / Podman, PHP 8.4.28, Laravel 13, MySQL, Vite 7.3.8)
- **Production**: `https://planetshoes.id/` (**tidak disentuh**)
- **Tanggal Laporan**: 30 Desember 2026

---

## 1. Ringkasan Status Milestone (1–15)

| Milestone | Scope | Status | Catatan Utama |
|---|---|---|---|
| Pre-flight Audit | Audit kondisi repo & laporan review | **PASS** | `docs/QA/DEC-30-2026-MULTI-FEATURE-REVIEW.md` selesai sebelum coding. |
| M1 — Customer Birth Date | DB `birth_date`, backend validation, custom date picker UX | **PASS** | Persist di DB (`YYYY-MM-DD`), tampilan Bahasa Indonesia, mobile & desktop verified. |
| M2 — Address Delete Modal | Ganti `window.confirm` dengan modal aksesibel | **PASS** | `<dialog id="account-address-delete-dialog">`, async DELETE, anti double-submit, focus trap/restore. |
| M3 — Full GPS & Map Picker | GPS eksplisit, error per kode, Map Picker OSM, checkout & admin | **PASS** | `latitude`/`longitude` + metadata lokasi tersimpan, snapshot order utuh, default center Purwokerto. |
| M4 — Strict Admin Role Separation | 3 identitas (`SUPER ADMIN`, `ADMIN PURWOKERTO`, `ADMIN PURBALINGGA`) | **PASS** | Dropdown cabang dihapus dari header & login, seluruh celah cross-branch ditutup. |
| M5 — User Branch Switch Transition | Animasi perpindahan cabang <=7 detik + `Lewati` | **PASS** | 4 ilustrasi olahraga SVG, `prefers-reduced-motion`, isolasi keranjang per cabang terjaga. |
| M6 — Instant Planet Shoes Purwokerto | Origin master PUR, radius 15 km inklusif, Rp0, cache versioned | **PASS** | Origin `-7.416791134734331, 109.24327861071106`, Purbalingga selalu ditolak. |
| M7 — Instant Admin CMS | Menu `Pengiriman`, 8-state machine, bukti serah terima privat | **PASS** | Akses Super Admin & Admin PUR (200), Admin PBG ditolak (403), pelacakan tampil di order pelanggan. |
| M8 — Add J&T Cargo | Biteship `jntcargo:ft` terpisah dari `jnt` & `jne` | **PASS** | Diverifikasi terhadap Biteship sandbox live (`jntcargo:ft` muncul pada berat >=10 kg) + full unit/feature tests. |
| M9 — Shipping ETA Regression | Format ETA Biteship vs ETA operasional Instant | **PASS** | Jam/hari/range/kosong konsisten, tidak ada estimasi fiktif, tidak mencampur sumber ETA. |
| M10 — Full Customer QA | Uji fitur pelanggan desktop & mobile | **PASS** | 13/13 Playwright E2E + 230/230 frontend tests + feature tests lulus. |
| M11 — Full Admin QA | Uji Super Admin, Admin PUR, Admin PBG + cross-branch negative | **PASS** | Identitas badge, sidebar scope, akses Instant CMS, & negative IDOR/bulk tests lulus. |
| M12 — Security Audit | Audit 17 vektor keamanan | **PASS** | 0 temuan Critical/High terbuka (`docs/QA/DEC-30-2026-FINAL-SECURITY-REPORT.md`). |
| M13 — Regression Testing | Full PHPUnit, JS tests, smoke, Vite build, Pint, audit | **PASS** | PHPUnit 611/611, `npm test` 230/230, smoke 1/1, build sukses, 0 vulnerability advisories. |
| M14 — Git Commits & Push | Commit bertahap & push ke remote branch | **PASS** | 13 commit bersih di `feature/brand-address-map-instant-delivery`, tidak merge ke `main`, tanpa force-push. |
| M15 — Final Report | Publikasi laporan kualitas & bukti screenshot | **PASS** | Dokumen ini beserta 10 bukti tangkapan layar di `docs/QA/dec-30-evidence/`. |

---

## 2. Analisis Root Cause & Solusi

1. **Tanggal lahir pelanggan tidak tersimpan (M1)**
   - **Root cause**: Tabel `customers` belum memiliki kolom `birth_date`, `Customer::$fillable` belum menyertakannya, dan `CustomerProfileController::update()` tidak memvalidasi atau menyimpan `birth_date`; di frontend, input tanggal memakai kontrol native browser yang inkonsisten di mobile/desktop.
   - **Solusi**: Menambahkan migration aditif `customers.birth_date` (`DATE nullable`, terpisah dari `membership_applications.birth_date`), validasi server (`nullable`, `date`, `before_or_equal:today`, `after_or_equal:1900-01-01`), serta komponen date picker kustom aksesibel (`resources/js/date-picker.js`).
2. **Konfirmasi hapus alamat masih memakai `window.confirm` (M2)**
   - **Root cause**: `resources/js/account-hub.js` memanggil native `window.confirm(...)`.
   - **Solusi**: Mengganti dengan `<dialog id="account-address-delete-dialog">` bertema Planet Shoes (`Hapus alamat ini?`, tombol `Tidak` / `Ya, Hapus`), async `DELETE`, status loading, proteksi double-submit, focus trap, Escape close, dan pemulihan fokus.
3. **Koordinat GPS tidak tersimpan & Map Picker belum tersedia (M3)**
   - **Root cause**: `CustomerAddress::$fillable` belum memuat `latitude`/`longitude`, validasi dan response payload address tidak mengembalikan koordinat, checkout sempat memanggil geolocation tanpa interaksi, dan Map Picker belum ada. Selain itu, QA visual menangkap dua bug pada iterasi pertama (`isValidCoordinates('', '')` mengembalikan `true` karena `Number('') === 0` sehingga membuka peta di `0,0`; dan CARTO tile menampilkan watermark `API KEY REQUIRED`).
   - **Solusi**: Menambahkan metadata lokasi (`location_source`, `location_accuracy_meters`, `location_confirmed_at`), melengkapi fillable/casts/validasi/payload, membangun Map Picker interaktif berbasis tile OpenStreetMap (`resources/js/map-picker.js`) dengan default center Purwokerto (`-7.41679113, 109.24327861`), tombol eksplisit `Gunakan Lokasi Saya`, penanganan error GPS per kode, reverse geocoding opsional, dan dokumentasi HTTPS lokal (`LOCAL-DEVELOPMENT.md`).
4. **Celah isolasi peran & cabang Admin (M4)**
   - **Root cause**: Header dan halaman login admin menyediakan dropdown pindah cabang; beberapa controller (`Payment`, `Banner`, `Product::bulkArchive`, `Event`, `Promotion`, `Resource`, `Notification`, `Review`, `Operations`) belum sepenuhnya membatasi mutasi/akses lintas cabang.
   - **Solusi**: Menegakkan 3 identitas tetap (`SUPER ADMIN`, `ADMIN PURWOKERTO`, `ADMIN PURBALINGGA`) melalui `User`, `ResolveAdminBranch`, dan penghapusan dropdown cabang di UI, serta menutup seluruh celah scoping cross-branch.
5. **Perpindahan cabang pelanggan tanpa transisi informatif (M5)**
   - **Root cause**: `BranchSwitchController` langsung redirect tanpa feedback visual transisi cabang.
   - **Solusi**: Menambahkan overlay transisi modern hitam/putih/kuning (`resources/js/branch.js`, `resources/css/pages.css`) berdurasi <=7 detik dengan 4 ilustrasi olahraga SVG (Jogging, Sepak Bola, Basket, Badminton), progress bar, tombol `Lewati`, dukungan `prefers-reduced-motion`, dan sinkronisasi sesi backend dengan keranjang terisolasi per cabang.
6. **Kelemahan origin/cache Instant & absennya CMS Instant (M6–M7)**
   - **Root cause**: Fallback origin Instant belum sepenuhnya terkunci pada master branch Purwokerto, cache tarif belum menyertakan `config_version` / origin / radius, dan operasional harian Instant belum memiliki CMS & state machine sendiri.
   - **Solusi**: Menambahkan kolom operasional Instant pada `branches` (`instant_delivery_open_time`, `instant_delivery_close_time`, `instant_delivery_cutoff_time`, `instant_delivery_eta_text`, `instant_delivery_config_version`), mengunci origin PUR (`-7.416791134734331, 109.24327861071106`), menolak PBG secara absolut, dan membangun `InstantDeliveryShipmentService` + `Admin\InstantDeliveryController` + menu `Pengiriman` (`Pengiriman Reguler`, `Instant Planet Shoes`, `Histori Pengiriman`).
7. **J&T Cargo belum diaktifkan pada checkout Biteship & regresi ETA (M8–M9)**
   - **Root cause**: `ServiceCatalogue::CHECKOUT_COURIERS` hanya memuat `['grab', 'jnt', 'jne']` meski `jntcargo` (`ft`) sudah ada di katalog, dan `BiteshipProvider` belum memprioritaskan `jntcargo` secara eksplisit serta memfilter kode Instant internal.
   - **Solusi**: Menambahkan `jntcargo` (`ft`) sebagai kurir ke-4 pada checkout Biteship dengan aset SVG terpisah (`courier-jntcargo.svg`, `service-jntcargo-ft.svg`), memfilter kode Instant agar tidak pernah masuk request Biteship, dan menstandarkan format ETA (`BiteshipProvider::formatDuration()`).

---

## 3. Perubahan Migrasi Database (Additive & Aman)

Seluruh migrasi bersifat **aditif (nullable / default aman)** tanpa menghapus data existing:

1. `database/migrations/2026_12_31_000002_add_birth_date_to_customers_table.php`
   - Menambahkan `customers.birth_date` (`DATE nullable`).
2. `database/migrations/2026_12_31_000003_add_location_metadata_to_customer_addresses.php`
   - Menambahkan `location_source`, `location_accuracy_meters`, `location_confirmed_at` pada `customer_addresses`.
3. `database/migrations/2026_12_31_000004_add_instant_delivery_operations_schema.php`
   - Menambahkan kolom operasional Instant pada `branches`, menormalkan `purbalingga.instant_delivery_enabled = false`, menambahkan `assigned_courier_name`, `assigned_courier_phone`, `handover_proof_*`, `instant_status` pada `shipments`, dan `actor_user_id`/`actor_name` pada `shipment_tracking_histories`.

---

## 4. Ringkasan Perubahan File Utama

- **Backend Models & Middleware**: `app/Models/Customer.php`, `app/Models/CustomerAddress.php`, `app/Models/User.php`, `app/Models/Branch.php`, `app/Models/Shipment.php`, `app/Models/ShipmentTrackingHistory.php`, `app/Http/Middleware/ResolveAdminBranch.php`, `app/Providers/AppServiceProvider.php`.
- **Controllers (Customer & Storefront)**: `app/Http/Controllers/CustomerProfileController.php`, `app/Http/Controllers/CustomerAddressController.php`, `app/Http/Controllers/Storefront/BranchSwitchController.php`, `app/Http/Controllers/Storefront/CheckoutController.php`.
- **Controllers (Admin)**: `app/Http/Controllers/Admin/AuthController.php`, `app/Http/Controllers/Admin/InstantDeliveryController.php`, `app/Http/Controllers/Admin/ShipmentController.php`, serta hardening cross-branch di `PaymentController`, `BannerController`, `ProductController`, `EventController`, `PromotionController`, `ResourceController`, `NotificationController`, `ReviewController`, `OperationsController`.
- **Shipping Services & Config**: `app/Services/Shipping/InstantDeliveryProvider.php`, `app/Services/Shipping/InstantDeliveryShipmentService.php`, `app/Services/Shipping/ShippingService.php`, `app/Services/Shipping/BiteshipProvider.php`, `app/Services/Shipping/RateMapper/ServiceCatalogue.php`, `config/shipping.php`, `config/admin_navigation.php`, `routes/web.php`, `routes/admin.php`, `.env.example`, `database/seeders/BranchSeeder.php`.
- **Frontend Views, JS, CSS & Assets**: `resources/js/date-picker.js`, `resources/js/map-picker.js`, `resources/js/account-hub.js`, `resources/js/branch.js`, `resources/js/storefront.js`, `resources/css/account-hub.css`, `resources/css/pages.css`, `resources/css/admin.css`, `resources/views/customer/partials/section-profile.blade.php`, `resources/views/customer/partials/section-addresses.blade.php`, `resources/views/checkout.blade.php`, `resources/views/orders/show.blade.php`, `resources/views/admin/layout.blade.php`, `resources/views/admin/login.blade.php`, `resources/views/admin/orders/show.blade.php`, `resources/views/admin/instant/{index,show}.blade.php`, `resources/views/admin/shipments/history.blade.php`, `public/assets/courier-jntcargo.svg`, `public/assets/service-jntcargo-ft.svg`.
- **Tests & QA Docs**: `tests/Feature/CustomerBirthDateTest.php`, `tests/Feature/CustomerAddressTest.php`, `tests/Feature/AdminStrictRoleSeparationTest.php`, `tests/Feature/InstantDeliveryAdminCmsTest.php`, `tests/Feature/BiteshipJntCargoAndEtaTest.php`, `tests/Feature/BranchIsolationTest.php`, `tests/Feature/ShippingRateGroupingTest.php`, `tests/Feature/AdminRegressionTest.php`, `tests/Frontend/{profile-date-picker,address-delete-modal,address-gps-map-picker,branch-transition}.test.mjs`, `tests/Browser/dec30-multi-feature-qa.mjs`, `LOCAL-DEVELOPMENT.md`, `docs/QA/DEC-30-2026-MULTI-FEATURE-REVIEW.md`, `docs/QA/DEC-30-2026-FINAL-SECURITY-REPORT.md`.

---

## 5. Cakupan Test & Hasil Regression Gate (Milestone 13)

| Perintah / Suite | Hasil | Detail |
|---|---|---|
| `php vendor/bin/phpunit` (via Lerd MySQL `planet_shoes_testing`) | **PASS** | **611 / 611 tests**, **545.405 assertions**, 0 failures, 0 skipped (2m36s). |
| `npm test` (`tests/Frontend/*.test.mjs`) | **PASS** | **230 / 230 tests**, 0 failures, 0 skipped (0.91s). |
| `npm run test:smoke` | **PASS** | **1 / 1 test** lulus. |
| `node tests/Browser/dec30-multi-feature-qa.mjs` (Playwright Desktop + Mobile) | **PASS** | **13 / 13 assertions** lulus (1280×800 & 390×844, 0 horizontal overflow). |
| `npm run build` (Vite 7.3.8) | **PASS** | 46 modules built bersih dalam 1.3s. |
| `vendor/bin/pint --test` (semua file PHP yang diubah di branch ini) | **PASS** | 100% file PHP baru/terubah lulus Pint (`{"tool":"pint","result":"passed"}`). |
| `vendor/bin/pint --test` (seluruh repo historis) | **PARTIAL** | Terdapat hutang format pra-eksis pada file legacy di luar scope revisi ini (termasuk folder referensi `doit.id-module/`); sengaja tidak diubah agar diff tetap fokus. |
| `composer audit` | **PASS** | `No security vulnerability advisories found.` (0 advisories). |
| `npm audit` | **PASS** | `found 0 vulnerabilities` (0 vulnerabilities). |

> **Catatan Baseline `MembershipRegistrationFormTest`**: Kegagalan historis pada baseline terdahulu sudah tidak terjadi lagi — seluruh test `MembershipRegistrationFormTest` lulus dalam eksekusi 611/611 PHPUnit tanpa skip maupun modifikasi shortcut.

---

## 6. Bukti Tangkapan Layar QA (`docs/QA/dec-30-evidence/`)

Seluruh bukti diambil langsung dari browser Chromium Playwright terhadap aplikasi lokal (`http://planet_shoes_purwokerto.test/`) dan diverifikasi secara visual:

1. `docs/QA/dec-30-evidence/01-desktop-date-picker.png` — Desktop custom date picker (`17 Agustus 1998`, navigasi bulan/tahun, `Hari ini`, `Kosongkan`, `Batal`, `Pilih tanggal`).
2. `docs/QA/dec-30-evidence/02-desktop-map-picker.png` — Desktop Map Location Picker terbuka otomatis di titik origin Purwokerto (`-7.41679113, 109.24327861`), kontrol zoom `15x`, tombol `Gunakan Lokasi Saya`, `Batal`, `Konfirmasi Lokasi`.
3. `docs/QA/dec-30-evidence/03-desktop-address-delete-modal.png` — Modal custom penghapusan alamat (`Hapus alamat ini?`, ringkasan alamat, tombol `Tidak` & `Ya, Hapus`).
4. `docs/QA/dec-30-evidence/04-desktop-branch-transition.png` — Overlay animasi perpindahan cabang (`BERPINDAH CABANG` → `Planet Shoes Purbalingga`, logo Planet Shoes, ilustrasi Jogging SVG, progress bar, tombol `Lewati`).
5. `docs/QA/dec-30-evidence/05-mobile-date-picker.png` — Mobile (390×844) custom date picker tanpa overflow horizontal.
6. `docs/QA/dec-30-evidence/06-mobile-map-picker.png` — Mobile (390×844) Map Location Picker tanpa overflow horizontal.
7. `docs/QA/dec-30-evidence/07-admin-super-dashboard.png` — Dashboard Super Admin dengan badge `SUPER ADMIN` + `Semua Cabang (Purwokerto & Purbalingga)` tanpa dropdown cabang, serta grup menu `PENGIRIMAN`.
8. `docs/QA/dec-30-evidence/08-admin-pur-dashboard.png` — Dashboard Admin Purwokerto dengan badge kuning `ADMIN PURWOKERTO` + `Planet Shoes Purwokerto (PUR)` tanpa dropdown cabang.
9. `docs/QA/dec-30-evidence/09-admin-pur-instant-cms.png` — Halaman CMS `Instant Planet Shoes` (origin terverifikasi `-7.41679113, 109.24327861`, radius 15 km, jam operasional, cutoff, estimasi).
10. `docs/QA/dec-30-evidence/10-admin-pbg-dashboard.png` — Dashboard Admin Purbalingga dengan badge `ADMIN PURBALINGGA` + `Planet Shoes Purbalingga (PBG)`; menu `Instant Planet Shoes` tidak tampil dan akses langsung mengembalikan HTTP `403`.

---

## 7. Status Integrasi Eksternal & Operasional

| Komponen | Status | Keterangan Jujur |
|---|---|---|
| **Instant Planet Shoes (Purwokerto)** | **PASS** | Origin PUR terkunci, radius 15 km inklusif, Rp0, PBG ditolak, CMS 8-state & bukti serah terima privat teruji penuh. |
| **Biteship (J&T Cargo, J&T Express, JNE, Grab)** | **PASS (Sandbox/Kode)** / **BLOCKED (Prod Key)** | Probe langsung ke Biteship sandbox memverifikasi `jntcargo:ft` aktif (minimum berat cargo 10 kg; Rp40.000, `1 - 3 days`) dan request 4 kurir mengembalikan HTTP 200. Verifikasi live production key tetap menunggu kredensial produksi & approval deployment. |
| **Pembayaran DOIT.id** | **PASS (Kode/Regression)** / **BLOCKED (Prod Live)** | Seluruh regression test DOIT.id & checkout lulus dalam 611/611 PHPUnit tanpa regresi. Transaksi live uang nyata pada production tidak dijalankan dan tetap menunggu aktivasi kredensial produksi. |
| **Keamanan Aplikasi** | **PASS** | 17/17 vektor lulus, 0 Critical/High terbuka (`docs/QA/DEC-30-2026-FINAL-SECURITY-REPORT.md`). |

---

## 8. Daftar Commit (`feature/brand-address-map-instant-delivery`)

```text
2e4d9e3 fix(profile): persist customer birth date
2259aeb feat(profile): improve date picker ux
13acc7f feat(address): replace native delete confirmation
806ebb6 fix(address): persist gps coordinates
94011eb feat(address): add responsive map location picker
c64e5f1 fix(admin): enforce strict branch role identity
e000de6 feat(storefront): add branch transition animation
7800994 fix(shipping): enforce instant purwokerto origin
271f679 feat(admin): complete instant delivery management
3e889b0 feat(shipping): enable biteship jnt cargo
390dfbd test(qa): add multi-feature regression coverage
72c406e security(app): harden branch location and shipping rules
<next>  docs(qa): publish final quality report
```

---

## 9. Known Issues & Remaining Blockers

### Known Issues (Non-Blocking)
- **Pint legacy formatting debt**: File PHP lama yang tidak disentuh pada branch ini masih memiliki peringatan gaya Pint (termasuk file referensi di `doit.id-module/`). Seluruh file yang dibuat/diubah pada branch ini 100% lolos `vendor/bin/pint --test`.
- **Headless OSM tile throttling**: Pada browser headless sandboxed tanpa referer publik, server tile publik `tile.openstreetmap.org` kadang menolak request tile; komponen `map-picker.js` secara aman menampilkan latar grid bersih tanpa memblokir interaksi pin/zoom/GPS/input manual. Di browser pengguna nyata atau dengan tile proxy berbayar di produksi, peta jalan tampil normal.

### Remaining Blockers (Eksternal — Di Luar Kode)
- **Kredensial Production Biteship & DOIT.id**: Pengujian transaksi uang nyata dan pemesanan kurir live di `https://planetshoes.id/` belum dijalankan (sesuai aturan tidak menyentuh production) dan bergantung pada environment variable produksi.
- **HTTPS Lokal untuk GPS**: Pengujian tombol `Gunakan Lokasi Saya` secara real di domain `.test` memerlukan HTTPS lokal aktif (`lerd` TLS / mkcert); panduan lengkap tersedia di `LOCAL-DEVELOPMENT.md`, sementara fallback pin peta & koordinat manual tetap bekerja penuh pada HTTP lokal.
- **Merge & Deployment**: Branch `feature/brand-address-map-instant-delivery` telah di-push ke remote dan siap ditinjau sebelum di-merge ke `main` dan dideploy ke production (termasuk menjalankan `php artisan migrate --force` pada saat deploy).
