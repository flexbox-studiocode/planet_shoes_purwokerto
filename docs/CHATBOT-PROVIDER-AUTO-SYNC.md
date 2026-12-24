# Sinkronisasi Otomatis Provider — Model & Endpoint

**Branch:** `fix/chatbot-csrf-model-endpoint`
**Tanggal:** 2026-12-24
**Area:** Admin → Pengaturan Chatbot AI

---

## 1. Tujuan

Ketika admin mengganti provider AI (OpenAI, Gemini, Claude, DeepSeek):

1. **Endpoint otomatis berubah** ke default provider tersebut (tanpa menimpa
   custom endpoint yang sudah tersimpan).
2. **Dropdown model otomatis berganti** — tidak pernah menyisakan model lama
   dari provider sebelumnya.
3. **Status koneksi direset** (belum tervalidasi).
4. **Discovery model otomatis dijalankan** bila API key untuk provider itu ada.

Saat admin mengganti **model** saja: konfigurasi ditandai belum tervalidasi,
endpoint dipertahankan, dan provider **tidak pernah** diaktifkan otomatis.

## 2. Mekanisme

### 2.1 Konfigurasi terpusat — `config/chatbot.php`

Satu sumber kebenaran untuk semua provider. Tidak ada URL yang tertulis ulang
di kode adapter/controller/UI.

| Provider | `base_endpoint` | `models_path` | `chat_path` |
|----------|-----------------|---------------|-------------|
| OpenAI | `https://api.openai.com/v1` | `/models` | `/chat/completions` |
| Gemini | `https://generativelanguage.googleapis.com/v1beta` | `/models` | — (`:generateContent` per model) |
| Claude | `https://api.anthropic.com/v1` | `/models` | `/messages` |
| DeepSeek | `https://api.deepseek.com/v1` | `/models` | `/chat/completions` |
| OpenAI Compatible | `https://openrouter.ai/api/v1` | `/v1/models` | `/chat/completions` |

Setiap provider juga punya:

- `default_model` (env-overridable, mis. `CHATBOT_OPENAI_MODEL`)
- `fallback_models` — daftar cadangan bila discovery gagal
- `chat_model_allowlist` — regex model yang sah untuk chat (dipakai saat endpoint = default)
- `blocked_model_patterns` — regex yang selalu ditolak (embedding, dall-e, whisper, tts, imagen, dll.)

### 2.2 Resolusi endpoint — `ChatbotSetting`

- `defaultEndpoint($provider)` → `base_endpoint` dari config (tanpa `/models`).
- `discoveryEndpoint($provider, $endpoint)` → `base + models_path`.
- `resolveBaseEndpoint($provider, $endpoint)` → menormalkan endpoint tersimpan
  dengan membuang suffix operasi yang dikenal (`/chat/completions`, `/messages`,
  `:generateContent`, `/models`). Ini memperbaiki bug Gemini yang dulu menyimpan
  `.../v1beta/models` sebagai base.
- `isCustomEndpoint($provider, $endpoint)` → `endpoint != defaultEndpoint`.
  Custom endpoint dipertahankan saat provider dipilih ulang.
- `isChatCompatibleModel($provider, $model, $endpoint)` → menolak model
  non-chat; enforces allowlist hanya jika endpoint adalah default provider, jadi
  proxy custom bisa memakai nama model arbitrer.

Adapter provider (`OpenAiProvider`, `GeminiProvider`, `ClaudeProvider`,
`DeepSeekProvider`, `OpenAiCompatibleProvider`) kini memakai
`ChatbotSetting::resolveBaseEndpoint()` alih-alih URL yang di-hardcode.
Perbaikan bug: Gemini tidak lagi dobel `/models`; DeepSeek fallback kini
`/v1`.

### 2.3 Metadata provider → UI

`ChatbotSettingsController@index` membangun `$providerMeta` (diserialisasi sebagai
`<script type="application/json" id="ai-provider-meta">`):

```json
{
  "openai": {
    "label": "OpenAI",
    "defaultEndpoint": "https://api.openai.com/v1",
    "endpoint": "https://api.openai.com/v1",
    "isCustomEndpoint": false,
    "model": "gpt-4o-mini",
    "hasKey": true,
    "fallbackModels": ["gpt-4o-mini", "gpt-4.1-mini", ...]
  },
  "gemini": { ... }, "claude": { ... }, "deepseek": { ... }
}
```

`endpoint` = custom endpoint tersimpan bila ada, kalau tidak = default provider.
`hasKey` = apakah provider sudah punya API key tersimpan di server.

