# Delete and permission matrix

This branch does not add cross-module delete endpoints or bulk-delete behavior. Existing module-specific controllers, authorization, foreign-key constraints, archive/soft-delete behavior, and audit workflows remain authoritative; this document is not approval for hard deletes.

| Data class | Safe default | Status in this change |
|---|---|---|
| Orders, verified payments, shipment/tracking history, inventory movements, audit logs | Preserve history; use status transitions or correction workflows | No new delete path |
| Products, categories, brands, content, promotions | Existing module archive/dependency rules | No new cross-module delete path |
| Customers, complaints, returns, memberships | Preserve transaction/conversation history and privacy controls | No new delete path |
| Backups | Existing authorized archive deletion/audit behavior | Unchanged |

Any future delete/bulk action needs per-item authorization, branch validation, dependency preview, transaction-aware behavior, and an audit record. A generic Control Center link does not grant authorization.
