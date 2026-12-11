# Implementation Plan — Planet Shoes Purwokerto

## 1. Aturan eksekusi
- Jangan mengubah `.docs/` dan `.planet_shoes-planning/` dalam kondisi apa pun.
- Baca `AGENT.MD` yang dilindungi.
- Jangan mengubah VPS, DNS, domain, atau production tanpa instruksi.
- Jangan mengimplementasikan fitur di luar Paket 2.
- Tandai keputusan yang belum final sebagai blocker.
- Setiap fase harus diuji dan dilaporkan.

## 2. Fase implementasi

### Fase 0 — Audit repository
Audit branch, working tree, struktur, dependency, dan aturan agent. Verifikasi folder terlindungi. Catat blocker.
**Selesai jika:** laporan audit tersedia dan tidak ada file protected berubah.

### Fase 1 — Fondasi Laravel
Setup Laravel 13/PHP 8.4, MySQL 8.4, Blade, Tailwind, Alpine, Vite, env example, Pint, PHPUnit/Pest.
**Selesai jika:** aplikasi berjalan lokal, asset build dan test dasar lulus.

### Fase 2 — Database dan admin auth
Buat migration/model/relasi awal, session auth admin, middleware, Gate/Policy, seeder development.
**Selesai jika:** admin login/logout, route terlindungi, test authorization lulus. Jangan buat akun pelanggan sebagai fitur default.

### Fase 3 — Katalog dan storefront
Kategori, merek jika dipakai, produk, varian, gambar, beranda, katalog, pencarian, detail, profil dua cabang, panel pengelolaan katalog.
**Selesai jika:** admin mengelola katalog, pelanggan melihat produk aktif, cabang benar, stok tetap global.

### Fase 4 — Inventory dan cart
Stok global per varian, movement, cart guest, validasi dan concurrency.
**Selesai jika:** tidak ada stok per cabang, pergerakan tercatat, cart bekerja, overselling dicegah.

### Fase 5 — Checkout dan shipping
Checkout guest, alamat, provider ongkir setelah dipilih, snapshot tarif, kalkulasi server, order.
**Blocker:** provider, origin pusat, daftar kurir, fallback API.
**Selesai jika:** total server authoritative dan kegagalan provider tidak menghasilkan tarif fiktif.

### Fase 6 — Payment DOIT.id dan transfer manual
Pelajari dokumentasi merchant, adapter, sandbox, webhook verification, idempotency, QRIS/VA aktif, upload bukti, verifikasi admin.
**Blocker:** merchant live, kredensial, kontrak signature, bank VA, expiry/refund policy.
**Selesai jika:** sandbox lulus, webhook valid/invalid/duplikat diuji, manual transfer perlu approval, secret aman.

### Fase 7 — Order dan shipment
State machine, histori, proses admin, input resi, akses status guest.
**Selesai jika:** transisi tervalidasi, histori tersedia, resi tampil, tidak ada auto tracking.

### Fase 8 — Promotion, review, branch
Banner, voucher, rating/komentar, moderasi sesuai keputusan, dua profil cabang.
**Selesai jika:** fitur dapat dikelola, voucher divalidasi server, tidak ada stok/admin cabang.

### Fase 9 — Reporting
Definisi metrik, filter tanggal, laporan, ekspor Excel.
**Selesai jika:** hasil ekspor konsisten dengan query dan definisi omzet/refund disepakati.

### Fase 10 — QA dan UAT
Unit/feature test, responsive test, checkout, webhook, transfer manual, concurrency, upload, authorization, UAT klien.
**Selesai jika:** tidak ada blocker kritis dan UAT Paket 2 disetujui.

### Fase 11 — Deployment readiness
Docker, Coolify, environment, SSL, backup/restore, logging, monitoring, runbook rollback.
**Selesai jika:** staging lulus, backup dapat dipulihkan, secret aman. Production hanya setelah persetujuan eksplisit.

## 3. Dependensi
```mermaid
flowchart TD
 F0[Audit] --> F1[Laravel Foundation]
 F1 --> F2[Database dan Admin Auth]
 F2 --> F3[Catalog]
 F3 --> F4[Inventory dan Cart]
 F4 --> F5[Checkout dan Shipping]
 F5 --> F6[Payment]
 F6 --> F7[Order dan Shipment]
 F7 --> F8[Promotion, Review, Branch]
 F8 --> F9[Reporting]
 F9 --> F10[QA/UAT]
 F10 --> F11[Deployment Readiness]
```

## 4. Definition of Done
- Sesuai PRD dan Paket 2.
- Validasi server-side dan authorization tersedia.
- Test relevan ditambahkan dan lulus.
- Tidak ada secret ter-commit.
- Migration aman dan dapat dijalankan.
- Tidak mengubah folder protected.
- Tidak merusak fitur sebelumnya.
- Perubahan dan hasil test dilaporkan.

## 5. Gate persetujuan
Wajib meminta keputusan sebelum menambah Local Delivery 10 km, login pelanggan, stok/admin per cabang, direct e-wallet, provider ongkir, perubahan origin, reservasi stok, auto tracking/notifikasi, refund policy baru, production deployment, atau perubahan DNS/VPS/domain.

## 6. Format laporan AI Agent
1. Fase dan tujuan.
2. Audit awal.
3. Perubahan.
4. Daftar file berubah.
5. Test/build dan hasil.
6. Risiko/blocker.
7. Pernyataan bahwa `.docs/` dan `.planet_shoes-planning/` tidak diubah.
8. Status fase: belum mulai/berjalan/terhambat/selesai.

Jangan menyatakan seluruh proyek selesai jika baru satu fase yang selesai.
