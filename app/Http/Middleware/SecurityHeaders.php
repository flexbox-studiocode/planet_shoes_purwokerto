<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;

        if (! $headers->has('X-Content-Type-Options')) {
            $headers->set('X-Content-Type-Options', 'nosniff');
        }

        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        if (! $headers->has('Permissions-Policy')) {
            $allowsGeolocation = $request->is('akun', 'akun/*', 'checkout', 'checkout/*');
            $headers->set(
                'Permissions-Policy',
                $allowsGeolocation
                    ? 'camera=(), microphone=(), geolocation=(self)'
                    : 'camera=(), microphone=(), geolocation=()',
            );
        }

        $isSensitive = $request->is(
            'pesanan/*',
            'akun',
            'akun/*',
            'admin',
            'admin/*',
            'checkout',
            'checkout/*',
            'masuk',
            'daftar',
            'asisten-ai',
            'chatbot/message',
            'chatbot/reset'
        );

        if ($isSensitive) {
            $headers->set('Referrer-Policy', 'no-referrer');

            $cacheControl = (string) $headers->get('Cache-Control', '');
            if (! str_contains($cacheControl, 'no-store')) {
                $headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0');
            }
        } elseif (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if (app()->isProduction() && $request->isSecure() && ! $headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
