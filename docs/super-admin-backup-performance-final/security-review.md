# Security review

No production data or live service was accessed.

## Verified controls

- **Super Admin Control Center:** `GET /admin/control-center` and `POST /admin/control-center/bulk-action` enforce both `admin:manage-settings` middleware and `User::isSuperAdmin()` inside `ControlCenterController`. Branch admins (PUR/PBG) and operational roles receive `403`.
- **Cross-branch enforcement:** Bulk actions enforce the active `BranchScope`; targeting another branch's records safely skips them without mutating data.
- **Protected histories & dependency guards:** Orders, payments, shipments, tracking history, inventory movements, and audit logs are blocked by the strict module allowlist (`422`). Customers only allow `activate`/`suspend` (`422` for delete). Products with `order_items`, categories/brands with products, and promotions with `promotion_usages` are skipped on delete.
- **Confirmation & rate limiting:** Destructive bulk actions require `confirmed=1` (`422` otherwise) and are throttled (`throttle:30,1,control-center-bulk`).
- **Audit trail:** Every item mutation records an `AuditLog` entry (`source = control_center`); each batch records a `SystemActivityLog` summary.
- **Backup archive safety:** Private storage download path, media path jail, symlink rejection, MIME/extension validation, SHA-256 manifest, and credential exclusion remain enforced.
- **Dependency audits:** `composer audit --no-interaction` reported **0 advisories**; `npm audit --audit-level=high` reported **0 vulnerabilities**.
- **Queue error handling:** `RunBackupExportJob` and `RunBackupImportJob` both implement `failed()` logging sanitized exception metadata to `system_activity_logs`.
- **Cache invalidation:** Storefront chrome and catalog listing caches invalidate on model mutations (`Product`, `ProductVariant`, `ProductImage`, `Inventory`, `Review`, `Category`, `Brand`, `Banner`).
