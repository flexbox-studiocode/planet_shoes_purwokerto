<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Payment\PaymentService;
use App\Services\Promotion\PromotionService;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use App\Services\Shipping\ShippingUnavailableException;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CheckoutController extends Controller
{
    use RendersStorefrontPage;

    public function __construct(
        private readonly CartService $cart,
        private readonly ShippingService $shipping,
        private readonly PromotionService $promotions,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $totals = $this->cart->totals();

        if ($totals['lines']->isEmpty()) {
            return redirect()->route('cart')->withErrors(['cart' => 'Keranjang masih kosong.']);
        }

        $token = bin2hex(random_bytes(24));
        $request->session()->put('checkout_token', $token);

        $shippingRates = $request->session()->get('checkout_rates', []);
        $savedAddresses = $request->user('customer')?->addresses()
            ->with(['province', 'regency', 'district', 'village'])
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get() ?? collect();

        return $this->renderStorefront('checkout', 'checkout', $request, [
            'cartTotals' => $totals,
            'checkoutToken' => $token,
            'shippingRates' => $shippingRates,
            'availableMethods' => app(PaymentService::class)->availableMethods(),
            'savedAddresses' => $savedAddresses,
        ]);
    }

    public function shippingRates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:10'],
        ]);

        $cart = $this->cart->current();

        if (! $cart || $cart->items()->count() === 0) {
            return response()->json(['message' => 'Keranjang masih kosong.'], 422);
        }

        try {
            $rates = $this->shipping->rates(
                new ShippingAddress($data['province'], $data['city'], $data['district'], $data['postal_code'] ?? null),
                $cart
            );
        } catch (ShippingUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        session(['checkout_rates' => $rates]);

        return response()->json([
            'rates' => array_map(fn (array $rate) => [
                'service' => $rate['service'],
                'label' => $rate['label'],
                'cost' => Money::rupiah($rate['cost_cents']),
                'etd' => $rate['etd'],
                'is_mock' => $rate['is_mock'],
            ], $rates),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'checkout_token' => ['required', 'string'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{8,32}$/'],
            'address' => ['required', 'string', 'max:500'],
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:500'],
            'shipping_service' => ['required', 'string', 'max:100'],
            'promotion_code' => ['nullable', 'string', 'max:64'],
        ]);

        if (! hash_equals((string) session('checkout_token'), $data['checkout_token'])) {
            return back()->withErrors(['checkout' => 'Sesi checkout tidak valid. Muat ulang halaman checkout.'])->withInput();
        }

        try {
            $this->cart->current(); // ensure guest cart token remains available
            $this->validateAvailability();
            $order = app(CheckoutService::class)->placeOrder($data);
        } catch (\DomainException $exception) {
            return back()->withErrors(['checkout' => $exception->getMessage()])->withInput();
        }

        session()->forget(['checkout_token', 'checkout_rates']);

        return redirect()->route('order.status', $order)->with('success', 'Pesanan '.$order->order_number.' dibuat. Pilih metode pembayaran.');
    }

    private function validateAvailability(): void
    {
        app(CheckoutService::class)->validateCartStillAvailable();
    }
}
