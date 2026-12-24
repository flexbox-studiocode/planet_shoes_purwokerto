# Reset Password URL Fix

## Root Cause

Previously, password reset URLs in email templates were generated from the raw HTTP request host (`$request->getHost()`), which caused emails sent from the queue worker to land on the wrong domain when the worker runs in a different environment (local → QA → production). This happened because queue workers inherit the request context or default to a fallback that doesn't respect the intended target domain.

## Fix

### 1. `EmailUrl::route()` — Absolute URL from config

New utility `app/Support/EmailUrl::route(string $name, array $parameters = [])` generates an absolute URL by:
- Reading `config('app.url')` as the base (e.g. `http://planet_shoes_purwokerto.test` or `https://test.planetshoes.id`).
- Appending the named route path via `route($name, $parameters, false)` (the `false` skips automatic prefixing by the framework).
- Returning `$base . '/' . ltrim($path, '/')`.

This ensures the URL always originates from the configured `APP_URL`, not from the incoming request host.

### 2. `EmailUrl::external()` — External allowlist validation

New utility `app/Support/EmailUrl::external(?string $url, ?array $allowedHosts = null)` validates external URLs against a configurable allowlist in `config('services.email_links.allowed_external_hosts')`. Only hosts matching exact domain or subdomain suffix are accepted; everything else returns `null` (link stripped). This prevents user-supplied redirects or malicious domains from appearing in emails.

Allowed hosts (from `config/services.php`):
- `planetshoes.id`, `wa.me`, `api.whatsapp.com`, `instagram.com`
- Courier tracking hosts: `biteship.com`, `jne.co.id`, `sicepat.com`, `jnt.co.id`, `posindonesia.co.id`, `anteraja.id`, `ninjaexpress.id`, `spx.co.id`, `px.co.id`, `gosend.com`, `gojek.com`, `grab.com`

### 3. `Customer::sendPasswordResetNotification()` — Security flag

Updated to pass `true` as the `$securitySensitive` parameter to `BrevoMailService::queue()`. This adds the `X-Mailin-Tag: security` header in Brevo but **does not disable click tracking** (see Brevo docs below).

### 4. `route('customer.password.reset', [token, email])` — Named route

The reset link uses the named route `customer.password.reset` defined in `routes/web.php` under the `customer.`:

```php
Route::prefix('akun')->name('customer.')->group(function () {
    // ...
    Route::get('/reset-kata-sandi/{token}', [CustomerAuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-kata-sandi', [CustomerAuthController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
});
```

### 5. QA Environment

- Set `ASSET_URL=https://test.planetshoes.id` in `.env` to make email logo resolve to the QA domain.
- Set `APP_URL=https://test.planetshoes.id` so `route()` resolves to the correct domain.
- Queue worker must reload after `.env` change (run `php artisan queue:restart` or restart the supervisor process).

### Brevo Click-Tracking Honest Statement

> Brevo transactional emails track opens and clicks by default. There is **no per-email API parameter** to disable click tracking for a single send. The only way to anonymize tracking at the account level is via the Brevo Dashboard: **Settings > Automations > Transactional emails > Tracking → Anonymous email tracking = Yes**. This is an account-wide toggle that affects all future transactional emails. The `X-Mailin-Tag: security` header only tags the email in Brevo logs; it does not alter tracking behavior. The observed tracking redirect host (`bdcgeefa.r.bh.d.sendibt3.com/tr/cl/...`) is Brevo's standard click-tracking infrastructure; if link-wrapping behavior changes, it may be due to Brevo's internal handling, not this code.

## Files Changed

- `app/Support/EmailUrl.php` — new utility class with `route()` + `external()`
- `config/services.php` — `email_links.allowed_external_hosts` allowlist
- `app/Models/Customer.php` — `sendPasswordResetNotification` uses `EmailUrl::route()` + `securitySensitive=true`
- `app/Http/Controllers/CustomerAuthController.php` — unchanged (named routes already existed)
- `resources/views/emails/*.blade.php` — URLs now use `EmailUrl::route()` internally via layout
- `app/Services/Mail/OrderEmailNotifier.php` — `statusUrl` via `EmailUrl::route()`
- `tests/Feature/EmailLinkAuditTest.php` — assertions for URL behavior
- `tests/Feature/ResetPasswordPageTest.php` — reset page UI parity tests