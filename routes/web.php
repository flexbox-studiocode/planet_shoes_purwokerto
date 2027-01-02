<?php

use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\CustomerAddressController;
use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\CustomerComplaintController;
use App\Http\Controllers\CustomerNotificationController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Controllers\CustomerReturnController;
use App\Http\Controllers\Storefront\AiChatController;
use App\Http\Controllers\Storefront\BranchSwitchController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\MapTileController;
use App\Http\Controllers\Storefront\OrderStatusController;
use App\Http\Controllers\Storefront\ProductImageController;
use App\Http\Controllers\Storefront\ProductReviewController;
use App\Http\Controllers\Storefront\RegionController;
use App\Http\Controllers\Storefront\SeoController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use App\Http\Controllers\Webhooks\ShippingWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/api/beranda/produk', [HomeController::class, 'homeCatalogApi'])->middleware('throttle:120,1')->name('home.catalog.api');
Route::get('/kategori', [HomeController::class, 'categories'])->name('categories');
Route::get('/brand', [HomeController::class, 'brands'])->name('brands');
Route::get('/tentang', [HomeController::class, 'about'])->name('about');
Route::get('/sertifikat/{slug}', [HomeController::class, 'certificate'])
    ->where('slug', '[a-z0-9-]+')
    ->name('certificates.show');
Route::get('/kontak', [HomeController::class, 'contact'])->name('contact');
Route::get('/pengaduan', [HomeController::class, 'complaint'])->name('complaint');
Route::get('/kebijakan-privasi', [HomeController::class, 'policy'])->defaults('policy', 'privacy')->name('policy.privacy');
Route::get('/syarat-dan-ketentuan', [HomeController::class, 'policy'])->defaults('policy', 'terms')->name('policy.terms');
Route::get('/kebijakan-retur', [HomeController::class, 'policy'])->defaults('policy', 'returns')->name('policy.returns');
Route::get('/kebijakan-pengiriman', [HomeController::class, 'policy'])->defaults('policy', 'shipping')->name('policy.shipping');
Route::get('/kebijakan-cookie', [HomeController::class, 'policy'])->defaults('policy', 'cookies')->name('policy.cookies');
Route::get('/kebijakan-garansi', [HomeController::class, 'policy'])->defaults('policy', 'warranty')->name('policy.warranty');
Route::get('/panduan-ukuran', [HomeController::class, 'sizeGuide'])->name('sizeguide');
Route::get('/kegiatan', [HomeController::class, 'events'])->name('events');
Route::get('/kegiatan/sunday-5k-run', [HomeController::class, 'event'])->name('events.sunday');
Route::get('/kegiatan/{slug}', [HomeController::class, 'publishedEvent'])->name('events.detail');
Route::get('/katalog', [HomeController::class, 'catalog'])->name('catalog');
Route::get('/media/product-images/{image}/{version}/{width}', ProductImageController::class)
    ->whereNumber('image')->where('version', '[a-f0-9]{24}')->whereNumber('width')
    ->withoutMiddleware('web')->name('product.image');
Route::get('/produk/{product}', [HomeController::class, 'product'])->name('product');
Route::get('/produk/{product}/ulasan', [ProductReviewController::class, 'index'])
    ->middleware('throttle:60,1,product-reviews-read')
    ->name('product.reviews.index');
Route::post('/produk/{product}/ulasan', [ProductReviewController::class, 'store'])
    ->middleware(['auth:customer', 'customer.active', 'customer.verified', 'throttle:10,1,product-reviews-write'])
    ->name('product.reviews.store');
Route::get('/cabang', [HomeController::class, 'branches'])->name('branches');
Route::match(['get', 'post'], '/pilih-cabang', BranchSwitchController::class)->middleware('throttle:60,1,branch-switch')->block(120, 12)->name('branch.switch');
Route::get('/pilih-cabang/status', [BranchSwitchController::class, 'status'])->middleware('throttle:60,1,branch-status')->block(120, 12)->name('branch.status');

// Canonical customer auth URLs (Bahasa Indonesia). Named routes point here so
// every link and form in the storefront targets a single, working endpoint.
Route::middleware('guest:customer')->group(function () {
    Route::get('/checkout/masuk', [CustomerAuthController::class, 'showCheckoutLogin'])->name('checkout.login');
    Route::get('/masuk', [CustomerAuthController::class, 'showLogin'])->name('customer.login');
    Route::post('/masuk', [CustomerAuthController::class, 'login'])->middleware('throttle:20,1,customer-login')->name('customer.login.submit');
    Route::get('/daftar', [CustomerAuthController::class, 'showRegister'])->name('customer.register');
    Route::post('/daftar', [CustomerAuthController::class, 'register'])->middleware('throttle:15,1,customer-register')->name('customer.register.submit');
});

// Legacy English paths redirect to the canonical Bahasa URLs.
Route::get('/login', [HomeController::class, 'redirectToLogin']);
Route::get('/register', [HomeController::class, 'redirectToRegister']);

