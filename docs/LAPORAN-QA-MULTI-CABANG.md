# Laporan QA & Implementasi Sistem Multi-Cabang Planet Shoes (Purwokerto & Purbalingga)

> Status: **Selesai di lingkungan lokal, belum dideploy ke produksi**.
> Tidak ada perubahan/ deploy ke produksi tanpa persetujuan eksplisit.

Dokumen ini adalah laporan akhir (17 bagian) atas pekerjaan sistem multi-cabang
pada aplikasi Planet Shoes (Laravel 13, satu aplikasi, satu database MySQL).

---

## 1. Ringkasan Eksekutif

Sistem multi-cabang sudah diimplementasikan di seluruh aplikasi: katalog, keranjang,
checkout, pesanan, pembayaran, pengiriman, promosi, event, banner, pengaduan,
laporan, integrasi DOIT & Biteship, serta admin dengan isolasi cabang ketat.

- Satu aplikasi Laravel, satu DB MySQL, pemisahan lewat kolom `branch_id`.
- Cabang resmi: `PUR` (Purwokerto) dan `PBG` (Purbalingga), master data di tabel `branches`.
- Data global (brands, categories, akun pelanggan, ledger poin loyalty) tetap global.
- Data operasional (produk, varian, stok, keranjang, order, payment, shipment, promo,
  event, banner, pengaduan, user admin) dipisah per cabang.
- Semua validasi dilakukan di server; `localStorage`/session browser **bukan**
  sumber kebenaran (hanya petunjuk yang divalidasi ulang).
- Test suite: **520 test, 544.926 assertion, 1 kegagalan pra-eksisting**
  (`MembershipRegistrationFormTest` — tidak terkait pekerjaan ini, sudah terbukti
  gagal juga tanpa perubahan ini).

## 2. Ruang Lingkup Pekerjaan

| Area | Perubahan |
|------|-----------|
| Skema DB | Migrasi `add_branch_ownership` + `branch_scoped_uniques` (additive, bisa di-rollback) |
| Master cabang | `BranchSeeder` (data resmi PUR/PBG: alamat, koordinat, Google Maps) |
| Storefront | Resolusi cabang server-side, katalog/produk/event/banner per cabang |
| Keranjang | Satu keranjang per (identitas, cabang) |
| Checkout | Order ter-stamp cabang + nomor `PS-{CODE}-…`, harga/stok dibaca ulang server |
| Pembayaran | `payments.branch_id`, DOIT webhook idempoten & terverifikasi |
| Pengiriman | Origin Biteship mengikuti cabang order + `origin_snapshot` |
| Promosi | Voucher per cabang atau global (`applies_to_all_branches`) |
| Admin | `BranchScope`: isolasi ketat, super admin bisa pindah cabang |
| UI | Switcher cabang header + dialog, switcher admin, pilihan cabang di login admin |
| Email | Email order menampilkan cabang pelayanan |
| Tooling | `php artisan branch:audit` (read-only), dokumentasi `docs/MULTI-BRANCH.md` |
| Test | `tests/Feature/BranchIsolationTest.php` (23 test, 90 assertion) |

## 3. Data Master Cabang

| Kode | Slug | Nama | Alamat | Koordinat | Google Maps |
|------|------|------|--------|-----------|-------------|
| `PUR` | `purwokerto` | Planet Shoes Purwokerto | Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114 | `-7.416791134734331`, `109.24327861071106` | https://maps.app.goo.gl/sxdBLd9Rt18hWR4Z8 |
| `PBG` | `purbalingga` | Planet Shoes Purbalingga | Jl. Jend. Sudirman No.162, Purbalingga Wetan, Kec. Purbalingga, Kabupaten Purbalingga, Jawa Tengah 53317 | `-7.390294135230141`, `109.36816395089798` | https://maps.app.goo.gl/W7xuAe4ABowzvxXp6 |

- Sumber kebenaran: tabel `branches` (diisi `database/seeders/BranchSeeder.php`).
- Kode pos diturunkan dari alamat (`Branch::postalCode()`): PUR `53114`, PBG `53317`.
- `Branch::shippingOrigin()` dipakai sebagai origin ongkir & payload Biteship.

