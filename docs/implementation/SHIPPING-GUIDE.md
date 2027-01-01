# SHIPPING GUIDE — Planet Shoes Purwokerto

## Origin Pengiriman Berbasis Cabang

Origin diambil secara otoritatif dari tabel `branches` berdasarkan cabang pemilik order (bukan koordinat pelanggan atau browser session):

| Cabang | Kode | Latitude | Longitude | Instant Delivery |
|---|---|---|---|---|
| Planet Shoes Purwokerto | `PUR` | `-7.416791134734331` | `109.24327861071106` | Aktif (sesuai konfigurasi) |
| Planet Shoes Purbalingga | `PBG` | `-7.390294135230141` | `109.36816395089798` | Nonaktif |

## Snapshot Transaksi Pengiriman

Setiap shipment menyimpan:
- `origin_snapshot`: alamat, nama, telepon, kode pos, dan koordinat cabang asal saat shipment dibuat.
- `destination_snapshot`: alamat penerima lengkap + koordinat tujuan saat checkout.
- `shipping_cost` (di `orders`): ongkir yang dibayar pelanggan.
- `actual_shipping_cost` (di `shipments`): biaya aktual yang dikembalikan Biteship atau event `order.price`.

Perubahan data cabang atau alamat tersimpan pelanggan setelah checkout tidak mengubah histori shipment lama.

## Retry Idempoten & Logging API Aman

- Jika pembuatan order Biteship gagal setelah pembayaran disetujui:
  - Status pembayaran **tetap `paid`**.
  - `shipments.creation_status` diset ke `failed` dengan pesan error aman.
  - Admin dapat menekan **Retry buat pengiriman Biteship** dari `/admin/orders/{order}` atau `/admin/shipments/history?type=failed`.
  - Retry menggunakan `lockForUpdate()` dan `reference_id = order_number` (serta recovery otomatis bila Biteship menjawab duplicate `reference_id`) agar tidak terjadi shipment ganda.
- Setiap pemanggilan API Biteship tercatat di `shipment_api_logs` (payload sudah di-redaksi dari key/token/secret).

## Webhook Biteship

Endpoint: `POST /webhooks/shipping/biteship`

- Autentikasi menggunakan header `X-Biteship-Signature` (sesuai `BITESHIP_WEBHOOK_SIGNATURE_KEY` dan `BITESHIP_WEBHOOK_SIGNATURE_SECRET`), atau fallback legacy `Authorization`.
- Deduplikasi event menggunakan `delivery_id` di tabel `shipping_webhook_events`.
- Event tidak dikenal dicatat dengan `processing_status = unknown_event` dan diabaikan secara aman (HTTP 200).
- Pastikan URL webhook di dashboard Biteship mengarah ke `https://planetshoes.id/webhooks/shipping/biteship`.