Route::prefix('akun')->name('customer.')->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('/masuk', [CustomerAuthController::class, 'showLogin'])->name('login.alias');
        Route::get('/daftar', [CustomerAuthController::class, 'showRegister'])->name('register.alias');
        Route::get('/lupa-kata-sandi', [CustomerAuthController::class, 'showForgot'])->name('password.request');
        Route::post('/lupa-kata-sandi', [CustomerAuthController::class, 'sendResetLink'])->middleware('throttle:10,1,customer-password-email')->name('password.email');
        Route::get('/reset-kata-sandi/{token}', [CustomerAuthController::class, 'showReset'])->name('password.reset');
        Route::post('/reset-kata-sandi', [CustomerAuthController::class, 'reset'])->middleware('throttle:10,1,customer-password-reset')->name('password.update');
    });
    // OTP email verification: reachable while logged in but unverified.
    Route::middleware(['auth:customer', 'customer.active'])->group(function () {
        Route::get('/verifikasi', [CustomerAuthController::class, 'showVerification'])->name('verify.show');
        Route::post('/verifikasi', [CustomerAuthController::class, 'verifyEmail'])->middleware('throttle:10,1,customer-verify-submit')->name('verify.submit');
        Route::post('/verifikasi/ulang', [CustomerAuthController::class, 'resendVerification'])->middleware('throttle:5,1,customer-verify-resend')->name('verify.resend');
        Route::post('/verifikasi/ganti-email', [CustomerAuthController::class, 'changeVerificationEmail'])->middleware('throttle:5,1,customer-verify-email')->name('verify.email');

        Route::get('/notifikasi', [CustomerNotificationController::class, 'index'])->middleware('throttle:60,1,customer-notif-read')->name('notifications.index');
        Route::post('/notifikasi/baca-semua', [CustomerNotificationController::class, 'markAllRead'])->middleware('throttle:30,1,customer-notif-write')->name('notifications.read-all');
        Route::post('/notifikasi/{notification}/baca', [CustomerNotificationController::class, 'markRead'])->middleware('throttle:60,1,customer-notif-write')->name('notifications.read');
        Route::post('/notifikasi/{notification}/toast-dilihat', [CustomerNotificationController::class, 'markToastShown'])->middleware('throttle:60,1,customer-notif-write')->name('notifications.toast-seen');
    });

    // Protected account features require a verified email.
    Route::middleware(['auth:customer', 'customer.active', 'customer.verified'])->group(function () {
        Route::get('/', [CustomerProfileController::class, 'show'])->name('profile');
        Route::put('/profil', [CustomerProfileController::class, 'update'])->middleware('throttle:10,1,customer-profile-update')->name('profile.update');
        Route::post('/profil/member', [CustomerProfileController::class, 'registerMember'])->middleware('throttle:10,1,customer-member-register')->name('profile.member.register');
        Route::get('/member/permohonan/{application}/bukti-pembayaran', [CustomerProfileController::class, 'memberPaymentProof'])->name('profile.member.proof');
        Route::put('/kata-sandi', [CustomerProfileController::class, 'updatePassword'])->name('password.change');
        Route::post('/keluar', [CustomerAuthController::class, 'logout'])->name('logout');
        Route::post('/hapus/konfirmasi', [CustomerProfileController::class, 'confirmDeletion'])
            ->middleware('throttle:20,1,customer-account-delete-confirm')->name('account.destroy.confirm');
        Route::delete('/hapus', [CustomerProfileController::class, 'destroy'])
            ->middleware('throttle:10,1,customer-account-delete')->name('account.destroy');

        Route::get('/alamat', [CustomerAddressController::class, 'index'])->name('addresses.index');
        Route::post('/alamat', [CustomerAddressController::class, 'store'])->middleware('throttle:30,1,customer-addresses')->name('addresses.store');
        Route::put('/alamat/{address}', [CustomerAddressController::class, 'update'])->middleware('throttle:30,1,customer-addresses')->name('addresses.update');
        Route::delete('/alamat/{address}', [CustomerAddressController::class, 'destroy'])->middleware('throttle:30,1,customer-addresses')->name('addresses.destroy');
        Route::post('/alamat/{address}/utama', [CustomerAddressController::class, 'setPrimary'])->middleware('throttle:30,1,customer-addresses')->name('addresses.primary');

        // Customer complaint tickets (server-backed).
        Route::get('/pengaduan', [CustomerComplaintController::class, 'index'])->name('complaints.index');
        Route::post('/pengaduan', [CustomerComplaintController::class, 'store'])->middleware('throttle:10,1,customer-complaints-store')->name('complaints.store');
        Route::get('/pengaduan/{complaint}', [CustomerComplaintController::class, 'show'])->name('complaints.show');
        Route::post('/pengaduan/{complaint}/balas', [CustomerComplaintController::class, 'reply'])->middleware('throttle:20,1,customer-complaints-reply')->name('complaints.reply');
        Route::get('/pengaduan/{complaint}/lampiran/{attachment}', [CustomerComplaintController::class, 'attachment'])->name('complaints.attachment');

        // Return & exchange requests (server-backed, manual admin refund recording only).
        Route::get('/retur', [CustomerReturnController::class, 'index'])->name('returns.index');
        Route::post('/retur', [CustomerReturnController::class, 'store'])->middleware('throttle:10,1,customer-returns-store')->name('returns.store');
        Route::get('/retur/{returnRequest}', [CustomerReturnController::class, 'show'])->name('returns.show');
    });
});

