<?php

namespace App\Http\Controllers\Storefront\Concerns;

use App\Services\AssetManifest;
use App\Services\SeoManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

trait RendersStorefrontPage
{
    /**
     * Render a storefront view with SEO metadata and the asset manifest,
     * applying the page's robots rule as an X-Robots-Tag header when it is
     * not indexable.
     */
    protected function renderStorefront(string $view, string $page, Request $request, array $extra = [], array $seoProduct = []): Response
    {
        $seoData = app(SeoManager::class)->resolveForRequest($page, $request, $seoProduct);

        $response = response()->view($view, array_merge([
            'availableAssets' => (object) app(AssetManifest::class)->all(),
            'seoHead' => $seoData['headHtml'],
        ], $extra));

        if (! $seoData['indexable']) {
            $response->header('X-Robots-Tag', $seoData['robots']);
        }

        return $response;
    }
}
