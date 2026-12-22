# Rencana implementasi frontend — simulasi verifikasi email dan reset kata sandi

Proyek — Planet Shoes Purwokerto

Scope disepakati 22 Desember 2026 — frontend saja dengan simulasi OTP. Rencana ini menggantikan scope sebelumnya yang mencakup layanan OTP Laravel dan pengiriman email.

## Tujuan

Mendemonstrasikan pengalaman pendaftaran akun dan pemulihan kata sandi melalui kode enam digit yang dapat dicoba pada frontend preview lokal dan static preview Vercel.

## Alur

- Pendaftaran: `/daftar` → `/akun/verifikasi-email` → `/akun/verifikasi-email/berhasil` → katalog atau halaman masuk.
- Reset: `/masuk` → `/akun/lupa-kata-sandi` → `/akun/verifikasi-reset` → `/akun/reset-kata-sandi` → `/masuk` dengan konfirmasi sukses simulasi.
- OTP demo enam digit, kadaluarsa 10 menit, kirim ulang setelah 60 detik, dan paling banyak lima percobaan salah dalam 10 menit.
- Alamat email ditampilkan tersamarkan. Kode demo hanya tersedia dalam sessionStorage pengujian. Password, nama, dan alamat email lengkap tidak disimpan dalam state simulasi.
- Halaman verifikasi dan reset menolak akses langsung tanpa state yang sesuai. Refresh halaman mempertahankan state sampai batas durasi. Pengiriman ulang membuat kode lama tidak berlaku.

## Arsitektur dan file

| File | Peran |
|---|---|
| `resources/js/auth-preview-state.js` | State challenge, expiry, resend, dan izin reset demo |
| `resources/js/auth-preview.js` | Integrasi form, input OTP, countdown, perpindahan halaman, dan pesan hasil |
| `resources/views/login.blade.php`, `resources/views/register.blade.php`, `resources/views/authpreview/` | UI static preview dan form yang konsisten dengan storefront |
| `resources/css/auth-preview.css` | Slot OTP, badge simulasi, state, dan responsive styling yang khusus preview |
| `scripts/preview.mjs`, `scripts/prerender.mjs`, `resources/seo/metadata.json` | Penyajian local/Vercel static preview, dynamic import, dan noindex |
| `resources/js/language.js` | Terjemahan Indonesia/Inggris |
| `tests/Frontend/auth-preview-state.test.mjs`, `tests/Browser/auth-preview.mjs` | Pengujian state dan alur end-to-end melalui browser |

Simulasi menggunakan `sessionStorage` per tab untuk challenge, batas waktu, alamat tersamarkan, dan status demo. Tidak ada request mutasi ke server. Rute dan tampilan autentikasi pelanggan yang dilayani Laravel menggunakan mekanisme yang sebelumnya sudah ada. Integrasi OTP email nyata membutuhkan pekerjaan backend terpisah.

## Kriteria penerimaan

- Form pendaftaran yang valid mengarahkan pengguna ke input OTP, dan OTP benar menuju layar sukses.
- Kode salah, kadaluarsa, kirim ulang, dan batas percobaan mempunyai state visual dan perilaku yang konsisten.
- Reset password hanya dilanjutkan setelah kode demo berhasil diverifikasi, dengan validasi konfirmasi password sebelum kembali login.
- Pengguna dapat paste kode, mengubah alamat, menggunakan input keyboard dan tombol tampilkan/sembunyikan password.
- Halaman sukses, error, dan form tetap dapat digunakan pada lebar 320, 375, 768, dan 1440 px.
- Halaman demo tersedia pada preview lokal dan hasil static prerender, tidak terindeks, dan kontrol submit disabled ketika JavaScript belum tersedia.
- Tidak ada penyimpanan password atau perubahan autentikasi Laravel, serta seluruh request mutasi demo dihindari.

## Validasi

Jalankan `npm test`, `npm run test:smoke`, `npm run test:vercel`, `npm run build`, dan `npm run test:auth-preview` (memerlukan browser Playwright Chromium, Firefox, dan WebKit yang terpasang). Instal browser dengan `npx playwright install chromium firefox webkit` bila perlu.

Jalankan `npm run preview` lalu buka `/daftar` atau `/masuk`. Gunakan alamat email dan password contoh. Saat halaman verifikasi terbuka, ambil kode untuk pengujian manual melalui konsol browser dengan `JSON.parse(sessionStorage.getItem('planet-shoes:auth-demo')).code`. Kode tidak ditampilkan pada antarmuka verifikasi.
