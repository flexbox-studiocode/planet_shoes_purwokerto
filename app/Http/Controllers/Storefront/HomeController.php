<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\SeoManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, SeoManager $seo): Response
    {
        return $this->render('home', $request, $seo);
    }

    public function categories(Request $request, SeoManager $seo): Response
    {
        return $this->render('categories', $request, $seo, [
            'seoCategoryDirectory' => $seo->renderCategoryDirectoryHtml(),
        ]);
    }

    public function catalog(Request $request, SeoManager $seo): Response
    {
        return $this->render('catalog', $request, $seo);
    }

    public function brands(Request $request, SeoManager $seo): Response
    {
        return $this->render('brands', $request, $seo, [
            'seoBrandDirectory' => $seo->renderBrandDirectoryHtml(),
        ]);
    }

    public function about(Request $request, SeoManager $seo): Response
    {
        return $this->render('about', $request, $seo);
    }

    public function events(Request $request, SeoManager $seo): Response
    {
        return $this->render('events', $request, $seo);
    }

    public function event(Request $request, SeoManager $seo): Response
    {
        return $this->render('event', $request, $seo);
    }

    public function product(string $product): Response
    {
        // No product may be exposed until the database catalog is connected.
        abort(404);
    }

    public function cart(Request $request, SeoManager $seo): Response
    {
        return $this->render('cart', $request, $seo);
    }

    public function branches(Request $request, SeoManager $seo): Response
    {
        return $this->render('branches', $request, $seo);
    }

    public function login(Request $request, SeoManager $seo): Response
    {
        return $this->render('login', $request, $seo);
    }

    public function register(Request $request, SeoManager $seo): Response
    {
        return $this->render('register', $request, $seo);
    }

    private function render(string $view, Request $request, SeoManager $seo, array $extra = []): Response
    {
        $availableAssets = [];

        foreach (glob(public_path('assets/*')) ?: [] as $path) {
            if (is_file($path) && preg_match('/\.(?:png|jpe?g|webp|avif|gif|svg)$/i', $path)) {
                $availableAssets[basename($path)] = asset('assets/'.basename($path));
            }
        }

        $seoData = $seo->resolveForRequest($view, $request);
        $response = response()->view($view, array_merge([
            'availableAssets' => (object) $availableAssets,
            'seoHead' => $seoData['headHtml'],
        ], $extra));

        if (! $seoData['indexable']) {
            $response->header('X-Robots-Tag', $seoData['robots']);
        }

        return $response;
    }
}
