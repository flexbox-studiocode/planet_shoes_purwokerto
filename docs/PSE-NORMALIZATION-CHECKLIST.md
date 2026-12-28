# Checklist Normalisasi Blokir TrustPositif — planetshoes.id

> Untuk dieksekusi **pemilik/penanggung jawab resmi Planet Shoes Purwokerto**.
> Tidak boleh dikirim di atas nama pemilik tanpa persetujuan tertulis.
> Jangan gunakan teknik penghindaran blokir (domain fronting, tunneling, proxy penyamaran) — gunakan jalur resmi ini.

## Fakta teknis (bukti audit 2026-12-27)

- Seluruh domain `planetshoes.id` (termasuk `test.planetshoes.id`) **terdaftar di blokir TrustPositif**.
- Ditegakkan via **DNS hijack** oleh sebagian ISP. Contoh terverifikasi: resolver IndiHome `118.98.44.10` → `internetpositif.id (36.86.63.185)` → HTTP 301 ke `https://internet-positif.info/`.
- HTTPS pada ISP tersebut gagal karena server blokir menolak TLS 1.3 dan sertifikatnya kedaluwarsa → browser: `ERR_SSL_VERSION_OR_CIPHER_MISMATCH`.
- ISP lain (contoh: Puskomedia, node Jakarta AS200177) tidak menegakkan → situs normal.
- Server Planet Shoes sendiri **sehat** (sertifikat Let's Encrypt valid s.d. 22 Mar 2027, TLS 1.2+1.3, redirect HTTP→HTTPS OK).
- IP server `217.216.146.40` **tidak** masuk daftar blokir IP — blokir hanya berbasis domain.
- Pencarian di mirror dataset PSE resmi tidak menemukan `planetshoes.id` → kemungkinan **belum terdaftar PSE Lingkup Privat**.

## Tahap A — Verifikasi & pendaftaran PSE

1. Cek status PSE di https://pse.komdigi.go.id (menu Cari PSE; pencarian butuh reCAPTCHA — manual).
2. Login OSS (oss.go.id) → pastikan NIB aktif dan KBLI mencakup perdagangan melalui media daring.
3. Daftarkan Sistem Elektronik (PB-UMKU): nama sistem "Planet Shoes Purwokerto", sektor Perdagangan, URL `https://test.planetshoes.id`, DNS/IP server, deskripsi model bisnis, data pribadi yang diproses (nama, alamat, telepon, email, data pesanan), lokasi pengelolaan (Indonesia).
4. Cetak Tanda Daftar PSE (TDPSE) setelah terbit.

## Tahap B — Permohonan normalisasi blokir

5. Kumpulkan bukti:
   - Screenshot halaman `internet-positif.info` (ambil dari jaringan IndiHome/Telkomsel).
   - URL terdampak: `https://test.planetshoes.id/`, `https://test.planetshoes.id/admin` (dan seluruh subdomain).
   - Timestamp pengambilan + nama ISP.
   - Hasil `dig`/nslookup dari resolver ISP yang diblokir (lihat laporan teknis).
   - TDPSE (bila sudah terbit) atau nomor registrasi OSS/NIB.
6. Kirim email ke **aduanpseprivat@mail.komdigi.go.id** (kanal resmi FAQ pse.komdigi.go.id) — draf di bawah.
7. Tunggu konfirmasi Komdigi; lakukan tindak lanjut sesuai instruksi mereka.

## Tahap C — Verifikasi pasca-normalisasi

8. Uji ulang dari jaringan yang tadinya memblokir (IndiHome rumah/Telkomsel):
   - `dig` dari router/ISP harus mengembalikan `217.216.146.40`.
   - `https://test.planetshoes.id/` harus 200 dengan gembok valid.
9. Baru nyatakan pulih. Jangan klaim pulih sebelum ISP pemblokir terverifikasi.

---

## Draf email normalisasi (edit [ISI] sebelum kirim)

```
Kepada: aduanpseprivat@mail.komdigi.go.id
Subjek: Permohonan Normalisasi Pemblokiran Domain planetshoes.id — Planet Shoes Purwokerto

Yth. Tim Aduan PSE Lingkup Privat, Kementerian Komunikasi dan Digital,

Kami, [NAMA PENYELENGGARA / NAMA BADAN USAHA], selaku pemilik dan penanggung jawab
sistem elektronik "Planet Shoes Purwokerto" (toko sepatu olahraga daring,
Purwokerto), dengan hormat mengajukan permohonan normalisasi pemblokiran atas
domain berikut:

  - planetshoes.id (termasuk seluruh subdomain, khususnya https://test.planetshoes.id/)

Kronologi dan bukti:
1. Domain kami terindikasi terdaftar pada daftar TrustPositif dan diblokir oleh
   sebagian ISP (terverifikasi pada resolver IndiHome 118.98.44.10 yang
   mengembalikan internetpositif.id/36.86.63.185 dan redirect ke
   https://internet-positif.info/ pada tanggal [TANGGAL], jaringan [NAMA ISP]).
2. Website kami adalah toko daring yang menjual sepatu dan aksesoris olahraga
   secara sah, tidak menyajikan konten yang dilarang peraturan.
3. Data pendaftaran PSE Lingkup Privat kami: [NIB: ...; No. TDPSE: ...; atau
   status: pendaftaran sedang diproses di OSS]
4. Lampiran: screenshot halaman blokir, bukti resolver DNS, identitas badan
   usaha, dan TDPSE (bila telah terbit).

Kami berkomitmen memenuhi seluruh ketentuan penyelenggaraan sistem elektronik
lingkup privat (PP 71/2019 dan Permenkominfo 5/2020 beserta perubahannya),
termasuk perlindungan data pribadi pengguna.

Demikian permohonan ini kami sampaikan. Atas perhatian dan tindaklanjutnya,
kami ucapkan terima kasih.

Hormat kami,
[NAMA]
[JABATAN — penanggung jawab resmi]
[NAMA BADAN USAHA] — NIB [NOMOR]
Email: [EMAIL RESMI] / Telepon: [NOMOR]
Alamat: [ALAMAT LENGKAP]
```
