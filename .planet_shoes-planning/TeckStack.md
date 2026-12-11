# Technical Stack — Planet Shoes Purwokerto

## 1. Prinsip
Gunakan satu aplikasi Laravel dengan server-rendered Blade. Stack ini dipilih untuk kebutuhan Paket 2 dan tidak memerlukan frontend React/Next.js terpisah atau microservices.

## 2. Stack
| Lapisan | Teknologi | Target |
|---|---|---|
| Backend | Laravel | 13 |
| Runtime | PHP | 8.4 |
| Database | MySQL | 8.4 LTS |
| ORM | Eloquent | Laravel ORM |
| Frontend | Blade | Server-side rendering |
| CSS | Tailwind CSS | Responsive UI |
| JavaScript | Alpine.js | Interaksi ringan |
| Build | Vite | Asset pipeline |
| PHP packages | Composer | Dependency |
| JS packages | npm | Dependency |
| Web server | Nginx | HTTP serving/reverse proxy |
| Container | Docker | Runtime packaging |
| Deployment | Coolify | Deployment management |
| Hosting | VPSMURAH | Infrastruktur rencana |
| Version control | Git/GitHub | Source control |

Kunci dependency melalui `composer.lock` dan lockfile npm. Jangan upgrade major version tanpa evaluasi.

## 3. Arsitektur
Modular Monolith: satu repository, satu aplikasi, satu database utama, modul domain terpisah. Blade untuk storefront/admin; Alpine.js untuk interaksi UI ringan. Business logic, harga, stok, order, otorisasi, dan pembayaran harus di server.

## 4. Modul teknis
- Catalog: produk, kategori, merek, varian, gambar.
- Inventory: stok global dan inventory movement.
- Cart/Checkout: cart guest, alamat, validasi, kalkulasi.
- Order: lifecycle, status, histori.
- Payment: DOIT.id, manual transfer, webhook.
- Shipping: kalkulasi provider dan resi.
- Promotion: banner dan voucher.
- Review: rating dan komentar.
- Branch: profil dua cabang.
- Admin/Reporting: pengelolaan terpusat dan ekspor.

## 5. DOIT.id
Gunakan Laravel HTTP Client dan adapter/service khusus, misalnya `DoitPaymentService`. Integrasi harus mengikuti dokumentasi merchant yang aktual.

Alur:
1. Laravel membuat order dan payment record.
2. Backend meminta transaksi ke DOIT.id.
3. Simpan reference provider dan instruksi pembayaran.
4. Tampilkan instruksi resmi kepada pelanggan.
5. DOIT.id mengirim webhook.
6. Backend memvalidasi autentikasi/signature, reference, nominal, mata uang, dan status.
7. Proses event secara idempotent.
8. Simpan histori dan perbarui payment/order.

Jangan mengarang endpoint, header, signature, field, maupun nama status. Jangan percaya redirect browser sebagai bukti pembayaran. Secret disimpan di environment dan tidak boleh masuk Git/log.

Metode: QRIS, Virtual Account sesuai bank yang aktif, e-wallet melalui QRIS, dan transfer manual dengan upload bukti serta verifikasi admin. Direct e-wallet channel belum boleh diasumsikan aktif.

## 6. Database dan integritas
MySQL InnoDB. Gunakan foreign key, unique constraint, index terukur, `DECIMAL` untuk uang, integer untuk stok, transaction dan row lock untuk operasi stok. Simpan waktu secara konsisten dan tampilkan zona Asia/Jakarta. Inventory tidak memiliki pemisahan `branch_id`.

## 7. Authentication
Admin menggunakan Laravel session authentication, password hashing, middleware, Gates/Policies. Paket 2 baseline tidak menyediakan akun pelanggan; checkout guest. Login pelanggan wajib adalah perubahan scope yang perlu persetujuan klien.

## 8. File dan media
Gambar produk dan bukti transfer harus divalidasi MIME/ukuran. Bukti transfer disimpan privat dan hanya dapat diakses admin berwenang. Storage final (persistent volume atau object storage) belum dipilih. Cloudinary hanya opsi, belum keputusan final.

## 9. Queue, cache, scheduler
Gunakan queue untuk pekerjaan berat seperti ekspor besar jika diperlukan. Scheduler dapat menangani expiry/reservasi setelah aturan bisnis disepakati. Cache untuk katalog/config yang aman; jangan membuat stok atau status pembayaran basi dianggap valid. Driver final disesuaikan resource VPS.

## 10. Testing
Gunakan PHPUnit atau Pest dan Laravel Pint. Uji authorization, validasi, katalog, checkout, inventory concurrency, webhook valid/invalid/duplikat, transfer manual, shipping, voucher, dan laporan. Payment diuji di sandbox sebelum live.

## 11. Deployment
Target rencana: Ubuntu Server 24.04 LTS, VPSMURAH, Docker, Coolify, Nginx, HTTPS, persistent storage, backup database/file, monitoring dan logging. Jangan mengubah VPS, DNS, domain, atau production tanpa instruksi eksplisit.

## 12. Larangan
Jangan mengganti Laravel/MySQL/Blade, membuat SPA React/Next.js atau microservices, membangun stok/admin per cabang, atau menambahkan akun pelanggan, wishlist, loyalty, auto tracking, notifikasi otomatis, dan fitur Paket 3 tanpa persetujuan.
