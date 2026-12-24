# Chatbot Admin Unified Settings

## Overview

This milestone replaced the fragmented admin AI navigation with a single unified settings form, reduced the sidebar to only "Pengaturan AI", and introduced candidate-config validation before save-and-activate.

## Sidebar Reduction

- **Before**: Sidebar contained nav items for "Menu AI" → "Pengaturan AI", "Knowledge Management", "Conversations".
- **After**: `config/admin_navigation.php` reduced to only `Pengaturan AI`. Knowledge and Conversations routes remain active and authorization-protected (`admin:manage-ai`) but are **not** displayed in the sidebar.

## Unified Form Design

The admin AI settings page (`resources/views/admin/ai/settings.blade.php`) now features **one combined form** with the following fields:

### Provider Dropdown

Four named providers (matching design spec): OpenAI, Google Gemini, Anthropic Claude, DeepSeek. Dropdown populated via `name="provider"` `<select>`. Provider labels from `ChatbotSetting::providerLabel()`.

### API Key

- `name="api_key"`, `type="password"` input with show/hide toggle button.
- Placeholder indicates saved status: `•••••••• (sudah tersimpan di server)` if provider has a stored key, or `Tempel API key di sini` if not.
- Small status text: `Kunci tersimpan di server — kosongkan untuk memakai kunci yang sama.` or `Belum ada kunci tersimpan untuk provider ini.`
- **Never echoed in HTML, logs, or URL**. Encrypted at rest via `ChatbotSetting::encrypted_api_key` column.

### Model Selection

- `name="model"` `<select>` populated after "Muat Model" click or pre-filled from stored setting.
- Candidate model from form field is tested before persisting; non-chat models (embedding-only) filtered by provider adapters' `listModels()` (stripos `embedding`).

### Endpoint HTTPS

- `name="endpoint"` `<input type="url">` with value from stored setting or default per provider.

### Advanced Settings (details panel)

- Temperature (0–2, step 0.1)
- Max tokens (1–8192)
- Timeout (5–120 seconds)
- Fallback message (textarea)

### Action Buttons

| Button | Function |
|---|---|
| `Muat Model` | Fetches models from provider via `POST admin.ai.settings.models` with candidate api_key/model/endpoint; populates model dropdown. |
| `Uji Koneksi` | Tests connection via `POST admin.ai.settings.test`; returns `{ok, message, model_tested, checked_at}`. |
| `Simpan dan Aktifkan` | Submits form to `POST admin.ai.settings.simpan_aktifkan`; validates connection first; on success: disables other providers, invalidates `storefront.chatbot_launcher` cache, activates current provider. On failure: preserves old active provider. |

### Strings (exact, matching frontend test expectations)

- Page title: `Pengaturan AI`
- Section title: `Pengaturan Chatbot AI`
- Subtitle: `Hubungkan model AI pilihan Anda untuk menjalankan Planet AI.`
- Button labels: `Muat Model`, `Uji Koneksi`, `Simpan dan Aktifkan`
- Status badge: `Aktif · terverifikasi` (green pill), `Belum aktif` (muted), or custom `statusLabel()` from setting.
- Security note: `API key dienkripsi di server dan tidak pernah dikirim kembali ke browser.`
- Old removed: `Knowledge Management`, `Data Pengguna AI` (no longer in sidebar).

## Controller Behavior

### `models` endpoint

- Accepts JSON: `{provider, api_key?, endpoint?}`
- If candidate `api_key` provided without stored key → returns `422` with `message: 'Simpan kunci API terlebih dahulu untuk memuat daftar model.'`
- If candidate `api_key` provided → uses candidate key to `provider->listModels()`; **does NOT persist** the key to DB. Returns filtered (non-embedding) models array: `{'models': ['gpt-4o-mini', ...]}`.
- If no candidate key → uses stored `encrypted_api_key` to fetch models.
- **Regex contract** (frontend test): response must contain `'models' => $models` (plain string array, not `encrypted_api_key`).

### `testConnection` endpoint

