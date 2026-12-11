<?php

use App\Http\Controllers\Storefront\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/katalog', [HomeController::class, 'catalog'])->name('catalog');
Route::get('/produk/{product}', [HomeController::class, 'product'])->name('product');
Route::get('/keranjang', [HomeController::class, 'cart'])->name('cart');
Route::get('/cabang', [HomeController::class, 'branches'])->name('branches');
