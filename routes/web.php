<?php

use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\SeoController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/kategori', [HomeController::class, 'categories'])->name('categories');
Route::get('/brand', [HomeController::class, 'brands'])->name('brands');
Route::get('/tentang', [HomeController::class, 'about'])->name('about');
Route::get('/kegiatan', [HomeController::class, 'events'])->name('events');
Route::get('/kegiatan/sunday-5k-run', [HomeController::class, 'event'])->name('events.sunday');
Route::get('/katalog', [HomeController::class, 'catalog'])->name('catalog');
Route::get('/produk/{product}', [HomeController::class, 'product'])->name('product');
Route::get('/keranjang', [HomeController::class, 'cart'])->name('cart');
Route::get('/cabang', [HomeController::class, 'branches'])->name('branches');
Route::get('/masuk', [HomeController::class, 'login'])->name('login');
Route::get('/daftar', [HomeController::class, 'register'])->name('register');
Route::get('/login', fn () => to_route('login', [], 301));
Route::get('/register', fn () => to_route('register', [], 301));

Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
