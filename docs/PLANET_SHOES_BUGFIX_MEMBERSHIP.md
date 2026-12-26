# Planet Shoes — Bugfix & Membership System

Tanggal: 27 Desember 2026
Status: selesai diimplementasikan, 364 test lulus (26 test baru).

Dokumen ini merangkum lima kelompok perbaikan prioritas:

1. `validation.unique` mentah pada tambah/edit varian produk admin
2. Dropdown wilayah Indonesia (provinsi/kabupaten/kecamatan/desa) kosong
3. Pilihan item keranjang tidak memperbarui ringkasan/checkout
4. Popup berbeda untuk "Tambah Keranjang" dan "Beli Sekarang"
5. Sistem membership manual (pengajuan → persetujuan admin) + CMS Admin

---

## 1. Validasi varian produk (`validation.unique`)

### Akar masalah
- `APP_LOCALE=id`, namun berkas terjemahan `resources/lang/id/validation.php` belum ada. Laravel kembali ke kunci mentah `validation.unique` saat SKU duplikat.
- `storeVariant` / `updateVariant` tidak menormalkan SKU (spasi) sebelum validasi unik.
- `updateVariant` belum mengecualikan varian yang sedang diedit (karena memakai aturan unik global tanpa `except` id — sekarang memakai `unique:product_variants,sku,{id}`).
- Tidak ada penjaga ukuran+warna per produk, termasuk kasus `color = null` (jebakan SQL `NULL != NULL`).

### Perbaikan
- `resources/lang/id/validation.php` (baru): seluruh pesan validasi berbahasa Indonesia + peta `attributes` (SKU, ukuran, warna, harga, dll).
- `app/Http/Controllers/Admin/ProductController.php`:
  - `storeVariant`: trim `sku` dan `color`; cek duplikat `size + color` per produk (`whereNull` saat warna kosong); bungkus pembuatan varian + stok awal dalam `DB::transaction`; tangkap `QueryException` → pesan ramah.
  - `updateVariant`: trim `sku`; aturan `unique` mengecualikan id varian sendiri; cek duplikat `size + color` dengan `whereKeyNot($variant->id)`.
- SKU tetap unik global (indeks DB `product_variants.sku`).
- Varian produk lain boleh memakai `size + color` yang sama.

### Perilaku akhir
- SKU duplikat → `Atribut SKU sudah digunakan.` (tidak pernah `validation.unique`).
- Edit varian tanpa mengubah SKU → lolos.
- Tambah/edit varian dengan ukuran+warna sama pada produk sama → ditolak dengan pesan Indonesia.
- Varian + stok awal atomik dan tercatat di `inventory_movements` (tipe `initial_stock`).

---

## 2. Data wilayah Indonesia

### Akar masalah
Tabel `provinces`/`regencies`/`districts`/`villages` kosong. Form alamat (dan cascade JS) sudah benar, tetapi sumber datanya belum diisi. Data CSV lengkap sudah ada di `database/data/regions/`.

### Perbaikan
Menjalankan importer yang sudah ada (tidak membangun ulang):

```bash
php artisan regions:import
```

- Sumber: `database/data/regions/{provinces,regencies,districts,villages}.csv` (Kepmendagri 300.2.2-2138, dataset prodhokter).
- Hasil: 38 provinsi, 514 kabupaten/kota, 7.285 kecamatan, 83.762 desa/kelurahan.
- Idempoten (upsert berdasarkan `code`).
- Endpoint cascade: `GET /wilayah/provinsi`, `GET /wilayah/kabupaten-kota?province_id=`, `GET /wilayah/kecamatan?regency_id=`, `GET /wilayah/desa-kelurahan?district_id=`.
- Validasi hierarki & alamat backend sudah ada di `CustomerAddressController` — tidak diubah.
- Satu dropdown per level (sudah ada di form; tinggal data tersedia).

### Deployment
Jalankan `php artisan regions:import` sekali di server target. Tidak ada migrasi destruktif.

---

## 3. Pilihan item keranjang

