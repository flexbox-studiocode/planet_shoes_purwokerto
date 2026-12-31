# ROLE & PERMISSION GUIDE — Planet Shoes Purwokerto

## Level Pengelolaan

| Role | `role` | `branch_id` | Cakupan Akses |
|---|---|---|---|
| **Super Admin** | `admin` | `null` | Seluruh cabang (`Purwokerto` & `Purbalingga`), konfigurasi QRIS & rekening pusat (`/admin/payment-methods`), kebijakan retur & WhatsApp CS pusat, manajemen role admin (`/admin/settings/roles`), pengaturan cabang, integrasi, AI, audit log penuh, laporan gabungan & per cabang. |
| **Admin Purwokerto** | `admin` | ID Purwokerto | Terkunci di cabang Purwokerto: katalog, stok, order, verifikasi pembayaran, pengiriman reguler & **Instant Planet Shoes**, pengaduan, retur/penukaran, laporan cabang Purwokerto. |
| **Admin Purbalingga** | `admin` | ID Purbalingga | Terkunci di cabang Purbalingga: setara Admin Purwokerto untuk cabang Purbalingga. **Tidak memiliki akses** ke Instant Planet Shoes maupun data cabang Purwokerto. |
| **Admin Produk / Pesanan / Layanan** | `admin_produk` / `admin_pesanan` / `admin_layanan` | Wajib terisi ID cabang | Hak akses granular per modul, terkunci ke cabang masing-masing. |

## Enforcement Backend (Bukan Hanya UI)

- Middleware `admin:<ability>` (`EnsureAdmin`) memeriksa otorisasi pada setiap route.
- `ResolveAdminBranch` membersihkan session branch switcher untuk non-Super Admin.
- `BranchScope::authorize()` mengembalikan HTTP `403` untuk akses record lintas cabang (order, bukti pembayaran, shipment, pengaduan, retur/penukaran).
- Query list & dashboard/laporan selalu di-scope dengan `branch_id` sesuai user aktif.
- Akun Admin dapat dibuat, diubah peran/cabangnya, dan dinonaktifkan oleh Super Admin di `/admin/settings/roles` (Super Admin dicegah menonaktifkan akun sendiri). Semua aksi tercatat di `audit_logs`.
