# Aplikasi pembayaran doit.id untuk ERPNext

Menerima QRIS, Virtual Account, dan transfer bank di ERPNext lewat doit.id.
Pelanggan diarahkan ke halaman bayar doit.id, lalu Payment Request-nya
berpindah ke Paid begitu pembayarannya masuk.

- Nama teknis aplikasi: `doit_payments`
- ERPNext yang didukung: **v14, v15, v16** (kontraknya sama persis di semua)
- Butuh aplikasi `payments` (di situlah doctype Payment Gateway tinggal)
- Lisensi: MIT

## Pasang

```bash
cd ~/frappe-bench
unzip ~/doit-erpnext.zip -d /tmp/doit
bench get-app payments          # lewati bila sudah terpasang
bench get-app /tmp/doit/doit_payments
bench --site <situs> install-app doit_payments
```

Lalu di ERPNext:

1. Cari **Doit Settings**.
   - *API key* dan *Signing secret*: ambil di portal doit.id, menu Developer.
     Pakai kunci `pb_test_` untuk mencoba, `pb_live_` saat siap menerima uang
     sungguhan. Aplikasi menolak nilai yang jelas bukan API key, karena
     menukarnya dengan signing secret adalah kesalahan yang mudah terjadi.
   - Simpan, lalu tekan **Periksa koneksi**. Tombol itu hanya membaca daftar
     metode, tidak membuat tagihan.
   - Salin **Webhook URL** yang muncul ke portal doit.id, menu Developer, pada
     aplikasi yang API key-nya dipakai. Tanpa itu pembayaran tidak akan pernah
     tercatat lunas dengan sendirinya.
2. Buat **Payment Gateway Account** untuk gateway `Doit`, mata uang IDR.
3. Pakai seperti gateway lain: Sales Invoice atau Sales Order, tombol Request
   Payment.

## Catatan

- **Mata uang.** Hanya IDR. Mata uang lain ditolak sebelum tagihan dibuat,
  dengan pesan yang menyebutkan sebabnya.
- **Metode.** Bawaannya pelanggan memilih sendiri di halaman bayar, mengikuti
  metode yang Anda aktifkan di portal doit.id.
- **Kembali sebelum membayar.** Pelanggan yang menutup halaman bayar sebelum
  mentransfer tidak dilempar ke "payment failed". Untuk Virtual Account dan
  transfer bank, belum dibayar saat itu juga adalah keadaan yang wajar, jadi
  yang tampil adalah halaman "menunggu pembayaran" dan pesanannya diperbarui
  sendiri begitu dana masuk.
- **Pembayaran telat.** Transfer yang masuk setelah tagihan kedaluwarsa tetap
  diproses bila webhook `payment.paid` menyusul.
- **Pengembalian dana** belum didukung dari dalam ERPNext.

### Payment Request yang menggantung di v15 dan v16

Kontrak gerbang pembayaran Frappe adalah memanggil `on_payment_authorized`
pada dokumen rujukan, dan semua gerbang resmi melakukannya. Tetapi doctype
Payment Request hanya mendefinisikan method itu di `version-14` dan di
`develop`; cabang `version-15` dan `version-16` tidak (diperiksa 31 Okt 2026).
Karena `run_method` Frappe diam saja untuk method yang tidak ada, di versi itu
pembayaran akan lunas di sisi doit.id sementara Payment Request-nya tetap
menggantung, tanpa pesan galat.

Aplikasi ini membaca ulang status dokumennya dari basis data setelah memanggil
`on_payment_authorized`. Kalau ternyata masih belum Paid dan dokumennya punya
`set_as_paid`, method itu yang dipanggil. Pada versi yang method-nya ada,
syarat itu tidak pernah terpenuhi, jadi Payment Entry tidak terbentuk dua kali.
Perilaku ini diuji untuk ketiga keadaan.

## Mengubah aplikasi ini

Seluruh logika ada di satu berkas,
`doit_payments/doit_payments/doctype/doit_settings/doit_settings.py`.

Uji tanpa Frappe, tanpa ERPNext, dan tanpa MariaDB:

```bash
python3 plugins/erpnext-doit/uji.py            # logika aplikasi
python3 plugins/erpnext-doit/uji.py --frappe   # + cocokkan dengan sumber asli v14-develop
```

Bagian `--frappe` mengunduh sumber `payments`, `frappe`, dan `erpnext` untuk
v14, v15, v16, dan develop lalu memastikan setiap nama yang dipakai aplikasi
ini memang ada di sana. Bagian itu juga yang menjaga asumsi tentang
`on_payment_authorized` di atas tetap benar: kalau ERPNext menambahkannya
kembali, ujinya gagal dan jaring pengamannya boleh dicabut.
