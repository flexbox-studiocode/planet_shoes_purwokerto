# Desain Log Admin

Log Admin memakai tabel `audit_logs` yang bersifat append-only.

Setiap record memuat aktor, role, cabang, action, object type/ID, old/new values, metadata, IP, dan user agent. Data login, perubahan stok/pesanan/pembayaran, backup, restore, hak akses, dan tindakan CMS dicatat melalui `AuditLogService`.

User/admin biasa tidak dapat mengubah atau menghapus audit trail melalui model.