### Akar masalah
`resources/js/components/cart/CartItem.js` mengirim `line.id` (id **produk** dari `normalizeProduct`) pada event `cart-select-change`, sedangkan state pilihan di `storefront.js` memakai `line.key` (id **cart item**). Checkbox tidak pernah cocok dengan `selectedIds`, sehingga ringkasan dan checkout tidak berubah.

### Perbaikan
- `CartItem.js`: checkbox memakai `lineKey` (`line.key`) untuk `data-id` dan detail event.
- `storefront.js`:
  - Inisialisasi `selectedIds` dari `server.selected_ids`; jika array kosong (pilihan sah: tidak ada yang dipilih), jangan jatuh balik ke semua item — gunakan `selectableIds` hanya saat `selected_ids` tidak ada.
  - Tombol checkout nonaktif bila tidak ada item terpilih (`totals.quantity === 0`).
- `CartSummary.js`: tampilkan pesan "Pilih minimal satu produk untuk melanjutkan checkout." saat aktif tapi 0 item terpilih.
- Backend (`CartService`, `CartController`, `CheckoutController`): sesi `cart_selection` per cart, `setSelection`, `pruneSelection`, total dihitung server-side dari item terpilih (harga tidak dipercaya dari DOM), penguncian stok saat checkout (sudah ada).

### Alur
Centang/buang centang item → `PUT /keranjang/pilihan` (sesi) → ringkasan dihitung ulang dari item terpilih → tombol Checkout membawa hanya item terpilih → checkout menghitung ulang harga di server.

---

## 4. Popup "Tambah Keranjang" vs "Beli Sekarang"

### Perbaikan
- `resources/js/components/cart/SuccessModal.js` (baru): komponen modal tunggal dengan dua varian (`cart`, `buy-now`), auto-close 5 detik (satu timer, dibatalkan saat ditutup), tutup via ESC/backdrop/tombol, fokus & scroll-lock, tidak menumpuk modal.
- `resources/views/partials/dialogs.blade.php`: dua `<dialog>` berbeda:
  - `#cart-success-dialog` — aksen kuning, judul "Produk berhasil ditambahkan ke keranjang.", tautan "Lihat Keranjang" + "Lanjut Belanja".
  - `#buy-now-dialog` — aksen hitam, judul "Produk berhasil dipersiapkan. Anda akan diarahkan ke halaman checkout.", tautan "Lanjut ke Checkout" + "Batal".
- `resources/js/storefront.js`: `completeCartAction` memanggil modal setelah respons sukses, mengisi info produk (nama, ukuran, warna, jumlah, harga). Tidak ada redirect paksa; navigasi lewat tombol modal. Error tetap memakai `toast`.
- `resources/css/pages.css`: gaya kedua modal + animasi (hormati `prefers-reduced-motion`).

Popup hanya muncul setelah backend sukses (`response.ok` dan `quantity` integer).

---

## 5. Sistem membership manual

### Model data
Migrasi aditif `database/migrations/2026_12_27_000001_create_membership_application_tables.php`:

- `membership_applications`: `customer_id`, `application_number` (unik), snapshot pemohon (`applicant_name`, `applicant_email`, `applicant_phone`), detail (`full_name`, `identity_number`, `address`, `note`), `terms_accepted`, `terms_version`, `status` (`pending|approved|rejected`), `submitted_at`, `decided_at`, `reviewed_by`, `rejection_reason`, `admin_note`, `membership_starts_at`, `membership_ends_at`.
- `membership_histories`: audit trail (`customer_id`, `membership_application_id`, `actor_id`, `action`, `from_status`, `to_status`, `previous_starts_at/ends_at`, `new_starts_at/ends_at`, `note`).
- Normalisasi status lama: `inactive` → `expired`; nilai tak dikenal → `NULL` (tidak pernah dipromosikan otomatis; `NULL` = bukan member). Tidak ada migrasi destruktif.

Status pelanggan (`customers.membership_status`): `NULL/non_member`, `pending`, `active`, `rejected`, `expired`, `suspended`.

