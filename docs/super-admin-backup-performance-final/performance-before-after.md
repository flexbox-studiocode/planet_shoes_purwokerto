# Performance comparison

## What is measured

Completed exports record module-export duration, ZIP finalization, archive checksum, media checksum duration/bytes, storage-copy duration, cumulative database query count/time, peak PHP memory, source media bytes, and total duration in `backups.report.performance`. Live backend progress and temporary archive size are exposed via `GET /admin/backups/{backup}/status`.

## Local database-queue benchmark (verified)

Measured on isolated `planet_shoes_testing` (MySQL + local disk + real `database` queue worker via `queue:work database --queue=backups --once`), using 300 products, 1,200 variants, 1,200 inventory rows, and 300 GD-generated PNG files (`categories`, `brands`, `products`, `stock`):

| Metric | Measured Value |
|---|---|
| `preview_ms` (no checksum pass) | 46 ms |
| `queued_jobs_before_worker` | 1 |
| `remaining_jobs_after_worker` | 0 |
| `failed_jobs` | 0 |
| `worker_wall_ms` | 550 ms |
| `total_ms` | 518 ms |
| `module_export_ms` | 490 ms |
| `zip_finalize_ms` | 13 ms |
| `archive_checksum_ms` | 1 ms |
| `media_checksum_ms` | 0 ms (109,904 bytes) |
| `storage_copy_ms` | 1 ms |
| `database_query_count` | 32 queries (61 ms total) |
| `peak_memory_bytes` | 56,102,912 (~53.5 MiB) |
| `total_records` / `total_files` | 1,502 records / 300 files |
| `archive_size` | 236,690 bytes (231,14 KB) |

## Queue worker & memory hardening

- `BackupExportService` registers its query listener once per event dispatcher instance (`WeakReference`), preventing memory growth across long-lived queue worker runs while keeping accurate metrics across test resets.
- `RunBackupImportJob` now implements `failed()` so exhausted import jobs log safely to `system_activity_logs`.
- Note: A representative anonymized multi-GB (33k-record / 12k-media) staging/production snapshot is not available in this local workspace. Run the same anonymized snapshot on baseline vs candidate builds on the target host for multi-GB before/after comparison.