## 4. Model Tenant & Cakupan Data

**Per cabang (`branch_id`):** products, product_variants, inventories,
inventory_movements, carts, promotions (+`applies_to_all_branches`),
orders (+`branch_code`), payments, shipments (+`origin_snapshot`), events,
complaints, banners, users (admin cabang).

**Global:** brands, categories, customers, loyalty ledger, admin super
(`role admin` + `branch_id = NULL`).

**Penting (kompatibilitas):** semua `branch_id` **nullable**. Bila tabel
`branches` kosong (lingkungan legacy / test lama), scoping berjalan graceful
(tidak memblokir query) sehingga test lama tidak rusak.

## 5. Resolusi Cabang Storefront

`app/Services/Branch/BranchContext.php` (singleton) + middleware
`ResolveStorefrontBranch` (alias `branch.context`, terdaftar di grup `web`):

1. `?cabang=<slug|kode>` **divalidasi** ke tabel `branches` (harus `is_active`).
2. Session `active_branch_slug` dibaca ulang & divalidasi.
3. Cookie `active_branch_slug` hanya petunjuk — selalu divalidasi ulang server.
4. Fallback `config('branches.default')` lalu cabang aktif pertama.

Switch cabang: `GET|POST /pilih-cabang` (`branch.switch`,
`Storefront\BranchSwitchController`). Validasi server-side; slug tak dikenal
→ error validasi (`422` untuk JSON), pilihan sebelumnya dipertahankan.
Cookie branch ditulis di response (bukan satu-satunya sumber).

Header storefront menampilkan pill "Cabang Aktif" dari `$activeBranch` server,
dan menu cabang mengarah ke route `branch.switch` (bukan anker `/cabang`).
Dialog pilih-cabang kini men-submit form server (tidak hanya `localStorage`).

## 6. Keranjang Multi-Cabang

`app/Services/Cart/CartService.php`:

- Satu keranjang per **(identitas, cabang)**: tamu → `guest_cart_token` + `branch_id`;
  pelanggan login → `customer_id` + `branch_id`.
- Pindah cabang: keranjang cabang lain tetap ada (tidak dihapus, tidak dicampur).
- Varian hanya bisa masuk keranjang cabang pemilik varian
  (`assertBranchOwnership`, `DomainException` bila beda cabang).
- `adoptGuestCart` saat login hanya memindahkan item cabang yang sama.
- Keunikan `carts.token` global diganti `carts_branch_token_unique (branch_id, token)`.

## 7. Checkout & Order

- Order menyimpan `branch_id`, `branch_code`, dan nomor urut `PS-{CODE}-{Ym}-{seq}`.
- Harga & stok dibaca ulang di server saat checkout.
- Varian beda cabang → checkout ditolak (keranjang campur cabang tidak pernah
  menjadi order).
- Voucher hanya berlaku bila `branch_id` cocok atau `applies_to_all_branches = true`.
- Cabang order disalin ke `payments.branch_id` & `shipments.branch_id`.

## 8. Pembayaran & Webhook DOIT

- `payments.branch_id` di-stamp dari order pada semua jalur (manual, gateway DOIT).
- Webhook `POST /webhooks/payment/{provider}` diverifikasi tanda tangan
  (`PayBridge-Signature: t=…,v1=hmac`) + toleransi waktu; signature salah → `400`.
- Idempoten: event id duplikat diproses sekali (dicek via `payment_notifications`).
- Krisis keamanan: mata uang selain IDR, amount mismatch, status tak dikenal
  ditolak/dicatat tanpa menandai lunas; status terminal tidak mundur.
- Test: 4 test DOIT baru (paid + branch tetap, idempotensi duplikat, signature
  palsu ditolak) — `tests/Feature/BranchIsolationTest.php`.

## 9. Pengiriman & Integrasi Biteship

- `ShippingService::originFor()` → `Branch::shippingOrigin()` (nama, alamat,
  kode pos, koordinat dari tabel `branches`).
- `cacheKey` rate menyertakan cabang → rate tidak tertukar antar cabang.
- `BiteshipProvider`/`BiteshipShipmentService::resolveOrigin()` membaca cabang
  **dari order**, bukan cabang aktif browser.
