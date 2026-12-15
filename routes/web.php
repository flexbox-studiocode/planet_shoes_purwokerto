<?php

use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\OrderStatusController;
use App\Http\Controllers\Storefront\SeoController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/kategori', [HomeController::class, 'categories'])->name('categories');
Route::get('/brand', [HomeController::class, 'brands'])->name('brands');
Route::get('/tentang', [HomeController::class, 'about'])->name('about');
Route::get('/kegiatan', [HomeController::class, 'events'])->name('events');
Route::get('/kegiatan/sunday-5k-run', [HomeController::class, 'event'])->name('events.sunday');
Route::get('/katalog', [HomeController::class, 'catalog'])->name('catalog');
Route::get('/produk/{product}', [HomeController::class, 'product'])->name('product');
Route::get('/cabang', [HomeController::class, 'branches'])->name('branches');
Route::get('/masuk', [HomeController::class, 'login'])->name('login');
Route::get('/daftar', [HomeController::class, 'register'])->name('register');
Route::get('/login', [HomeController::class, 'redirectToLogin']);
Route::get('/register', [HomeController::class, 'redirectToRegister']);

Route::get('/keranjang', [CartController::class, 'index'])->name('cart');
Route::post('/keranjang/items', [CartController::class, 'store'])->name('cart.items.store');
Route::patch('/keranjang/items/{item}', [CartController::class, 'update'])->name('cart.items.update');
Route::delete('/keranjang/items/{item}', [CartController::class, 'destroy'])->name('cart.items.destroy');
Route::delete('/keranjang', [CartController::class, 'clear'])->name('cart.clear');

Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/checkout/shipping-rates', [CheckoutController::class, 'shippingRates'])->name('checkout.shipping-rates');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

Route::get('/pesanan/{order:access_token}', [OrderStatusController::class, 'show'])->name('order.status');
Route::post('/pesanan/{order:access_token}/pembayaran', [OrderStatusController::class, 'choosePayment'])->name('order.payment');
Route::post('/pesanan/{order:access_token}/bukti-transfer', [OrderStatusController::class, 'uploadProof'])->name('order.proof');

Route::post('/webhooks/payment/{provider}', PaymentWebhookController::class)->withoutMiddleware([VerifyCsrfToken::class])->name('webhooks.payment');

Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
