<?php

use App\Http\Middleware\EnsureActiveCustomer;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureVerifiedCustomer;
use App\Http\Middleware\PreventUnintendedIndexing;
use App\Http\Middleware\RedirectWwwToApex;
use App\Http\Middleware\ResolveAdminBranch;
use App\Http\Middleware\ResolveStorefrontBranch;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind Coolify/Traefik the TLS connection is terminated at the proxy.
        // Trust the proxy headers so Laravel sees HTTPS and @vite emits https
        // asset URLs (no mixed content). Configured via TRUSTED_PROXIES; a
        // single "*" trusts any upstream proxy.
        $trustedProxies = env('TRUSTED_PROXIES', '');
        if ($trustedProxies !== '' && $trustedProxies !== null) {
            $middleware->trustProxies(
                at: $trustedProxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', (string) $trustedProxies)))),
            );
        }

        $middleware->append(SecurityHeaders::class);
        $middleware->append(RedirectWwwToApex::class);
        $middleware->append(PreventUnintendedIndexing::class);

        // Resolve the server-validated storefront branch for every web request
        // so storefront views (and controllers) share a single source of truth.
        $middleware->web(append: [
            ResolveStorefrontBranch::class,
            ResolveAdminBranch::class,
        ]);

        // Payment/shipping webhooks are called by external providers (DOIT,
        // Biteship) and carry no CSRF token — they are authenticated by
        // provider signature instead. Laravel 13 renamed the CSRF middleware to
        // PreventRequestForgery, so the legacy withoutMiddleware(VerifyCsrfToken)
        // no longer works; exclude the webhook paths here instead.
        $middleware->preventRequestForgery(except: [
            'webhooks/payment/*',
            'webhooks/shipping/*',
        ]);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'customer.active' => EnsureActiveCustomer::class,
            'customer.verified' => EnsureVerifiedCustomer::class,
            'branch.context' => ResolveStorefrontBranch::class,
            'admin.branch' => ResolveAdminBranch::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('customer.login'));
        $middleware->redirectUsersTo(function () {
            if (auth('customer')->check()) {
                return route('customer.profile');
            }

            return auth('web')->check() ? route('admin.dashboard') : route('home');
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

// Laravel's cache environment variables must also accept Windows drive paths.
if (PHP_OS_FAMILY === 'Windows') {
    foreach (range('A', 'Z') as $drive) {
        $app->addAbsoluteCachePathPrefix($drive.':\\');
        $app->addAbsoluteCachePathPrefix($drive.':/');
    }
}

return $app;