### Model & service
- `app/Models/MembershipApplication.php`, `app/Models/MembershipHistory.php` (baru).
- `app/Models/Customer.php`: `isMember()` (hanya `active` yang belum kedaluwarsa), `membershipStatusLabel()`, `membershipRejectionReason()`, relasi `membershipApplications()` / `membershipHistories()`.
- `app/Services/Member/MembershipService.php` (baru): semua transisi status dalam `DB::transaction` + `lockForUpdate`:
  - `submitApplication` → `pending` (tolak duplikat & member aktif; tidak mengubah status lama selain `pending`).
  - `approveApplication` → `active` + `membership_starts_at`/`membership_ends_at` (default 12 bulan) + catat `reviewed_by` & riwayat.
  - `rejectApplication` → wajib alasan → `rejected` + simpan alasan (terlihat pelanggan).
  - `suspend` → `suspended` (admin).
  - `reactivate` → `active` (dari `suspended`/`expired`).
  - `extend` → perpanjang `months` (1–120) dari tanggal berakhir aktif.
  - `expireDue()` → ubah otomatis `active` yang lewat tanggal menjadi `expired`.

### Alur pelanggan
- Pengguna baru tidak otomatis member (`membership_status` = `NULL`).
- `POST /profil/member` (`CustomerProfileController::registerMember`) memvalidasi `full_name`, `terms` (wajib), field opsional; memanggil `MembershipService::submitApplication`; status menjadi `pending`. Field `membership_status`/`membership_ends_at` dari request diabaikan (tidak ada self-activation).
- `resources/views/customer/partials/section-member.blade.php`: tampilan sesuai status:
  - non member → penjelasan benefit + form pengajuan
  - pending → nomor & tanggal pengajuan, "menunggu persetujuan admin"
  - rejected → nomor, tanggal keputusan, alasan penolakan + form ajukan ulang
  - expired / suspended → info + arahan hubungi admin
  - active → kartu member premium hitam-kuning (nama, nomor member, mulai, berlaku s.d., poin)
- Pelanggan hanya melihat permohonan/riwayat miliknya sendiri.
- `resources/css/account-hub.css`: gaya kartu member + daftar benefit.

### CMS Admin
- Rute baru di `routes/admin.php` (middleware `admin:manage-members`):
  - `GET admin/members` → `MembershipController@index` (dashboard + daftar member + daftar permohonan + audit trail)
  - `GET admin/members/applications/{application}` → detail
  - `POST admin/members/applications/{application}/approve`
  - `POST admin/members/applications/{application}/reject` (alasan wajib)
  - `POST admin/members/{customer}/suspend`
  - `POST admin/members/{customer}/reactivate`
  - `POST admin/members/{customer}/extend`
- `app/Http/Controllers/Admin/MembershipController.php` (baru): statistik (total, aktif, pending, ditolak, expired, suspended), daftar member dengan filter status (`active|inactive|pending|rejected|expired|suspended|all`), pencarian `q` (`#ID`/nama/email/telepon), filter tanggal `from`/`to` permohonan, paginasi, pengurutan; semua aksi memanggil `MembershipService` (transaksi + riwayat).
- View baru: `resources/views/admin/membership/index.blade.php`, `resources/views/admin/membership/show.blade.php`.
- Menu sidebar: `Member` dipindah ke grup **Layanan & Konten** dengan label **Membership** (`config/admin_navigation.php`); item selalu tampil (memperbarui ekspektasi hitungan tautan sidebar di `AdminRegressionTest`).
- Controller lama `OperationsController::members`/`memberMembershipUpdate` dihapus (digantikan CMS baru); endpoint `memberDiscount`/`memberAccessories` tetap.
- Otorisasi: hanya peran dengan ability `manage-members` (Super Admin); admin produk/pesanan/layanan ditolak 403.

---

## Berkas yang diubah/ditambah

