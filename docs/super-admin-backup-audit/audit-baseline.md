# Audit Baseline

Tanggal audit: 3 Januari 2027.

Repository berada pada `origin/main` pada commit awal branch, dan worktree dibuat dari `origin/main`.

## Temuan Awal

- Backup & Restore sudah tersedia melalui `BackupController`, `BackupExportService`, `BackupImportService`, `BackupArchiveValidator`, dan job queue.
- Backup menggunakan archive ZIP terstruktur, manifest/checksum, staging import, entity map, dan branch scope.
- Branch admin dipatok ke cabang; Super Admin dipatok ke semua cabang atau satu cabang aktif.
- Audit administratif sudah tersimpan di tabel `audit_logs` dan memiliki redaksi kunci sensitif.
- Log aktivitas sebelumnya merupakan gabungan pesanan, audit, stok, dan pembayaran; belum terbagi secara eksplisit menjadi Log Sistem dan Log Admin.
- Penghapusan arsip backup sudah ada untuk satu arsip, tetapi belum ada operasi bulk.
- Halaman produk belum memiliki selector cabang lintas cabang yang berbasis query string.
- Queue export/import sudah tersedia, tetapi timeout perlu dinaikkan untuk arsip besar.

## Batas Audit

Pengujian dilakukan pada database lokal/testing. Tidak ada restore atau mutasi production.
