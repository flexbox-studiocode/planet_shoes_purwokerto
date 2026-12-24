# Perbaikan CSRF Token Mismatch — `/admin/ai/settings`

**Branch:** `fix/chatbot-csrf-model-endpoint`
**Tanggal:** 2026-12-24
**Area:** Admin → Pengaturan Chatbot AI → tombol **Simpan dan Aktifkan**

---

## 1. Gejala

Saat admin menekan tombol **Simpan dan Aktifkan** pada `/admin/ai/settings`, request AJAX
ditolak dengan halaman error **419 Page Expired / CSRF token mismatch**.

Formulir sendiri sudah memiliki `@csrf` (hidden input `_token`), dan submit form biasa
berjalan normal. Yang gagal hanya jalur AJAX (fetch) yang dipakai tombol
*Muat Model*, *Uji Koneksi*, dan *Simpan dan Aktifkan*.

## 2. Akar Masalah

1. `resources/views/admin/layout.blade.php` **tidak merender**
   `<meta name="csrf-token" content="{{ csrf_token() }}">`.
2. Skrip inline di `resources/views/admin/ai/settings.blade.php` mengambil token dari
   meta tag tersebut lalu jatuh ke string kosong:

   ```js
   var csrf = document.querySelector('meta[name="csrf-token"]')
     ? document.querySelector('meta[name="csrf-token"]').content
     : '';
   ```

   Karena meta tag tidak ada → `csrf = ''` → header `X-CSRF-TOKEN: ""` dikirim.
3. Middleware `VerifyCsrfToken` (Laravel 13 `ValidateCsrfToken`) membandingkan token
   kosong dengan token sesi → **419**.

Selain itu ditemukan dua bug terkait:

- `ChatbotSetting::defaultEndpoint('gemini')` mengembalikan URL yang **sudah**
  mengandung `/models` (`.../v1beta/models`), padahal endpoint disimpan sebagai
  *base URL*. Nilai ini ikut tersimpan ke DB saat provider diganti.
- `DeepSeekProvider::baseUrl()` fallback ke `https://api.deepseek.com` (tanpa `/v1`),
  berbeda dari endpoint resmi `https://api.deepseek.com/v1`.

## 3. Perbaikan

### 3.1 Meta CSRF di layout admin

`resources/views/admin/layout.blade.php` — menambahkan:

```blade
<meta name="csrf-token" content="{{ csrf_token() }}">
```

Dengan ini semua halaman admin (dan `tests/Browser/*.mjs` yang membaca meta tsb)
memiliki token yang sama dengan sesi.

### 3.2 Sumber token defensif di skrip pengaturan

`resources/views/admin/ai/settings.blade.php` — helper `csrfToken()`:

```js
function csrfToken() {
  var formToken = form.querySelector('input[name="_token"]');
  if (formToken && formToken.value) return formToken.value;      // 1) @csrf form
  var metaTag = document.querySelector('meta[name="csrf-token"]');
  return metaTag ? metaTag.content : '';                          // 2) meta
}
```

- Token **tidak pernah** dibaca dari nilai yang bisa kosong tanpa fallback.
- Sebelum `fetch`, skrip **menolak** request bila `token` kosong dan menampilkan
  pesan + tombol muat ulang (tidak mengirim request tanpa token).

### 3.3 Header AJAX standar

Semua `fetch` di halaman pengaturan mengirim:

```js
fetch(url, {
  method: 'POST',
  credentials: 'same-origin',
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN': token,
  },
  body: JSON.stringify(payload),
})
```

### 3.4 Penanganan status HTTP

`handleFailure()` memetakan:

| Status | Perilaku UI |
|--------|-------------|
| 0 / no token | "Token keamanan tidak ditemukan" + tombol **Muat ulang halaman** |
| 401 | "Sesi Anda berakhir. Silakan login ulang ke admin." + tombol muat ulang |
| 403 | "Akses ditolak. Akun Anda tidak memiliki izin untuk pengaturan AI." |
| 419 | "Sesi telah berakhir. Muat ulang halaman untuk memperbarui token keamanan." + tombol muat ulang; status validasi direset |
| 422 | Menampilkan `message` dari server (validasi/error koneksi) |
| 429 | "Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi." |
| lainnya | "Terjadi kesalahan server (status). Coba lagi nanti." |

- **Tidak ada retry loop** otomatis (tidak ada `setTimeout(... post(...))`).
- **Tidak ada pengiriman ulang API key otomatis** — user harus klik ulang.
- Semua tombol (`Muat Model`, `Uji Koneksi`, `Simpan dan Aktifkan`) di-`disable`
  selama request berjalan (`busyAll(true/false)`), dan ada indikator spinner CSS
  (`.admin-ai-feedback.is-pending::before`) selama proses.
- Tidak ada `alert()` / `confirm()` native.

### 3.5 Validasi sisi server & aktivasi atomik

`app/Http/Controllers/Admin/ChatbotSettingsController.php`:

- `simpanAktifkan()`:
  1. Validasi `provider`, `api_key`, `model`, `endpoint` (+ opsi advanced).
  2. Tolak model non-chat (embedding/image/audio) lewat
     `ChatbotSetting::isChatCompatibleModel()` **sebelum** panggilan HTTP apa pun.
  3. Normalisasi endpoint ke *base URL* (`resolveBaseEndpoint`) — URL discovery
     atau chat yang ditempel ke field tidak pernah tersimpan sebagai base.
  4. `testConnection()` dulu; bila gagal → 422, **tidak ada perubahan data**,
     provider aktif lama tetap aktif, API key tidak dihapus.
  5. Bila sukses → `DB::transaction` menyimpan baris baru dan menonaktifkan
     provider lama secara **atomik**; hanya satu provider aktif.
  6. `forgetLauncherCache()`.

- `update()`: menambahkan penolakan model tidak kompatibel sebelum `save()`.

## 4. Daftar file yang berubah

| File | Perubahan |
|------|-----------|
| `resources/views/admin/layout.blade.php` | Tambah `<meta name="csrf-token">` |
| `resources/views/admin/ai/settings.blade.php` | Rewrite skrip: `csrfToken()`, header AJAX, `credentials`, penanganan 401/403/419/422/429/500, provider sync, spinner/badge, tanpa `alert()` |
| `resources/css/admin.css` | Style spinner `.admin-ai-feedback.is-pending::before`, `.admin-ai-refresh`, `.admin-ai-validated-badge`, `.admin-ai-busy` |
| `app/Http/Controllers/Admin/ChatbotSettingsController.php` | `providerMeta` untuk 4 provider, validasi model, normalisasi endpoint, transaksi atomik |
| `app/Models/ChatbotSetting.php` | Endpoint default terpusat + `resolveBaseEndpoint`, `isCustomEndpoint`, `isChatCompatibleModel`, `discoveryEndpoint`, `fallbackModels` |
| `app/Services/Chatbot/Providers/*.php` | `baseUrl()` dari config terpusat (fix Gemini `/models`, DeepSeek `/v1`) |
| `config/chatbot.php` | Konfigurasi provider terpusat (endpoint, path, allowlist/blocklist model, fallback) |
| `tests/Feature/AdminAiCsrfTokenTest.php` | Tes regresi CSRF |
| `tests/Feature/ChatbotProviderAutoSyncTest.php` | Tes sinkronisasi provider |

## 5. Hasil Pengujian

### CSRF (tests/Feature/AdminAiCsrfTokenTest.php — 11 tes)

| Kasus | Status |
|-------|--------|
| Meta csrf-token ada & sama dengan token sesi | ✅ |
| Hidden `_token` form sama dengan token sesi | ✅ |
| Skrip membaca token dari form lalu meta, menolak token kosong | ✅ |
| Header AJAX (`credentials: same-origin`, `Accept`, `X-Requested-With`, `Content-Type`, `X-CSRF-TOKEN`) | ✅ |
| Handler 401/403/419/422/429 | ✅ |
| 419 → pesan sesi berakhir + tombol muat ulang, tanpa retry loop | ✅ |
| POST dengan token valid → 200 JSON `ok:true` | ✅ |
| Tanpa token → route tetap dalam `web` middleware (CSRF aktif) | ✅ |
| Admin tanpa izin → 403 | ✅ |
| Guest → 401 JSON di `models`, `test`, `simpan_aktifkan` | ✅ |
| Logout lalu login ulang → token baru | ✅ |
| Tidak ada pengecualian CSRF di `bootstrap/app.php` | ✅ |
| Save gagal → provider lama tetap aktif, key tidak bocor | ✅ |

### Suite lengkap

```
composer test          → OK (313 tests, 543723 assertions)
vendor/bin/pint --test → semua file yang disentuh: passed
npm test               → 131 pass, 0 fail
npm run build          → ✓ built
```

> Catatan: `vendor/bin/pint --test` untuk seluruh repo masih gagal pada file-file
> yang **tidak** disentuh di branch ini (mis. `app/Http/Controllers/Storefront/HomeController.php`,
> `app/Services/Shipping/*`, `routes/web.php`, dll.) — kondisi ini sudah ada di `main`
> sebelum perubahan ini. Semua file yang disentuh branch ini lulus pint.

## 6. Commit

- `cb33361` — fix(ai): add admin csrf meta, centralize provider endpoints and validate chat models
- `c268c5f` — feat(ai): provider-driven endpoint/model sync UI with csrf-safe ajax and status handling

## 7. Catatan keamanan

- Middleware CSRF **tidak** dimatikan / tidak ada pengecualian route.
- Tidak ada perubahan pada session config maupun CORS.
- API key tidak pernah dikirim lewat query string atau disimpan di localStorage.
- Endpoint tetap melewati `ChatbotEndpointValidator` (HTTPS, anti-SSRF).
