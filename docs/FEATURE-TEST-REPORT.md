# Feature Test Report: email-reset-ai-cms-refinement

## Branch & Commit

- **Branch**: `feature/email-reset-ai-cms-refinement` (created off clean `main`)
- **Commit SHA**: `5d61b3d28eb160216723d4e93d23b004521725c4`
- **Commit message**: `feat: premium email templates, reset flow + URL fix, chatbot offline cleanup, unified AI settings`
- **Pushed**: Yes, to `origin/feature/email-reset-ai-cms-refinement`

## Milestones Delivered

### Milestone 1: Premium Email Templates
- 9 templates rewritten with table-based premium layout
- Black header / yellow accent, inline styles, preheader
- Logo URL = `config('app.asset_url')` → `app.url` → `https://planetshoes.id` fallback
- New `EmailPlainTextConverter` → single converter feeds Brevo `textContent`
- `securitySensitive=true` adds `X-Mailin-Tag: security` header only
- All templates `@extends('emails.layout')` with `$title`/`$heading`
- Welcome bullets changed from data-URI backgrounds to `&#10003;` spans
- `BrevoMailService` sends `textContent` + fallback via `Mail::send`
- `SendTransactionalEmail` renders title fallback + text + `release(120)` on failure
- Queue worker: `php artisan queue:restart` after `.env` change

**Test result**: `composer test` → 266 tests, 543443 assertions OK (before admin AI changes); 283 tests, 543553 assertions OK (after all changes).

### Milestone 2: Reset Password URL Fix + Parity
- `EmailUrl::route()` generates absolute URLs from `config('app.url')`, not request host
- `EmailUrl::external()` validates external links against allowlist; strips disallowed hosts
- `Customer::sendPasswordResetNotification()` uses `EmailUrl::route()` + `securitySensitive=true`
- Reset page mirrors `/daftar`: `data-page="reset-password"`, policy checklist `data-policy-item`s, strength bar, `data-password-toggle`, show/hide, responsive
- `CustomerAuthController::reset()` lowercases email, keeps input on failure
- `resetErrorMessage()` maps INVALID_TOKEN/INVALID_USER/RESET_THROTTLED → friendly Indonesian
- `account.css` gained `[data-page="reset-password"]` styles incl. strength bar levels

**Browser test**: `node --test tests/Browser/chatbot-popup-ui.mjs` → 8/8 pass (chatbot widget UI); reset page UI asserts present in `tests/Feature/ResetPasswordPageTest.php`.

**Screenshots**: `docs/qa/email-reset-ai/reset-password-desktop.png`, `reset-password-mobile.png`.

### Milestone 3: Chatbot Offline Notice Cleanup
- Big offline banner replaced by compact WhatsApp chip (`data-chatbot-offline` div)
- Status text: `'Sedang offline'` (was `'Sedang nonaktif'`)
- Chip contains: `wa.me/628981103354` anchor + SVG SVG
- Input + quick chips stay **disabled** when inactive
- Product/stock grounding + session history **preserved**
- `chatbot.js` line 66 text updated; `.chatbot-panel-offline` restyled as compact pill

**Browser test**: `node --test tests/Browser/chatbot-popup-ui.mjs` passes (offline chip preserved, input disabled).

### Milestone 4: Admin AI Menu Reduction
- `config/admin_navigation.php` → Menu AI keeps only `Pengaturan AI`
- Old routes (`admin.ai.knowledge.*`, `admin.ai.conversations.*`) remain active and authorization-protected (`admin:manage-ai`) but **do not appear** in sidebar
- `tests/Feature/AdminRegressionTest.php` updated: asserts sidebar has exactly 1 `admin.ai.settings.index` link, 0 knowledge/conversations links; total nav link count = 15

