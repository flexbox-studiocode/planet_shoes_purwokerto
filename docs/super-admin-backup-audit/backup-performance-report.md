# Laporan Performa Backup

## Perubahan

- Ringkasan modul tetap dihitung ulang sebelum export final; preview tidak memakai cache sebagai sumber final.
- Ringkasan daftar modul menggunakan cache UI singkat 30 detik untuk mengurangi query berulang.
- Export dan import job menggunakan timeout satu jam dan retry aman dua percobaan.
- Backoff retry ditetapkan 30 detik kemudian 120 detik.

## Pengukuran

Pengukuran benchmark tertutup dataset representatif masih perlu dijalankan pada staging dengan volume data produksi. Baseline aktual tidak boleh diklaim dari test unit.
