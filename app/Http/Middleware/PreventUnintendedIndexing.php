<?php

namespace App\Http\Middleware;

use App\Services\SeoManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventUnintendedIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! app(SeoManager::class)->isSiteIndexable($request)
            || $request->is('admin', 'admin/*', 'akun', 'akun/*', 'checkout', 'checkout/*', 'pesanan/*', 'wilayah/*', 'up', 'chatbot/*', 'produk/*/ulasan', 'pilih-cabang')
            || $response->getStatusCode() >= 400) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
