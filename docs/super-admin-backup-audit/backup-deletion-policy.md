# Kebijakan Penghapusan Backup

- Penghapusan hanya tersedia untuk Super Admin.
- Backup sedang diproses atau direstore tidak dapat dihapus.
- Masa retensi minimum dihormati melalui `Backup::canDeleteArchive()`.
- Penghapusan bulk membatasi 100 ID per permintaan.
- Hanya path storage milik record yang dihapus; path traversal tidak diproses.
- Metadata backup tetap disimpan untuk audit dan history.
- Seluruh penghapusan dicatat sebagai `backup.archive_deleted`.
