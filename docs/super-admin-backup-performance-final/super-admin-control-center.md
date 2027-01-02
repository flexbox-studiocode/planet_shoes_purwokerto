# Super Admin Control Center

The `/admin/control-center` page is a Super Admin-only operational hub backed by `ControlCenterController` (`GET /admin/control-center` and `POST /admin/control-center/bulk-action`).

## Capabilities

- **Branch scoping:** Uses the backend `BranchScope` service (`Semua Cabang`, `Purwokerto`, `Purbalingga`) across both KPI overview queries and every tabbed list/bulk action.
- **Overview tab:** Live database counts for Produk, Pesanan, Pembayaran, Varian stok, Pelanggan, and Riwayat backup, plus role-authorized module links, Audit & Pengaturan global links, and latest backup status.
- **Management tabs with search, status filter, pagination, and safe bulk actions:**
  - `products`: activate, archive, trash (soft delete), restore, safe force_delete (blocked if referenced by `order_items`).
  - `categories`: activate, archive, safe delete (blocked if referenced by products or subcategories).
  - `brands`: activate, archive, safe delete (blocked if referenced by products).
  - `promotions`: activate, archive, safe delete (blocked if referenced by `promotion_usages`).
  - `events`: publish, archive, delete (cleans up public images).
  - `banners`: activate, archive, delete (cleans up public image).
  - `customers`: activate, suspend (hard delete intentionally disallowed).
  - `backups`: safe archive file deletion (`canDeleteArchive()`, preserves immutable audit row).
- **Protected histories:** Orders, payments, shipments, inventory movements, and audit logs are rejected by the bulk-action allowlist and never exposed for deletion.
- **Confirmation & audit:** Destructive actions require explicit confirmation (`confirmed=1`) via accessible modal UI and record per-item `AuditLog` entries plus a batch `SystemActivityLog` summary.
- **Pagination:** Uses the CMS `admin.partials.pagination` component (no Tailwind `->links()` dependency).
