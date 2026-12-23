# Arsitektur AI Chatbot — Panduan Teknis

Branch: `feature/customer-account-brevo-ai-chatbot`
Chatbot percakapan yang **sepenuhnya grounded** pada database Planet Shoes: nama produk, harga, stok, dan status pesanan hanya boleh berasal dari query database, tidak pernah dikarang model.

## 1. Komponen Utama

```
resources/views/partials/chatbot.blade.php   → widget mengambang (FAB + panel)
resources/js/chatbot.js                      → JS klien (fetch status + kirim pesan)
        │
        ▼ POST /chatbot/message
app/Http/Controllers/Api/ChatbotController.php   → validasi, rate limit, simpan pesan
        │
        ▼
app/Services/Chatbot/ChatbotService.php     → loop tool-calling + failover provider
        │
        ├── app/Services/Chatbot/ChatbotToolService.php  → 10 tool query DB
        │
        └── app/Services/Chatbot/Providers/*.php        → 4 adapter provider AI
```

## 2. Database

| Tabel | Isi |
|---|---|
| `chatbot_settings` | Konfigurasi per provider: `provider` (unique), `encrypted_api_key` (text nullable, cast `encrypted`), `is_enabled`. |
| `chatbot_conversations` | `customer_id` (nullable FK `nullOnDelete`), `session_id` (index 64 char), `last_activity_at`, `message_count`. |
| `chatbot_messages` | `conversation_id` (FK cascade), `role` enum user/assistant/system, `content` text, `metadata` json. |

- Kunci API **dienkripsi at rest** (cast `encrypted` Laravel) dan **tidak pernah dikirim ke browser** (`$hidden` di model, masked di admin).
- Riwayat dibatasi: hanya `MAX_CONTEXT_MESSAGES = 20` pesan terakhir yang dikirim ke model.

## 3. Grounding — 10 Tool Server-Side

Semua tool ada di `ChatbotToolService`. Model hanya bisa memanggil tool lewat loop JSON (di bawah); server yang mengeksekusi.

| Tool | Sumber data | Catatan |
|---|---|---|
| `search_products` | `Product::public()` + relasi `variants.inventory`, `category`, `brand` | Batas 1–10 hasil. |
| `get_product_detail` | produk + varian + stok `inventories.quantity_on_hand` | Deskripsi dipotong 300 karakter. |
| `check_product_stock` | `inventories.quantity_on_hand` | Filter size/color; hasil `ok` / `out_of_stock` / `variant_not_found` / `not_found`. |
| `get_product_variants` | `product_variants` | Daftar size/color/sku. |
| `get_categories` | `categories` aktif | — |
| `get_brands` | `brands` aktif | — |
| `get_branch_information` | `branches` | Nama, alamat, telepon, jam buka. |
| `get_shipping_information` | konfigurasi pengiriman | Info statis kurir. |
| `get_payment_information` | `PaymentService::availableMethods()` | Metode pembayaran aktif. |
| `get_customer_order_status` | `orders` **scoped ke `customer_id` pelanggan login** | Tamu (guest) tidak mendapatkan tool ini sama sekali. |

Prinsip anti-halusinasi: tool mengembalikan `status: not_found` saat data tidak ada — model lalu menjawab dengan kalimat template resmi (lihat §5).

## 4. Loop Tool-Calling JSON (Seragam 4 Provider)

Tidak ada native function-calling API; semua provider memakai pola prompt JSON yang sama:

1. Server kirim system prompt + riwayat + pesan user.
2. Model harus membalas JSON: `{"tool": "...", "args": {...}}` atau `{"answer": "..."}`.
3. Server parse JSON (toleran code-fence markdown), validasi nama tool terhadap registry (tool tak dikenal ditolak, tidak dieksekusi), jalankan tool, kirim hasilnya balik sebagai `HASIL TOOL <nama>`.
4. Ulangi sampai model mengembalikan `answer` — maksimum `MAX_TOOL_ITERATIONS = 4`.

Model tidak dapat mengeksekusi apa pun di luar daftar tool; nama tool divalidasi server-side sebelum eksekusi.

## 5. Kalimat Template Resmi (Wajib)

| Situasi | Jawaban |
|---|---|
| Produk tidak ditemukan | `Saya belum menemukan produk tersebut di katalog Planet Shoes.` |
| Pertanyaan di luar toko | `Maaf, saya hanya dapat membantu mengenai produk, layanan, dan informasi Planet Shoes.` |
| Informasi tidak tersedia / semua provider gagal | `Saat ini informasi tersebut belum tersedia dalam sistem Planet Shoes. Silakan hubungi customer service.` |

## 6. Empat Provider + Failover

Adapter: `OpenAiProvider`, `GeminiProvider`, `ClaudeProvider`, `DeepSeekProvider` — semua implement `ChatbotProviderInterface` (`complete()`, `testConnection()`).

Urutan failover (`providerChain`): provider aktif (`is_enabled`) dicoba dulu, lalu provider lain yang punya kunci tersimpan. Jika gagal (timeout/401/429/5xx), log warning tanpa membocorkan kunci, lanjut provider berikutnya. Semua gagal → kalimat template §3 baris ketiga.

Model default dapat diubah via `config('services.chatbot.*_model')` (default: `gpt-4o-mini`, `gemini-1.5-flash`, `claude-3-5-haiku-latest`, `deepseek-chat`).

## 7. Endpoint Publik

| Route | Method | Middleware | Fungsi |
|---|---|---|---|
| `chatbot/status` | GET | `throttle:60,1` | `{"enabled": bool, "provider": ?string}` — widget hanya tampil bila `enabled`. |
| `chatbot/message` | POST | `throttle:20,1` + RateLimiter 20 pesan/menit per pelanggan/IP | `{"text": ..., "provider": ...}` |

- Validasi: `message` wajib, string, maksimal 2000 karakter.
- Sesi tamu diidentifikasi dari hash IP + user-agent (16 karakter); pelanggan login dari `customer_id`.
- Semua pesan user + jawaban asisten disimpan ke `chatbot_messages` (metadata jawaban menyimpan provider yang dipakai).

## 8. Widget Storefront

- `resources/views/partials/chatbot.blade.php` disertakan dari footer (36 view) — elemen `hidden` default.
- `resources/js/chatbot.js` di-import dinamis oleh `storefront.js` hanya bila `[data-chatbot-widget]` ada.
- Widget hanya muncul setelah `/chatbot/status` membalas `enabled: true` — admin mematikan chatbot, widget hilang tanpa deploy ulang.
- Desain mengikuti identitas Planet Shoes: FAB kuning `#fff000`, panel putih, header hitam `#171717`, bubble user hitam dengan teks kuning.

## 9. Test

- `tests/Feature/ChatbotToolTest.php` — 8 test: grounding produk/stok/kategori/cabang, scoping order, registry lengkap.
- `tests/Feature/ChatbotServiceTest.php` — 17 test: loop tool-calling, penolakan tool tak dikenal, failover provider, kalimat fallback aman, rate limit, konteks terbatas, kunci API tidak pernah bocor ke halaman admin, enkripsi at rest, uji koneksi adapter (Http::fake), render widget.