Route::prefix('wilayah')->name('regions.')->group(function () {
    Route::get('/provinsi', [RegionController::class, 'provinces'])->name('provinces');
    Route::get('/kabupaten-kota', [RegionController::class, 'regencies'])->name('regencies');
    Route::get('/kecamatan', [RegionController::class, 'districts'])->name('districts');
    Route::get('/desa-kelurahan', [RegionController::class, 'villages'])->name('villages');
});

Route::prefix('peta')->name('maps.')->group(function () {
    Route::get('/tile/{z}/{x}/{y}', [MapTileController::class, 'tile'])
        ->whereNumber('z')->whereNumber('x')->whereNumber('y')
        ->withoutMiddleware('web')
        ->middleware('throttle:240,1,map-tiles')
        ->name('tile');
    Route::get('/reverse-geocode', [MapTileController::class, 'reverseGeocode'])
        ->middleware('throttle:30,1,map-reverse-geocode')
        ->name('reverse-geocode');
});

Route::get('/keranjang', [CartController::class, 'index'])->name('cart');
Route::post('/keranjang/items', [CartController::class, 'store'])->name('cart.items.store');
Route::patch('/keranjang/items/{item}', [CartController::class, 'update'])->name('cart.items.update');
Route::delete('/keranjang/items/{item}', [CartController::class, 'destroy'])->name('cart.items.destroy');
Route::put('/keranjang/pilihan', [CartController::class, 'select'])->middleware('throttle:60,1,cart-select')->name('cart.select');
Route::delete('/keranjang', [CartController::class, 'clear'])->name('cart.clear');

// Checkout and order creation require logged-in, active, verified customer.
Route::middleware(['auth:customer', 'customer.active', 'customer.verified'])->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('/checkout/shipping-rates', [CheckoutController::class, 'shippingRates'])->middleware('throttle:30,1,checkout-shipping-rates')->name('checkout.shipping-rates');
    Route::post('/checkout/voucher', [CheckoutController::class, 'promotionQuote'])->middleware('throttle:30,1,checkout-voucher')->name('checkout.promotion-quote');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:20,1,checkout-store')->name('checkout.store');
});

Route::get('/pesanan/{order:access_token}', [OrderStatusController::class, 'show'])->name('order.status');
Route::post('/pesanan/{order:access_token}/pembayaran', [OrderStatusController::class, 'choosePayment'])->middleware('throttle:20,1,order-payment')->name('order.payment');
Route::post('/pesanan/{order:access_token}/bukti-transfer', [OrderStatusController::class, 'uploadProof'])->middleware('throttle:15,1,order-proof')->name('order.proof');
Route::get('/pesanan/{order:access_token}/bukti-transfer/{proof}', [OrderStatusController::class, 'viewProof'])->name('order.proof.view');
Route::post('/pesanan/{order:access_token}/batal', [OrderStatusController::class, 'cancel'])->middleware('throttle:10,1,order-cancel')->name('order.cancel');
Route::get('/pembayaran/qris/{code}', [OrderStatusController::class, 'qrisImage'])->where('code', '[a-z0-9_-]+')->name('payment-methods.qris-image');

Route::post('/webhooks/payment/{provider}', PaymentWebhookController::class)->name('webhooks.payment');
Route::post('/webhooks/shipping/biteship', ShippingWebhookController::class)->name('webhooks.shipping.biteship');

// Halaman penuh Chatbot AI & API publik terbatas rate limit.
Route::get('/asisten-ai', [AiChatController::class, 'show'])->name('ai.chat');
Route::prefix('chatbot')->name('chatbot.')->group(function () {
    Route::get('/status', [ChatbotController::class, 'status'])->middleware('throttle:120,1,chatbot-status')->name('status');
    Route::get('/history', [ChatbotController::class, 'history'])->middleware('throttle:60,1,chatbot-history')->name('history');
    Route::post('/message', [ChatbotController::class, 'message'])->middleware('throttle:20,1,chatbot-message')->block(120, 12)->name('message');
    Route::post('/reset', [ChatbotController::class, 'reset'])->middleware('throttle:15,1,chatbot-reset')->name('reset');
});

Route::get('/robots.txt', [SeoController::class, 'robots'])->withoutMiddleware('web')->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->withoutMiddleware('web')->name('seo.sitemap');