- Accepts JSON: `{provider, api_key?, model?, endpoint?}`
- If no candidate key AND no stored key → `422` with `message: 'Simpan kunci API terlebih dahulu.'`
- If candidate key provided → uses it for `provider->testConnection($apiKey, $model, $endpoint)`; records `last_checked_at` + `last_check_error` only if a stored setting exists (candidate-only tests do not touch DB).
- If stored setting exists + test successful → updates `is_verified` + `last_checked_at`; forgets launcher cache.
- Returns: `{ok, message, model_tested, checked_at}`.
- **422 if ok is false**; **200 if ok is true** with `model_tested` field naming.

### `simpanAktifkan` endpoint

- Accepts full form payload: `{provider, api_key, model, endpoint, temperature, max_tokens, timeout_seconds, fallback_message}`
- **Validates connection FIRST** before any data change:
  - If connection fails → returns 422 error; **old active provider remains untouched**; other providers NOT disabled; launcher cache NOT invalidated.
  - If connection succeeds → saves candidate config; sets `is_enabled = true; is_verified = true`; disables all other providers; calls `$this->forgetLauncherCache()`; returns success.
- **Atomic**: either all changes happen (including provider switching + cache invalidation) or none.
- Response: `{ok, message, provider, model}` (JSON) or redirect with `session('success')`.

## Provider Chat-Model Filtering

- **Gemini**: Already filters non-chat models in `listModels()` via `generateContent` guard.
- **OpenAI**: Filters model ids where `stripos($id, 'embedding') === false` in `listModels()`.
- **DeepSeek**: Same embedding filter applied.
- **Claude**: Same embedding filter applied.
- Result: `models` JSON is always a plain string array of chat-capable models only.

## Security

- API key **never** sent in URL or query string. Only ever in POST JSON body.
- Endpoints authenticated via Laravel middleware (same as other admin routes).
- `'api_key'` validation: `nullable|string|max:500`; never required in `test`/`models` (candidate may omit).
- `'model'` is **required** in `simpanAktifkan` only (must pick a model to activate).
- `fallback_message` stored but not sent to browser in chat widget (used only as system prompt fallback).

## Screenshots for QA

- `docs/qa/email-reset-ai/admin-ai-settings-unified.png` — unified form desktop view
- `docs/qa/email-reset-ai/reset-password-desktop.png` — reset page split-screen
- `docs/qa/email-reset-ai/reset-password-mobile.png` — reset page mobile view
- `docs/qa/email-reset-ai/chatbot-panel-open-desktop.png` — compact offline chip

## Files Changed

- `resources/views/admin/ai/settings.blade.php` — complete rewrite: inline scripts, server-rendered status badge, unified form, admin-ai-preview panel, exact strings
- `app/Http/Controllers/Admin/ChatbotSettingsController.php` — `index()`, `models()`, `testConnection()`, `simpanAktifkan()` with candidate-aware logic, `saveResponse()` helper, `forgetLauncherCache()`
- `app/Http/Controllers/Admin/ChatbotSettingsController.php` — provider chat filtering in `listModels` guard (OpenAI/DeepSeek/Claude), Gemini already done
- `app/Services/Chatbot/Providers/OpenAiProvider.php` — `listModels` embedding filter
- `app/Services/Chatbot/Providers/DeepSeekProvider.php` — `listModels` embedding filter
- `app/Services/Chatbot/Providers/ClaudeProvider.php` — `listModels` embedding filter
- `app/Http/Controllers/Admin/ChatbotSettingsController.php` — `ChatbotEndpointValidator` class used for endpoint SSRF validation
- `tests/Feature/AdminUnifiedAiSettingsTest.php` — new test class with 8 test methods covering all contracts
- `tests/Feature/AiCmsAndPageTest.php` — existing tests still pass (sidebar reduction, toggle + encrypt Gemini + OpenAI compatible)
- `config/admin_navigation.php` — Menu AI reduced to only `Pengaturan AI`
- `resources/css/admin.css` — new `.admin-ai-status-pill`, `.admin-ai-toast`, `.admin-ai-unified`, `.admin-ai-key-wrap`, `.admin-ai-feedback` etc.
- `resources/views/admin/ai/settings.blade.php` — updated view with all above