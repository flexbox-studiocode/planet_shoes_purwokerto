<?php

namespace App\Http\Middleware;

use App\Services\SeoManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectWwwToApex
{
    public function __construct(private readonly SeoManager $seo) {}

    public function handle(Request $request, Closure $next): Response
    {
        $origin = $this->seo->resolveSiteUrl();

        if ($origin !== null
            && $this->seo->isSiteIndexable()
            && $request->getHost() === 'www.'.parse_url($origin, PHP_URL_HOST)
            && ($request->isMethod('GET') || $request->isMethod('HEAD'))) {
            return redirect()->away($origin.$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
