# Desain Log Sistem

Log Sistem memakai tabel append-only `system_activity_logs`.

Kolom mencakup waktu WIB, severity, component, event, message, execution ID, objek terkait, duration, result, dan context yang sudah direda.

Kunci sensitif direda melalui `AuditLogService::redact()`. Model menolak update dan delete pada application level.
