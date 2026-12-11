# System Architecture — Planet Shoes Purwokerto

## 1. Ringkasan
Modular Monolith menggunakan Laravel 13, PHP 8.4, MySQL 8.4 LTS, Blade, Tailwind CSS, Alpine.js, dan Vite. Storefront dan admin berada dalam satu aplikasi. Integrasi eksternal adalah DOIT.id dan provider ongkir yang akan ditentukan.

## 2. Diagram konteks
```mermaid
flowchart LR
 C[Pelanggan] -->|HTTPS| APP[Laravel Application]
 A[Admin] -->|HTTPS + Session| APP
 APP <--> DB[(MySQL)]
 APP -->|Create payment| D[DOIT.id]
 D -->|Webhook| APP
 APP -->|Rate request| S[Provider Ongkir]
 APP --> INF[VPSMURAH / Coolify]
```

## 3. Lapisan
1. Presentation: Blade, Blade components, Tailwind, Alpine.
2. HTTP: routes, controllers, middleware, Form Requests.
3. Application: use cases/actions.
4. Domain: aturan order, stok, harga, pembayaran, promo.
5. Infrastructure: Eloquent, DOIT adapter, shipping adapter, storage, queue.
6. Persistence: MySQL InnoDB.

Controller tidak boleh menampung seluruh business logic.

## 4. Modul
Catalog, Inventory, Cart, Checkout, Order, Payment, Shipping, Promotion, Review, Branch, Admin, Reporting. Pisahkan tanggung jawab per domain tanpa memecah aplikasi menjadi microservices.

## 5. Batas cabang
Tabel `branches` menyimpan profil toko. Tidak ada inventory per cabang, admin per cabang, atau origin pengiriman per cabang. Pemilihan cabang di storefront hanya preferensi informasi. Jangan menambahkan relasi `branch_id` pada inventory untuk memecah stok.

## 6. Lifecycle order
Status internal contoh untuk dirancang dan disetujui: `pending_payment`, `payment_review`, `paid`, `processing`, `shipped`, `completed`, `cancelled`, `expired`, `payment_failed`. Daftar final dan transisi wajib ditetapkan sebelum migration/UI. Setiap perubahan mencatat timestamp, sumber (admin/webhook/system), dan histori.

## 7. Integrasi DOIT.id
```mermaid
sequenceDiagram
 participant C as Customer
 participant L as Laravel
 participant DB as MySQL
 participant D as DOIT.id
 C->>L: Submit checkout
 L->>DB: Create order/payment pending
 L->>D: Create payment request
 D-->>L: Reference/instruction
 L->>DB: Save reference
 L-->>C: Payment instruction
 D->>L: Webhook
 L->>L: Verify authenticity, reference, amount
 L->>DB: Idempotent update
 C->>L: View order status
 L->>DB: Read authoritative status
 L-->>C: Current status
```
Detail endpoint, signature, payload, status mapping, dan acknowledgement harus mengikuti dokumentasi merchant. Diagram ini konseptual, bukan kontrak API.

## 8. Webhook dan idempotency
- Verifikasi signature/authentication sesuai dokumentasi.
- Cocokkan reference, order, nominal, dan mata uang.
- Deduplikasi event/reference dengan unique constraint jika tersedia.
- Jangan memproses notifikasi yang sama dua kali.
- Jangan menurunkan status paid karena event lama.
- Redaksi data sensitif di log.
- Siapkan rekonsiliasi untuk perbedaan status provider dan internal.

## 9. Konsistensi stok
Gunakan transaction dan row lock pada inventory. Rekomendasi: reservasi saat order dibuat, finalisasi saat pembayaran tervalidasi, release saat gagal/expired. Kebijakan dan masa reservasi masih memerlukan persetujuan. API eksternal jangan dipanggil sambil menahan transaksi database panjang.

## 10. Shipping
Buat adapter agar domain tidak terikat provider. Implementasi baru setelah provider/aggregator, credential, origin pusat, layanan, dan cakupan API disetujui. Simpan snapshot tarif pada order. Admin input resi; tidak ada tracking otomatis.

## 11. Keamanan
CSRF untuk mutasi, validasi server-side, admin authorization, rate limit, upload aman, output escaping, parameter binding, HTTPS, secrets di environment. Webhook memiliki autentikasi sendiri dan pengecualian CSRF dibatasi pada route webhook. Status order guest menggunakan token kuat dan tidak mudah ditebak.

## 12. Deployment
Target rencana: VPSMURAH, Ubuntu Server 24.04 LTS, Docker, Coolify, Nginx, MySQL, persistent storage, HTTPS, backup dan monitoring. Detail topologi container/volume harus ditentukan sebelum deployment. Jangan mengubah VPS/DNS/domain tanpa persetujuan.

## 13. Keputusan terbuka
Provider ongkir, merchant DOIT.id live dan bank VA aktif, expiry payment, kebijakan stok, refund/retur, status order final, storage media, dan notifikasi tambahan jika kelak disetujui.
