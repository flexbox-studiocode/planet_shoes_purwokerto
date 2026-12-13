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

    public function categories(): View
    {
        return $this->render('categories');
    }

    public function catalog(): View
    {
        return $this->render('catalog');
    }

    public function brands(): View
    {
        return $this->render('brands');
    }

    public function about(): View
    {
        return $this->render('about');
    }

    public function events(): View
    {
        return $this->render('events');
    }

    public function event(): View
    {
        return $this->render('event');
    }

    public function product(string $product): View
    {
        // No product may be exposed until the database catalog is connected.
        abort(404);
    }

    public function cart(): View
    {
        return $this->render('cart');
    }

    public function branches(): View
    {
        return $this->render('branches');
    }

    public function login(): View
    {
        return $this->render('login');
    }

    public function register(): View
    {
        return $this->render('register');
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
