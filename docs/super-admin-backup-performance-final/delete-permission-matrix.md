# Delete and permission matrix

Every destructive endpoint requires server-side authentication, role verification, branch validation, explicit confirmation, dependency checks, and audit logging.

| Data class | Allowed actions in Control Center | Protection / Guard |
|---|---|---|
| Orders, payments, shipments, tracking history, inventory movements, audit logs | Read-only (no delete endpoint) | Rejected by strict module allowlist (`422`) |
| Customers | `activate`, `suspend` | No hard delete; transaction history preserved |
| Products | `activate`, `archive`, `trash`, `restore`, `force_delete` | `force_delete` skips items with `order_items`; branch-scoped; storage cleaned |
| Categories | `activate`, `archive`, `delete` | `delete` skips items referenced by products or subcategories |
| Brands | `activate`, `archive`, `delete` | `delete` skips items referenced by products |
| Promotions | `activate`, `archive`, `delete` | `delete` skips items referenced by `promotion_usages` |
| Events | `publish`, `archive`, `delete` | Branch-scoped; removes public event images on delete |
| Banners | `activate`, `archive`, `delete` | Branch-scoped; removes public banner image on delete |
| Backups | `delete_archive` | Uses `Backup::canDeleteArchive()`; removes ZIP only, retains immutable audit record |

## Authorization

- `GET /admin/control-center` and `POST /admin/control-center/bulk-action` require both `admin:manage-settings` middleware and `User::isSuperAdmin()` controller guard.
- Branch admins (PUR/PBG) and operational roles (product/order/service/staff) receive `403`.
- When Super Admin selects a specific branch via `cabang`, bulk actions targeting another branch's records are safely skipped without mutating data.
