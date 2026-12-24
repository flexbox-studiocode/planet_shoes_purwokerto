# Premium Email Template Design

## Overview

This milestone redesigned all 9 transactional email templates for Planet Shoes Purwokerto using a unified premium table-based layout with Brevo integration.

## Design Decisions

- **Table-based HTML**: All templates use table layouts for maximum email client compatibility (Gmail, Outlook, Apple Mail).
- **Color scheme**: Black header with yellow accent (`#FFD700`), consistent with brand guidelines.
- **Preheader text**: Included in `<table>` structure before preheader text for better inbox preview.
- **Logo URL**: Absolute public HTTPS from `config('app.asset_url')` → `app.url` → `https://planetshoes.id` fallback chain, never local `/assets/` paths.
- **Alt text fallback**: `<img>` tags include descriptive `alt` text for clients that block images.
- **Plain-text converter**: Single `EmailPlainTextConverter` class converts HTML to plain text via `strip_tags()` + entity decoding; fed to Brevo `textContent`. Eliminates duplicate text templates.
- **Inline styles**: All CSS inlined via `style` attributes — media queries stripped, Outlook/Gmail safe.
- **HTML→text conversion**: Used in `BrevoMailService::send()` with `$securitySensitive` flag adds `X-Mailin-Tag: security` header only.

## Templates Redesigned (9 total)

| Template | Key Changes |
|---|---|
| `reset-password` | Policy checklist, strength bar, `data-page="reset-password"` |
| `verify-otp` | OTP code display, friendly messages |
| `welcome` | Replaced data-URI backgrounds with `&#10003;` spans |
| `order-created` | Status summary, items table |
| `payment-success` | Payment confirmation badge, status URL |
| `payment-failed` | Failure reason, retry CTA |
| `order-status` | Order status badge + timeline |
| `order-shipped` | Tracking number + courier link |
| `account-deleted` | Deletion confirmation, data privacy note |

## Brevo Integration

- `BrevoMailService::send()` accepts `$securitySensitive = false` parameter.
- When `true`: adds `X-Mailin-Tag: security` header only. **Does NOT disable Brevo click/open tracking** — that requires account-level dashboard toggle (Settings > Automations > Transactional emails > Tracking → Anonymous email tracking). See `docs/RESET-PASSWORD-URL-FIX.md` for honest Brevo tracking statement.
- Fallback: `Mail::send([], [], fn($m) => ...->html()->text())` sends `textContent` + HTML via Symfony Email `\mixin`; Brevo receives both `htmlContent` and `textContent`.
- On failure: `SendTransactionalEmail` job releases after 120s, does not throw.

## QA Environment Setup

- Set `ASSET_URL=https://test.planetshoes.id` in `.env` (or `config/app.php` `asset_url` pin).
- Set `APP_URL=https://test.planetshoes.id` for route() helper to resolve absolute URLs correctly.
- Without `ASSET_URL`, email logo falls back to `https://planetshoes.id`.

## Files Changed

- `config/app.php` — added `'asset_url' => env('ASSET_URL')`
- `app/Services/Mail/EmailPlainTextConverter.php` — new class
- `resources/views/emails/layout.blade.php` — rebuilt table-based layout
- `resources/views/emails/partials/button.blade.php` — new button partial
- `resources/views/emails/*.blade.php` — all 9 templates rewritten `@extends('emails.layout')`
- `app/Services/Mail/BrevoMailService.php` — `textContent` + `securitySensitive`
- `app/Models/Customer.php` — `sendPasswordResetNotification` uses `EmailUrl::route()` + `securitySensitive=true`
- `app/Support/EmailUrl.php` — new utility: `route()` + `external()` with allowlist validation
- `config/services.php` — `email_links.allowed_external_hosts` allowlist
- `app/Services/Mail/OrderEmailNotifier.php` — `statusUrl` via `EmailUrl::route()`
- `resources/css/account.css` — `[data-page="reset-password"]` strength bar styles
- `resources/css/ai-chatbot.css` — offline chip restyles
- `resources/js/chatbot.js` — offline banner → compact chip
- `tests/Feature/EmailLinkAuditTest.php` — URL assertions
- `tests/Feature/ResetPasswordPageTest.php` — reset page UI tests
- `tests/Feature/EmailLinkAuditTest.php` — link audit tests