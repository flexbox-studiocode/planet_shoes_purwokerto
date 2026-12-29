# Planet AI + Biteship Checkout + Product Image QA Report

Date: 2026-12-28
Scope: Planet AI chatbot answer quality, Biteship checkout HTTP 400
"Authentication for your key is failed.", product-image placeholder
("Foto produk segera hadir").

## Summary

| Area | Status | Notes |
|------|--------|-------|
| Planet AI deterministic catalog answers | PASS | Catalog/price/stock/size/brand questions answered from DB before any AI call |
| Planet AI intent precedence | PASS | "Berapa harga sepatu Nike ukuran 42?" → `product_price` with size filter; "Apakah ada Adidas ukuran 43?" → `product_stock` with size filter |
| Planet AI conversation context | PASS | "Berapa harganya?" / "Kalau ukuran 42?" scoped to last assistant product cards |
| Planet AI quick prompts | PASS | "Cari produk", "Cek stok", "Rekomendasi sepatu", "Informasi ukuran", "Pengiriman" answer deterministically; "Status pesanan" still AI (guest tool excluded) |
| Planet AI Indonesian normalization | PASS | `merk`/`merek`/`brand`, nike/NIKE, size regex no longer matches price/phone digits |
| Planet AI UI (one action = one answer) | PASS | `busy` guard, typing indicator, product cards (image/price/brand/stock/link), no raw exception/provider error rendered |
| Admin AI settings | PASS | `/admin/settings/ai` page & save/delete/key-masking tests green; keys encrypted, never echoed/logged |
| Biteship auth header | PASS (verified vs official docs) | Biteship accepts both `Authorization: <key>` and `Authorization: Bearer <key>`; existing header kept, no Bearer change needed — production HTTP 400 = invalid/expired key (owner-side credential) |
| Biteship key sanitization | PASS | `sanitizeKey()` strips BOM, whitespace/newlines, matched quotes, accidental `Bearer ` prefix |
| Biteship key diagnostics | PASS | `keyDiagnostics()`: unconfigured / unknown_prefix / sandbox / live; never returns the key |
| Biteship friendly checkout message | PASS | All provider failures → `Maaf, layanan pengiriman sedang mengalami kendala. Silakan coba kembali beberapa saat lagi.`; real reason logged sanitized (status, reason=auth_rejected\|api_error, non-secret key_prefix, truncated body); key never logged |
| Biteship no fake rates | PASS | Empty/unavailable/zero-price courier entries skipped — never a Rp0 option; cart survives failures |
| Product image placeholder | DATA GAP (not code) | Image pipeline (`ProductImageDelivery`) + tests pass; local DB has 0 `ProductImage` rows, so placeholders show. No code fix possible without images |
| Biteship live checkout fix | BLOCKED | Requires a valid Biteship API key from the owner (production key rejected). Cannot be declared fixed without it |
| Production QA on planetshoes.id | NOT TESTED | Blocked on the credential above |
| Deployment | NOT TESTED | Blocked until a valid key is available and the fixes can be verified in production |

## Verification commands

| Command | Result |
|---------|--------|
| `composer validate` | PASS (`./composer.json is valid`) |
| `php artisan test` (via container: `php vendor/bin/phpunit`) | 448 tests, 547 assertions; **1 pre-existing unrelated failure** (`PriorityBugfixTest::test_product_page_renders_two_distinct_success_dialogs` — dialog copy mismatch, fails on a clean tree too) |
| `npm test` | PASS — 214/214 |
| `npm run build` | PASS — Vite build succeeds |

### Targeted suites (all PASS)

- `ChatbotOfflineCatalogTest` — 25 tests (incl. ~15 new regression scenarios)
- `ChatbotServiceTest` — 20 tests
- `ChatbotToolTest` — 10 tests
- `AiCmsAndPageTest` — 6 tests
- `BiteshipIntegrationTest` — 31 tests (incl. 6 new auth/timeout/invalid-payload/courier/no-fake-rate scenarios)
- `CheckoutFlowTest` — 13 tests (incl. new shipping failure friendly-message + cart-survives test)
- `ProductImageDeliveryTest` — 2 tests
- `tests/Frontend/chatbot-popup-ui.test.mjs` — 13 tests (incl. 2 new card/loading/no-raw-error tests)

## Changes

- `app/Services/Chatbot/ChatbotService.php` — deterministic-first `reply()` (catalog intent answers returned before any AI call), `lastAssistantProductIds()` context helper.
- `app/Services/Chatbot/ChatbotFallbackEngine.php` — intent precedence fixes, brand normalization (`merk`), size regex not matching prices/phone numbers, price/stock handlers with keyword+brand+category+size/color filters and per-variant price detail lines, context fallback (last product IDs), return/exchange policy left to AI knowledge, honest no-match answers, brand label in stock answer.
- `app/Services/Shipping/BiteshipProvider.php` — `FRIENDLY_UNAVAILABLE_MESSAGE`, `sanitizeKey()`, `keyDiagnostics()`, friendly error mapping for rates/createOrder/tracking failures, sanitized auth-rejection logging.
- Tests: `ChatbotOfflineCatalogTest`, `ChatbotServiceTest`, `BiteshipIntegrationTest`, `CheckoutFlowTest`, `AiCmsAndPageTest`, `tests/Frontend/chatbot-popup-ui.test.mjs`.

## Blockers for the owner

1. **Valid Biteship API key** (production `biteship_live.*` or sandbox `biteship_test.*` from the Biteship dashboard). Without it, checkout rates cannot be verified end-to-end against the real Biteship API; the code serves the friendly message and logs `reason=auth_rejected`.
2. **Product images** are absent from the database (0 rows). The placeholder logic is correct; the store needs real product photos uploaded.
