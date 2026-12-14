<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\SeoManager;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function robots(SeoManager $seo): Response
    {
        return response($seo->buildRobotsTxt(), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function sitemap(SeoManager $seo): Response
    {
        $result = $seo->buildSitemapXml();
        $headers = [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ];
        if (! $result['indexable']) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }

        return response($result['xml'], 200, $headers);
    }
}
