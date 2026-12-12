# A. Ringkasan

Menampilkan halaman Masuk dan Daftar akun sesuai permintaan terbaru pemilik, mengganti popup informasi guest pada ikon profil. Implementasi ini adalah UI pratinjau, bukan autentikasi pelanggan aktif.

# B. Audit Awal

Branch `frontend/import-storefront`, working tree awal bersih, tiga commit lokal belum dipush. Ikon profil membuka guest-dialog dan GET login/register belum tersedia. Figma memiliki halaman akun yang sebelumnya belum diterapkan.

# C. Implementasi

- GET `/masuk` dan `/daftar`; GET `/login` dan `/register` mengarahkan ke URL Indonesia tersebut.
- Header profil dan navigasi bawah HP membuka Masuk. Tautan Daftar / Kembali ke halaman masuk menghubungkan kedua halaman; akses cabang tetap tersedia melalui header/footer.
- Layout dua kolom desktop dan banner ringkas di atas formulir HP menggunakan aset latar/logo lokal existing.
- Login: email, sandi, toggle visibilitas, checkbox Ingat saya, tautan Daftar, dan lanjut belanja tanpa akun.
- Daftar: nama, email, sandi, konfirmasi, checkbox persetujuan, validasi isian dan kecocokan sandi.
- Tombol kirim hanya memvalidasi isian di browser, menampilkan status bahwa autentikasi belum aktif, lalu menghapus isi sandi. Tidak membuat akun atau sesi login palsu.
- Lupa kata sandi membuka informasi status pemulihan, bukan mengklaim email reset telah dikirim.

Referensi: Figma `315:32921` / `315:32997` (desktop), `557:2450` / `557:5996` (mobile). Header/footer existing dipertahankan. Mask persegi di referensi diwujudkan memakai clipping overflow pada container, tanpa aset gambar screenshot halaman.

# D. File yang Berubah

- `app/Http/Controllers/Storefront/HomeController.php`
- `routes/web.php`
- `resources/views/login.blade.php` (baru)
- `resources/views/register.blade.php` (baru)
- `resources/views/partials/accountart.blade.php` (baru)
- `resources/views/partials/header.blade.php`
- `resources/views/partials/footer.blade.php`
- `resources/views/partials/dialogs.blade.php`
- `resources/css/account.css` (baru)
- `resources/css/app.css`
- `resources/js/account.js` (baru)
- `resources/js/storefront.js`
- `scripts/preview.mjs`
- `tests/Feature/HomeTest.php`
- `tests/Frontend/preview.test.mjs`
- `ACCOUNT-UI-REVIEW.md` (baru)

# E. Database

Tidak ada perubahan database, migration, model pelanggan, atau sistem auth. Backend guest existing tidak diubah.

# F. Testing

- `npm test`: 16 test lulus; kedua halaman baru ikut diperiksa dalam render preview.
- PHPUnit PHP 8.4.28: 3 test, 20 assertion lulus, melalui bootstrap dan salinan test di TEMP karena pemeriksaan akses file sandbox Windows. GET dua halaman dan alias diuji; POST ke keempat URL ditolak 405.
- Pint pada controller, routes, dan feature test: lulus setelah normalisasi line ending. Penulisan formatter langsung ditolak oleh pemeriksaan is_writable Windows; line ending diperbaiki melalui penulisan workspace, lalu Pint --test diulang.
- Browser Edge pada Laravel yang berjalan di `http://127.0.0.1:8001`: Masuk dan Daftar termuat; link Daftar berhasil; ikon profil pada mobile kembali ke Masuk.
- Desktop dan viewport 390 px diperiksa. Formulir Daftar diuji memakai data contoh: konfirmasi berbeda menampilkan pesan validasi; data valid menampilkan status pratinjau tanpa membuat akun dan kedua field sandi dikosongkan.
- Console yang terlihat hanya menampilkan informasi lazy image loading; tidak ada JavaScript error yang terlihat.
- `node --check resources/js/account.js` dan `git diff --check`: lulus.

# G. Build

`npm run build`: berhasil, 11 modul. Warning konfigurasi environment npm http-proxy tetap tidak menggagalkan build.

# H. Keamanan

Tidak ada endpoint POST autentikasi, request fetch, penyimpanan sandi di localStorage/sessionStorage, atau klaim login sukses. Field pratinjau tidak memiliki name sehingga fallback form tidak memasukkan kredensial ke URL. Tersedia keterangan jelas untuk memakai sandi contoh. Isian sandi dikosongkan setelah percobaan valid.

# I. Git

Commit dan percobaan push ditujukan ke `frontend/import-storefront`; hasil akhir dilaporkan di chat. Tidak melakukan force push atau merge main.

# J. Batas

Pendaftaran, login, Ingat saya, pemulihan sandi, serta penyimpanan profil belum terhubung backend. Permintaan terbaru telah mengizinkan tampilan Masuk/Daftar; tidak dianggap sebagai instruksi membuat sistem akun produksi atau mengubah database.

# K. Status Folder Terlindungi

Folder .docs/ dan .planet_shoes-planning/ tidak diubah.

# L. Status Pekerjaan

SELESAI DAN TERVERIFIKASI untuk tampilan dan interaksi pratinjau akun. Autentikasi backend belum diimplementasikan.