### 2.4 Perilaku di sisi klien (`settings.blade.php`)

```js
providerSelect.addEventListener('change', function () {
  var meta = currentMeta();
  endpointInput.value = meta.endpoint;          // swap endpoint
  endpointInput.placeholder = meta.defaultEndpoint;
  keyInput.value = '';                          // key per-provider
  keyStatus.textContent = meta.hasKey ? '...' : '...';
  setModelOptions([meta.model].concat(meta.fallbackModels), meta.model);  // swap model
  setValidation('unknown');                     // reset status
  if (meta.hasKey) discoverModels('auto');      // discovery otomatis
  ...
});
```

- **`modelSelect` `change`** → `setValidation('unknown')`; endpoint tidak diubah.
- Tombol *Muat Model* memanggil `POST /admin/ai/settings/models`.
- Endpoint default ditampilkan sebagai `placeholder`; nilai aktual memakai
  endpoint provider (custom bila tersimpan).
- Tidak ada `alert()`; feedback memakai elemen `role=status` dengan tone
  `pending/success/error` + spinner.

### 2.5 Discovery model (`ChatbotSettingsController@models`)

- Memanggil `$provider->listModels($apiKey, $endpoint)`.
- Hasil difilter `ChatbotSetting::isChatCompatibleModel()` (blocklist selalu,
  allowlist bila endpoint default). Contoh yang dibuang: `text-embedding-*`,
  `dall-e-*`, `whisper-*`, `gemini-embedding-*`, `imagen-*`, `deepseek-embedding`.
- Bila tidak ada model kompatibel → 422 dengan `models: []` dan pesan.
- Error jaringan → 422 `models: []`.
- UI fallback ke `fallbackModels` provider saat discovery gagal.

### 2.6 Simpan aman (`simpanAktifkan`)

Alur: **validasi → uji koneksi → simpan → aktifkan baru → nonaktifkan lama (atomik) → invalidate cache**.

- Model tidak kompatibel → 422 sebelum HTTP apa pun.
- `testConnection()` gagal → 422; **tidak ada** perubahan baris, provider lama
  tetap aktif, key lama tidak dihapus.
- Sukses → `DB::transaction { save(); deactivate others(); }`; satu provider aktif.
- `forgetLauncherCache()` agar chatbot memakai setting terbaru.

## 3. Matriks hasil pengujian (`ChatbotProviderAutoSyncTest` — 19 tes)

| Kasus | Status |
|-------|--------|
| Endpoint default tiap provider sesuai URL resmi | ✅ |
| Semua endpoint HTTPS, tanpa localhost/127.0.0.1 | ✅ |
| `discoveryEndpoint` terpisah dari base/chat | ✅ |
| `resolveBaseEndpoint` membuang suffix operasi | ✅ |
| Metadata 4 provider: endpoint & model berbeda per provider | ✅ |
| Custom endpoint dipertahankan & tidak tertimpa default | ✅ |
| `isCustomEndpoint` membedakan default vs custom | ✅ |
| Ganti provider → uji koneksi memakai endpoint provider tsb (OpenAI→Gemini→Claude→DeepSeek) | ✅ |
| Discovery sukses: hanya model chat (filter embedding/image/audio) | ✅ |
| Discovery gagal → 422 `models: []` | ✅ |
| Model embedding ditolak saat simpan (tanpa panggil HTTP) | ✅ |
| Model gambar ditolak saat simpan untuk 4 provider | ✅ |
| Custom endpoint mengizinkan nama model non-standar | ✅ |
| Endpoint chat yang ditempel dinormalkan ke base URL | ✅ |
| Ganti model mempertahankan endpoint | ✅ |
| Save key invalid → provider lama tetap aktif | ✅ |
| Save valid → provider baru aktif, lama nonaktif, key lama utuh, tepat 1 aktif | ✅ |
| Skrip frontend sinkronkan provider → endpoint/model/status; tanpa `alert()` | ✅ |
| Metadata 4 provider dirender di halaman | ✅ |

## 4. Suite lengkap

```
composer test          → OK (313 tests, 543723 assertions)
vendor/bin/pint --test → semua file yang disentuh: passed
npm test               → 131 pass, 0 fail
npm run build          → ✓ built
```

## 5. Commit

- `cb33361` — fix(ai): add admin csrf meta, centralize provider endpoints and validate chat models
- `c268c5f` — feat(ai): provider-driven endpoint/model sync UI with csrf-safe ajax and status handling

Branch: `fix/chatbot-csrf-model-endpoint`
