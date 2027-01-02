# Deployment Guide

## Rollout

1. Jalankan migration `2027_01_03_000002_create_system_activity_logs_table.php`.
2. Jalankan queue worker untuk export/import besar.
3. Pastikan private disk backup tersedia dan writable.
4. Verifikasi permission Super Admin.
5. Jalankan smoke test backup, logs, dan branch filter.

## Rollback

Rollback kode dilakukan melalui deployment rollback pada PR yang telah disetujui. Migration dapat dibatalkan dengan `php artisan migrate:rollback --step=1` hanya jika tabel sistem tidak digunakan dan setelah approval.
