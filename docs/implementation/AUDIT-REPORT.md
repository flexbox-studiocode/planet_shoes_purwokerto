# AUDIT REPORT — Planet Shoes Purwokerto

**Tanggal audit:** 2026-12-31
**Branch kerja:** `feature/planet-shoes-full-implementation`
**Base commit:** `d97f51d` (`origin/main`, sudah mencakup seluruh `feature/brand-address-map-instant-delivery` @ `63da3b1` plus 28 commit PR #117–#124)
**Stack terverifikasi:** Laravel 13, PHP 8.4, MySQL 8.4, Blade, Tailwind CSS v4, Alpine.js v3.14, Vite v7, PHPUnit 12.5, Laravel Pint v1.24.

---

## 1. Ringkasan Eksekutif

Repository `planet_shoes_purwokerto` sudah memiliki fondasi e-commerce multi-cabang (`purwokerto` & `purbalingga`) yang matang: katalog produk multi-varian, keranjang berbasis cabang, checkout dengan peta GPS/wilayah, integrasi Biteship, Instant Planet Shoes khusus Purwokerto, DOIT.id (historis), Brevo email, chatbot AI multi-provider, membership & loyalty points, dan sistem tiket pengaduan dasar.

Namun, audit menemukan **sejumlah gap kritis** yang harus diselesaikan agar sistem siap transaksi manual penuh, aman secara inventori, dan memiliki workflow retur/penukaran yang utuh:

1. **Belum ada reservasi stok atomik saat checkout** (`InventoryService::deductForPaidOrder` hanya memotong stok saat pembayaran lunas — dua pelanggan bisa membeli stok terakhir secara bersamaan).
2. **Belum ada status verifikasi pembayaran manual yang eksplisit** (`OrderStatus` belum memiliki `payment_under_review`, `payment_rejected`, `expired`; `PaymentStatus` belum memiliki `under_review`, `rejected`).
3. **Upload bukti pembayaran menghapus bukti lama** (`OrderStatusController::uploadProof` memanggil `Storage::disk('local')->delete($payment->proof_path)` — tidak ada tabel histori bukti pembayaran).
4. **Metode pembayaran manual hanya 1 konfigurasi statis dari `.env`** — belum mendukung 5 metode pusat (QRIS statis resmi, BCA, BNI, BRI 1, BRI 2) berbasis database + CMS Super Admin + snapshot pembayaran + expiry 12 jam + reminder jam ke-6 dan ke-10.
5. **Bug isolasi cabang pada pengaduan** — `ComplaintService::create()` tidak mengisi `branch_id` sehingga tiket pelanggan tidak muncul di dashboard cabang dan memicu `403` saat diakses Admin cabang melalui `BranchScope::authorize()`.
6. **Belum ada workflow retur & penukaran produk terstruktur** (kebijakan berbasis prioritas, pemilihan barang pengganti, reservasi stok pengganti, inspeksi fisik sebelum restock, catatan konsultasi WhatsApp).
7. **Audit log belum terpusat** — belum ada tabel `audit_logs` lintas modul untuk login/logout, perubahan rekening/QRIS, produk, harga, stok, order, pembayaran, retur, dan permission.
8. **Pengelolaan role & permission Admin** masih read-only (`OperationsController::roles()` hanya menampilkan daftar admin; belum ada CRUD/aktivasi & penguatan isolasi cabang).

---

## 2. Audit Arsitektur Repository

| Komponen | Kondisi Saat Ini | Catatan |
|---|---|---|
| Routes | `routes/web.php` (173 baris), `routes/admin.php` (205 baris), `routes/console.php` (29 baris) | Terstruktur rapi, prefix Bahasa Indonesia, middleware `admin:<ability>` dan `customer.verified` aktif. |
| Models | 44 model Eloquent di `app/Models/` | Sudah memakai `scopeForBranch()` pada tabel inti. |
| Services | 40+ service terorganisir per domain (`Checkout`, `Inventory`, `Payment`, `Shipping`, `Support`, `Branch`, `Member`, `Mail`, `Chatbot`) | Service layer kuat; perlu `AuditLogService`, `PaymentMethodService`, `StockReservationService`, `ReturnExchangeService`. |
| Enums | `OrderStatus`, `PaymentStatus`, `InventoryMovementType`, `ProductStatus` | Perlu perluasan `OrderStatus`, `PaymentStatus`, `InventoryMovementType` (additive, backward-compatible). |
| Middleware | `EnsureAdmin`, `ResolveAdminBranch`, `ResolveStorefrontBranch`, `EnsureActiveCustomer`, `EnsureVerifiedCustomer`, `SecurityHeaders`, `PreventUnintendedIndexing`, `RedirectWwwToApex` | Tidak ada celah dasar; perlu audit ketat pada query scoping lintas cabang dan `User::belongsToBranch()`. |
| Jobs & Scheduler | `SendTransactionalEmail`, scheduler `account:purge-deleted` (02:30) | Perlu command & schedule untuk expiry order/reservasi stok (12 jam) dan reminder pembayaran (jam ke-6 & ke-10). |
| Assets QRIS | `public/assets/qris-planet-shoes.png` (556x739 PNG) sudah ada (dipakai wizard membership). File asli high-res dari owner (908x1280 JPEG) akan disimpan utuh tanpa kompresi/crop sebagai asset utama `manual_qris`. | Kedua file menyimpan QRIS NMID `ID1023269523933` (`PLANET SHOES`, `A01`). |
| Testing | 73 file Feature test PHPUnit, 30+ Playwright browser scripts, frontend node tests | Fondasi pengujian sangat baik. |

---

## 3. Audit Fitur (24 Area)

| # | Fitur | Status | Temuan & Risiko |
|---|---|---|---|
| 1 | Customer storefront | Berjalan | Multi-cabang Purwokerto & Purbalingga sudah sinkron. |
| 2 | Registrasi & login | Berjalan | Guard `customer` terpisah dari `web` (admin). Rate limit aktif. |
| 3 | Email verification (OTP) | Berjalan | Middleware `customer.verified` melindungi akun & checkout. |
| 4 | Customer profile | Berjalan | Profil, password, hapus akun dengan retensi. |
| 5 | Address management | Berjalan | Alamat + koordinat peta GPS + metadata wilayah. |
| 6 | Product catalog | Berjalan | Branch-scoped, soft deletes/trash, multi-photo gallery. |
| 7 | Product variants | Berjalan | Ukuran, warna, SKU, harga, berat (`weight_grams`). |
| 8 | Stock management | Parsial | Ada `inventories` + `inventory_movements`, **belum ada reservasi stok**. |
| 9 | Branch selection | Berjalan | `BranchContext` server-validated. |
| 10 | Cart | Berjalan | `CartService` branch-scoped + pilihan item. |
| 11 | Checkout | Parsial | Harga/diskon/ongkir dihitung ulang server-side, tetapi **belum mereservasi stok** dan belum mengatur `payment_deadline_at` (12 jam). |
| 12 | Voucher & promo | Berjalan | Kuota atomik `consumeQuota()`. Perlu dipastikan dikembalikan bila order expired/batal (cek saat Fase 2). |
| 13 | Payment | Parsial | DOIT.id (historis) berjalan; pembayaran manual masih 1 metode tunggal dari `.env` tanpa CMS metode, snapshot rekening, expiry 12 jam, dan reminder. |
| 14 | Payment proof | Gap Kritis | Disimpan di disk `local` private, namun **upload ulang menghapus file lama** (`Storage::delete`). Tidak ada tabel histori bukti. |
| 15 | Order management | Parsial | Transisi dasar ada, belum ada status `payment_under_review`, `payment_rejected`, `expired`, serta audit log terpadu. |
| 16 | Biteship | Berjalan Baik | Origin dari tabel `branches` (koordinat resmi Purwokerto & Purbalingga terverifikasi di migration `2026_12_31_000005`). Webhook signature check + idempotency + recovery duplicate `reference_id` sudah ada. Perlu penyempurnaan audit log request/response aman & kebijakan handling event tidak dikenal. |
| 17 | Instant delivery | Berjalan Baik | Strictly Purwokerto-only, Purbalingga disabled, CMS settings & handover proof sudah ada. |
| 18 | Customer complaint | Bug Kritis | `ComplaintService::create()` **tidak mengisi `branch_id`**, tidak menyimpan `order_item_id`, dan `supportUsers()` tidak branch-scoped. |
| 19 | WhatsApp consultation | Parsial | Ada tautan `wa.me` dasar, belum ada catatan konsultasi WA terstruktur & pengelolaan nomor WA CS terpusat yang terintegrasi dengan tiket. |
| 20 | CMS | Parsial | Katalog, event, banner, cabang, AI, promo, member lengkap. **Belum ada CMS metode pembayaran manual, QRIS, kebijakan retur, dan retur/penukaran.** |
| 21 | Super Admin | Berjalan | Akses penuh lintas cabang; perlu manajemen admin/role yang bisa menambah/mengubah/mengaktifkan admin cabang. |
| 22 | Admin Purwokerto | Berjalan | Pinned ke cabang Purwokerto, memiliki akses Instant Delivery. Perlu audit penuh semua endpoint dari potensi IDOR lintas cabang. |
| 23 | Admin Purbalingga | Berjalan | Pinned ke cabang Purbalingga, ditolak dari Instant Delivery. Perlu perbaikan `branch_id` pada `complaints` agar tiket Purbalingga bisa diakses. |
| 24 | Dashboard & laporan | Parsial | Dashboard & CSV export branch-scoped sudah ada, **belum menampilkan breakdown pembayaran manual (under review, rejected, expired), shipment bermasalah, pengaduan/retur/penukaran, dan ringkasan lintas cabang untuk Super Admin**. |

---

## 4. Audit Integrasi Eksternal

| Integrasi | Status | Kebijakan |
|---|---|---|
| **DOIT.id** | Aktif di kode (historis) | **Dipertahankan** agar transaksi historis tetap dapat diakses & direkonsiliasi. Transaksi baru menggunakan pembayaran manual (QRIS + 4 rekening bank). Flag `DOIT_ENABLED=false` direkomendasikan di production setelah cutover. |
| **Biteship** | Terintegrasi (`POST /v1/rates/couriers`, `POST /v1/orders`, `GET /v1/trackings/{id}`, webhook) | Koordinat origin resmi cabang sudah di `branches` table. Perlu verifikasi snapshot biaya aktual, retry idempoten, dan audit log payload aman (tanpa bocorkan API key). |
| **Brevo** | Terintegrasi (`BrevoMailService` + `SendTransactionalEmail` job) | Digunakan untuk OTP, reset password, notifikasi order, reminder pembayaran jam ke-6/ke-10, pengaduan, dan retur/penukaran. |

---

## 5. Temuan Keamanan Awal

1. **Tinggi — `ComplaintService::create()` tanpa `branch_id`**: Menyebabkan tiket baru tidak memiliki owner cabang sehingga tidak tampil pada queue Admin cabang dan berisiko tidak terpantau.
2. **Tinggi — `ComplaintController::supportUsers()` tidak branch-scoped**: Mengambil admin dari semua cabang.
3. **Sedang — `User::belongsToBranch()`**: Mengembalikan `true` jika user non-super-admin memiliki `branch_id === null` (kompatibilitas legacy). Perlu diverifikasi dan diperketat untuk role operasional.
4. **Sedang — `OrderStatusController::uploadProof()`**: Menghapus histori bukti pembayaran lama dan belum memvalidasi MIME asli secara ketat seperti `ComplaintService` (sebaiknya cek MIME dari server-side detector + UUID filename).
5. **Sedang — Belum ada `AuditLog` terpusat**: Aksi sensitif (login/logout, ubah rekening/QRIS, ubah permission, approval pembayaran, retur/penukaran) belum tercatat dalam satu ledger immutable.
6. **Rendah — `ReportController` & `DashboardController`**: Query omzet sudah filter `payment_status = paid` dan `order_status != cancelled` sehingga tidak double-counting, tetapi `PaymentController::index()` belum memisahkan status `under_review` dan `rejected`.
