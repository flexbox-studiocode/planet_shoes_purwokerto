<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        return $this->render('home');
    }

    public function catalog(): View
    {
        return $this->render('catalog');
    }

    public function product(string $product): View
    {
        abort_unless(in_array($product, ['morelia', 'zen', 'kogyuku', 'spark'], true), 404);

        return $this->render('product');
    }

    public function cart(): View
    {
        return $this->render('cart');
    }

    public function branches(): View
    {
        return $this->render('branches');
    }

    private function render(string $view): View
    {
        $availableAssets = [];

        foreach (glob(public_path('assets/*')) ?: [] as $path) {
            if (is_file($path) && preg_match('/\.(?:png|jpe?g|webp|avif|gif|svg)$/i', $path)) {
                $availableAssets[basename($path)] = asset('assets/'.basename($path));
            }
        }

        return view($view, ['availableAssets' => (object) $availableAssets]);
    }
}
