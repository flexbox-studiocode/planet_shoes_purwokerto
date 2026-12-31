# BACKUP & RESTORE GUIDE — Planet Shoes Purwokerto

## Yang Harus Di-backup

1. **Database MySQL 8.4** (seluruh tabel transaksi, katalog, pembayaran, bukti metadata, audit log).
2. **Private storage** (`storage/app/private/`): bukti pembayaran (`payment-proofs/`), lampiran pengaduan (`complaints/`), gambar QRIS yang diunggah melalui CMS (`payment-assets/`), dan handover proof instant delivery.
3. **File konfigurasi `.env`** (disimpan di secret manager/vault terenkripsi, **bukan** di Git).

## Prosedur Backup (VPS)

```bash
TIMESTAMP=$(date +%Y%m%d_%H%M%S)
mysqldump --single-transaction --routines --triggers -u "$DB_USERNAME" -p "$DB_DATABASE" | gzip > "backup_db_${TIMESTAMP}.sql.gz"
tar -czf "backup_private_storage_${TIMESTAMP}.tar.gz" storage/app/private
```

## Prosedur Restore (Uji Rutin di Staging)

```bash
gunzip -c backup_db_YYYYMMDD_HHMMSS.sql.gz | mysql -u "$DB_USERNAME" -p "$DB_DATABASE"
tar -xzf backup_private_storage_YYYYMMDD_HHMMSS.tar.gz -C /path/to/app
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
```

## Verifikasi Pasca-Restore

1. Pastikan jumlah baris `orders`, `payments`, `payment_proofs`, `stock_reservations`, dan `audit_logs` sesuai snapshot.
2. Pastikan Admin dapat mengunduh satu contoh bukti pembayaran historis dari `/admin/payments`.
3. Pastikan file QRIS aktif tampil di halaman checkout/pembayaran.
