<?php

use App\Http\Middleware\EnsureActiveCustomer;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureVerifiedCustomer;
use App\Http\Middleware\PreventUnintendedIndexing;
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
        $middleware->append(SecurityHeaders::class);
        $middleware->append(PreventUnintendedIndexing::class);
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'customer.active' => EnsureActiveCustomer::class,
            'customer.verified' => EnsureVerifiedCustomer::class,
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
