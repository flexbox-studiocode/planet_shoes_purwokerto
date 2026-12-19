# Data Wilayah Administrasi Indonesia

Dataset ini digunakan untuk mengisi tabel `provinces`, `regencies`, `districts`, `villages`, dan `customer_addresses`.

## Sumber dan Lisensi

- Kode dan nama wilayah mengikuti **Kepmendagri Nomor 300.2.2-2138 Tahun 2025** (Pemberian dan Pemutakhiran Kode, Data Wilayah Administrasi Pemerintahan, dan Pulau).
- Data level 1–4 (`provinces.csv`, `regencies.csv`, `districts.csv`, `villages.csv`) diambil dari [prodhokter/dataset-wilayah-indonesia](https://github.com/prodhokter/dataset-wilayah-indonesia) (MIT), hasil normalisasi resmi dari [cahyadsn/wilayah](https://github.com/cahyadsn/wilayah) (MIT).
- Kolom `postal_code` pada `villages.csv` berasal dari [cahyadsn/wilayah_kodepos](https://github.com/cahyadsn/wilayah_kodepos) (MIT).

## Baseline

- 38 provinsi
- 514 kabupaten/kota
- 7.285 kecamatan
- 83.762 desa/kelurahan

## Format

- Kode wilayah disimpan sebagai string agar leading zero terjaga.
- `provinces.csv`: `id,name`
- `regencies.csv`: `id,province_id,name`
- `districts.csv`: `id,regency_id,name`
- `villages.csv`: `id,district_id,name,postal_code`

## Import

```bash
php artisan regions:import
```