- `shipments.origin_snapshot` (JSON) disimpan sebagai audit trail.
- Tidak ada tarif palsu: kegagalan API → `ShippingUnavailableException`.
- Test: origin PUR vs PBG (koordinat + alamat), payload Biteship memakai origin
  cabang order + `origin_snapshot` tersimpan.

## 10. Promosi

`PromotionService::appliesToBranch()` + query `resolve()`:
voucher hanya berlaku bila `branch_id` cocok **atau** `applies_to_all_branches`
= true. Voucher cabang lain ditolak. UNIQUE `promotions.code` global diganti
komposit `(branch_id, code)` + `applies_to_all_branches`.

## 11. Admin: Isolasi Cabang Ketat

`app/Services/Branch/BranchScope.php` + middleware `ResolveAdminBranch`
(alias `admin.branch`):

- **Super Admin**: `role admin` + `branch_id = NULL` → semua cabang, bisa pindah
  lewat switcher (`?cabang=<slug>` → session `admin_active_branch_slug`) atau
  pilih "Semua cabang".
- **Admin cabang**: terkunci ke `branch_id`-nya; query di-scope & record diverifikasi
  (`BranchScope::authorize()` → 403 bila cabang salah).
- Role dipertahankan: `admin`, `admin_produk`, `admin_pesanan`, `admin_layanan`
  (label per cabang lewat `User::roleLabel()`).

Controller yang di-scope: Dashboard, Products, Inventory, Orders, Payments,
Shipments, Promotions, Events, Complaints, Banners, Reports. Brands & categories
tetap global.

UI: switcher cabang Super Admin di topbar admin; halaman login admin menyediakan
pilihan cabang (Super Admin) + validasi cabang untuk akun cabang (akun cabang
yang memilih cabang lain ditolak).

## 12. Loyalty & Akun Pelanggan (Global)

- `LoyaltyPointService` tetap global per pelanggan; ledger poin mencatat referensi
  order (yang ter-stamp cabang). Tidak ada pemisahan saldo poin per cabang.
- Akun pelanggan lintas cabang (satu akun untuk PUR & PBG), keranjang tetap
  dipisah per cabang.

## 13. Migrasi & Rollback (Additive)

- `database/migrations/2026_12_30_000001_add_branch_ownership.php` — menambah
  `branches.code` + `branch_id` nullable (FK `nullOnDelete`) ke tabel operasional,
  `orders.branch_code`, `payments.branch_id`, `shipments.origin_snapshot`,
  `promotions.applies_to_all_branches`, `carts.customer_id`.
- `database/migrations/2026_12_30_000002_branch_scoped_uniques.php` — mengganti
  UNIQUE global (`products.slug`, `product_variants.sku`, `promotions.code`)
  menjadi komposit `(branch_id, …)`; UNIQUE `carts.token` → komposit; tambah
  `users.branch_id`.

`down()` defensif: setiap langkah memeriksa `information_schema` sebelum drop
(FK → index → kolom) lalu memulihkan UNIQUE global lama, sehingga rollback aman
walau state setengah jadi.

Verifikasi yang sudah dijalankan:

```bash
php artisan migrate:fresh --force
php artisan db:seed --class=BranchSeeder --force
php artisan migrate:rollback --step=2 --force   # 000002 lalu 000001 — OK
php artisan migrate --force                     # ulang — OK
```

Pemetaan data lama: **tidak** diasumsikan milik Purwokerto. Gunakan
`php artisan branch:audit` (read-only) untuk melihat baris `branch_id = NULL`
per tabel, lalu putuskan pemetaan secara manual.

## 14. Hasil Test

| Suite | Hasil |
|-------|-------|
| `BranchIsolationTest` | **23 test, 90 assertion — OK** |
| Full `phpunit` | **520 test, 544.926 assertion — 1 gagal** |
| Kegagalan | `MembershipRegistrationFormTest::test_membership_page_renders_…` |
| Status kegagalan | **Pra-eksisting** — sudah terbukti gagal tanpa perubahan ini (`git stash` + run → tetap gagal), penyebab: `assertSee('1. Data & Alamat')` vs HTML `&amp;` di `member-registration-form.blade.php:43` |