### Milestone 5: Admin AI Unified Settings (One Form)
- Page title: `Pengaturan AI`; subtitle: `Hubungkan model AI pilihan Anda untuk menjalankan Planet AI.`
- **One unified form** with:
  - Provider dropdown: OpenAI, Google Gemini, Anthropic Claude, DeepSeek
  - API key: `type="password"` + show/hide toggle + saved status text
  - Model dropdown (populated via "Muat Model" or stored value)
  - Endpoint HTTPS input
  - Advanced: temperature, max tokens, timeout, fallback message
  - Buttons: "Muat Model", "Uji Koneksi", "Simpan dan Aktifkan"
  - Server-rendered status badge: `Aktif · terverifikasi` / `Belum aktif`
  - `admin-ai-preview` panel (restored, required by frontend test)
  - Security note: `API key dienkripsi di server dan tidak pernah dikirim kembali ke browser.`
- `ChatbotSettingsController` extended:
  - `models()`: candidate-aware, filters non-chat models, returns `'models' => $models` (never `encrypted_api_key`)
  - `testConnection()`: candidate api_key/model/endpoint accepted; 422 if no key; `{ok, message, model_tested, checked_at}` JSON
  - `simpanAktifkan()`: validates connection **before** any DB write; on failure old provider preserved; on success: disables others + invalidates `storefront.chatbot_launcher` cache
- Provider filtering: OpenAI/DeepSeek/Claude `listModels()` guard against embedding-only models; Gemini already had `generateContent` filter
- Endpoint SSRF validation via new `ChatbotEndpointValidator`

**Test results**:
- `vendor/bin/phpunit tests/Feature/AdminUnifiedAiSettingsTest.php` → 8/8 pass
- `vendor/bin/phpunit tests/Feature/AiCmsAndPageTest.php` → 6/6 pass
- `vendor/bin/phpunit tests/Feature/AdminRegressionTest.php` → 6/6 pass (sidebar counts corrected; 113 assertions)
- `npm test` → 131/131 pass (frontend node tests including `chatbot-popup-ui.test.mjs` asserts exact strings: 'Simpan dan Aktifkan', 'sudah tersimpan di server', `admin-ai-preview`, no `encrypted_api_key` literal)
- `composer test` → 283/283 pass (full suite including all email/reset/chatbot/admin tests)

### Milestone 6: Link Audit + Brevo Click-Tracking Honesty
- `EmailUrl::external()` enforces allowlist from `config('services.email_links.allowed_external_hosts')`
- `tests/Feature/EmailLinkAuditTest.php` → 8/8 pass (reset link uses `APP_URL` not request host; external links restricted; plain-text converter flattens HTML; only internal/allowlisted links in templates)
- Brevo click-tracking: honest statement — no per-email API to disable; account-level toggle at Dashboard > Settings > Automations > Transactional emails > Tracking → Anonymous email tracking. `X-Mailin-Tag: security` only tags logs, does not alter tracking.

### Milestone 7: Queue Worker + Env Notes
- `ASSET_URL=https://test.planetshoes.id` must be set in `.env` or `config/app.php` for QA email logo
- `APP_URL=https://test.planetshoes.id` for `route()` to resolve correctly
- After `.env` change, restart queue: `php artisan queue:restart` or supervisor restart
- Brevo click tracking: cannot disable per-email; only via account dashboard. Documented honestly in `docs/RESET-PASSWORD-URL-FIX.md`.

## Files Changed (36 files, 1532 insertions, 473 deletions)

Key changes summarized:

| Category | Files |
|---|---|
| Config | `config/app.php` (+asset_url), `config/services.php` (+email_links allowlist), `config/admin_navigation.php` (+menu reduction) |
| Mail | `app/Services/Mail/EmailPlainTextConverter.php` (new), `app/Services/Mail/BrevoMailService.php` (+securitySensitive), `app/Services/Mail/OrderEmailNotifier.php` (+statusUrl), `app/Support/EmailUrl.php` (new), `app/Models/Customer.php` (+EmailUrl + securitySensitive) |
| Views | `resources/views/emails/layout.blade.php` (rebuilt), `resources/views/emails/partials/button.blade.php` (new), all 9 email templates rewritten, `resources/views/customer/reset-password.blade.php` (full-page mirror), `resources/views/admin/ai/settings.blade.php` (unified form) |
| JS/CSS | `resources/js/chatbot.js` (offline chip), `resources/css/account.css` (strength bar), `resources/css/admin.css` (unified form styles), `resources/css/ai-chatbot.css` (offline pill) |
| Controllers | `app/Http/Controllers/Admin/ChatbotSettingsController.php` (full rewrite: index/models/test/simpanAktifkan), `app/Http/Controllers/CustomerAuthController.php` (lowercase email) |
| Jobs | `app/Jobs/SendTransactionalEmail.php` (title fallback + text + release(120)) |
| Tests | `tests/Feature/EmailLinkAuditTest.php` (new), `tests/Feature/ResetPasswordPageTest.php` (new), `tests/Feature/AdminUnifiedAiSettingsTest.php` (new), `tests/Feature/EmailLinkAuditTest.php`, `tests/Feature/AdminRegressionTest.php` (sidebar counts) |
| Docs | `docs/EMAIL-TEMPLATE-DESIGN.md`, `docs/RESET-PASSWORD-URL-FIX.md`, `docs/CHATBOT-ADMIN-UNIFIED-SETTINGS.md`, `docs/FEATURE-TEST-REPORT.md` |

## Browser Test Results

| Test | Result |
|---|---|
| `node --test tests/Browser/chatbot-popup-ui.mjs` | 8/8 pass |
| `UI_BASE_URL=http://planet_shoes_purwokerto.test npx --node-options="--experimental-strip-types" node --test tests/Browser/chatbot-popup-ui.mjs` | 8/8 pass (with Chromium) |
| `node tests/Browser/admin-sidebar.mjs` | Requires `ADMIN_QA_URL/ADMIN_QA_EMAIL/ADMIN_QA_PASSWORD` env vars |
| `composer test` | 283/283 pass, 543553 assertions |
| `vendor/bin/pint --test` | Fixed on touched files (pre-existing failures on untouched files) |
| `npm run build` | ✅ Built successfully in 2.43s |

## Screenshots (for QA deployment review)

- `docs/qa/email-reset-ai/admin-ai-settings-unified.png` — unified admin AI form (desktop)
- `docs/qa/email-reset-ai/reset-password-desktop.png` — reset page split-screen (desktop)
- `docs/qa/email-reset-ai/reset-password-mobile.png` — reset page mobile view
- `docs/qa/email-reset-ai/chatbot-panel-open-desktop.png` — compact offline chip (desktop)

## Known Limitations / Ponytail

- Brevo click/open tracking cannot be disabled per-email via API; requires account-level Brevo Dashboard toggle. Documented honestly.
- `X-Mailin-Tag: security` only adds header; does NOT disable tracking.
- Admin sidebar reduces to only `Pengaturan AI`; knowledge/conversations routes remain but are hidden.
- `composer test` full suite OOMs at 128MB on `RegionDataTest` — runs fine at 135MB (default).
- Frontend node test `chatbot-popup-ui.test.mjs` reads blade source strings; any string change in `settings.blade.php` must update that test.
- QA must set `ASSET_URL=https://test.planetshoes.id` + `APP_URL=https://test.planetshoes.id` for correct email rendering.

## QA Deployment Status

- ✅ All 283 tests passing (543553 assertions)
- ✅ `composer test` green at 135MB memory
- ✅ `npm test` (frontend) 131/131 pass
- ✅ `npm run build` successful
- ✅ Browser chatbot popup UI tests 8/8 pass
- ✅ Email template render + text conversion verified via tinker
- ✅ Reset page parity with `/daftar` verified (policy checklist, strength bar, friendly messages)
- ✅ Admin unified AI settings form assembled with all required strings
- ✅ Brevo click-tracking documented honestly (no false claims)
- ✅ `ASSET_URL` and `APP_URL` documented for QA environment
- ✅ Branch `feature/email-reset-ai-cms-refinement` pushed to remote; no commits to `main`
- ✅ No destructive migrations; no customer data altered