### Diubah
- `app/Http/Controllers/Admin/ProductController.php`
- `app/Http/Controllers/CustomerProfileController.php`
- `app/Http/Controllers/Admin/OperationsController.php`
- `app/Models/Customer.php`
- `config/admin_navigation.php`
- `resources/views/customer/partials/section-member.blade.php`
- `resources/views/partials/dialogs.blade.php`
- `resources/js/components/cart/CartItem.js`
- `resources/js/components/cart/CartSummary.js`
- `resources/js/storefront.js`
- `resources/css/pages.css`
- `resources/css/account-hub.css`
- `routes/admin.php`
- `tests/Feature/AdminRegressionTest.php` (hitungan tautan sidebar 15 → 16)

### Dihapus
- `resources/views/admin/operations/members.blade.php` (digantikan CMS membership)

### Ditambah
- `resources/lang/id/validation.php`
- `database/migrations/2026_12_27_000001_create_membership_application_tables.php`
- `app/Models/MembershipApplication.php`
- `app/Models/MembershipHistory.php`
- `app/Services/Member/MembershipService.php`
- `app/Http/Controllers/Admin/MembershipController.php`
- `resources/views/admin/membership/index.blade.php`
- `resources/views/admin/membership/show.blade.php`
- `resources/js/components/cart/SuccessModal.js`
- `tests/Feature/PriorityBugfixTest.php` (26 test baru)

---

## Perubahan database

- Impor data wilayah (`regions:import`): 38/514/7.285/83.762 baris (idempoten).
- Migrasi baru: tabel `membership_applications`, `membership_histories`.
- Normalisasi `customers.membership_status`: `inactive` → `expired`, nilai tak dikenal → `NULL`.
- Tidak ada `migrate:fresh` pada data nyata; tidak ada perubahan `.env`.

---

## Endpoint baru/berubah

- `POST /profil/member` — ajukan membership (status → `pending`).
- `GET /admin/members` — dashboard + daftar member + permohonan.
- `GET /admin/members/applications/{application}` — detail permohonan.
- `POST /admin/members/applications/{application}/approve`
- `POST /admin/members/applications/{application}/reject`
- `POST /admin/members/{customer}/suspend`
- `POST /admin/members/{customer}/reactivate`
- `POST /admin/members/{customer}/extend`

---

## Perintah uji

```bash
php artisan regions:import               # isi data wilayah (sekali)
php vendor/bin/phpunit --no-progress      # 364 tes
php vendor/bin/phpunit --no-progress tests/Feature/PriorityBugfixTest.php  # 26 tes baru
php vendor/bin/pint                       # format kode (opsional)
npm run build                             # build aset frontend
```

Hasil terakhir:
- PHPUnit: **OK (364 tests, 543993 assertions)** — termasuk 26 test baru di `tests/Feature/PriorityBugfixTest.php`.
- Frontend (Node): `npm test` → **187 lulus, 0 gagal**.
- Build: `npm run build` → sukses (Vite).

---

## Langkah deployment

1. `composer install --no-dev --optimize-autoloader` (bila perlu).
2. `php artisan migrate --force` — menjalankan migrasi membership (aditif).
3. `php artisan regions:import` — isi data wilayah bila belum.
4. `npm ci && npm run build` — aset popup/keranjang/member.
5. `php artisan config:clear && php artisan view:clear`.
6. Verifikasi `/admin/members` (Super Admin) dan form membership di `/profil`.

---

## Risiko & catatan

- Pengguna dengan `membership_status` tak dikenal dinormalisasi ke `NULL` (bukan member) — sengaja agar tidak ada promosi otomatis; konfirmasi data lama sebelum produksi bila perlu.
- `MembershipService::expireDue()` perlu dipanggil berkala (saat ini dipanggil di dashboard admin); jika perlu otomasi penuh, jadwalkan lewat scheduler.
- Perpanjangan default 12 bulan; admin dapat mengubah lewat aksi `extend` (1–120 bulan).
- Menu Member kini selalu tampil di sidebar (sebelumnya hanya saat halaman member), memengaruhi jumlah tautan sidebar.
- Pint dijalankan dan perbaikan format hanya disimpan pada berkas yang memang diubah; berkas lain tidak disentuh agar diff fokus.
- Perubahan belum di-commit/di-push (sesuai instruksi).