Bukti isolasi `BranchIsolationTest` (23 test):
validasi & persistensi switch cabang (termasuk penolakan slug tak dikenal),
isolasi katalog & 404 produk cabang lain, keranjang terpisah & bertahan saat
pindah cabang, penolakan varian cabang lain, checkout stamp cabang + nomor
`PS-{CODE}-…`, penolakan keranjang campur, voucher per cabang vs global,
admin cabang hanya lihat data cabangnya, super admin lihat semua + switcher
men-scope query, origin ongkir & payload Biteship mengikuti cabang order +
`origin_snapshot`, master data cabang (kode, pos, koordinat, maps),
4 test webhook DOIT (paid + branch, idempoten, signature palsu).

## 15. Verifikasi Teknis & Quality Gate

| Pemeriksaan | Hasil |
|-------------|-------|
| `./vendor/bin/phpunit` | 520 test, 1 kegagalan pra-eksisting |
| `./vendor/bin/pint` (file yang diubah) | OK (dirapikan) |
| `npm run build` (Vite) | OK |
| `php artisan migrate:fresh` + seeder + rollback 2 langkah + migrate ulang | OK |
| `php artisan branch:audit` | OK (read-only) |
| `php artisan route:list --name=branch` | route `branch.switch` terdaftar |

## 16. Risiko & Catatan Operasional

1. **Test pra-eksisting gagal** (`MembershipRegistrationFormTest`) — bukan akibat
   pekerjaan ini; perlu diperbaiki terpisah (assert `&amp;` atau `assertSee(..., false)`).
2. **Data lama `branch_id = NULL`** — perlu pemetaan manual sebelum go-live;
   storefront/admin tetap aman (graceful saat `branches` kosong, tapi data NULL
   tidak akan tampil di katalog cabang tertentu sampai dipetakan).
3. **Kunci UNIQUE berubah** — produk/voucher dengan slug/sku/kode sama boleh ada
   di dua cabang (memang diinginkan). Perlu komunikasi ke tim agar tidak kaget.
4. **Sesi admin switcher** — super admin yang berpindah cabang menyimpan
   `admin_active_branch_slug` di session; pastikan sesi di-invalidasi saat logout.
5. **`origin_snapshot`** — data cabang yang berubah di masa depan tidak mengubah
   riwayat pengiriman lama (by design).
6. **Migrations** — jalankan `branch:audit` sebelum & sesudah migrasi; jangan
   jalankan `migrate:fresh` di produksi.

## 17. Status Akhir & Checklist Deploy (Butuh Persetujuan)

**Status: SELESAI di lokal, BELUM dideploy. Tidak ada perubahan produksi.**

Checklist sebelum deploy (semua butuh persetujuan eksplisit):

- [ ] Backup database produksi penuh.
- [ ] Jalankan migrasi di staging lebih dulu; verifikasi `up` + `down` aman.
- [ ] `php artisan branch:audit` di produksi, catat baris `branch_id = NULL`.
- [ ] `php artisan db:seed --class=BranchSeeder --force` (data resmi PUR/PBG).
- [ ] Putuskan & jalankan pemetaan `branch_id` data lama secara manual (jangan asumsi PUR).
- [ ] Konfigurasi origin cabang (nama, alamat, kode pos, koordinat) di Biteship.
- [ ] Konfigurasi DOIT webhook secret & URL webhook untuk kedua cabang bila berbeda.
- [ ] Buat akun admin cabang (role + `branch_id`) & super admin (`branch_id = NULL`).
- [ ] Verifikasi switcher cabang storefront & switcher cabang admin.
- [ ] Smoke test: katalog PUR vs PBG, keranjang terpisah, checkout, voucher,
      ongkir origin per cabang, webhook DOIT idempoten, admin isolasi.
- [ ] Rollback plan: siapkan `php artisan migrate:rollback --step=2` (aman, additive).
- [ ] Pantau log setelah deploy (webhook, shipping, error 403 lintas cabang).
