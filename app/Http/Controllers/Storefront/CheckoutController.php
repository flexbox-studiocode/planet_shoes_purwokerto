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
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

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
        $customer = $request->user('customer');
        $savedAddresses = $customer?->addresses()
            ->with(['province', 'regency', 'district', 'village'])
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get() ?? collect();

        // Determine the saved address that should be initially selected.
        // - If the form was submitted with validation errors and old('saved_address_id') exists,
        //   that saved address is used even if it no longer belongs to the current customer
        //     (the fields below will fall back to old input).
        // - Otherwise use the primary address (sorted first) or null for guest.
        $selectedSavedAddressId = null;
        $hasOldAddress = false;

        if ($request->session()->hasOldInput()) {
            $hasOldAddress = true;
            $selectedSavedAddressId = $request->old('saved_address_id');
            // If old ID was provided and we have a customer, verify ownership
            // (validation will reject if it doesn't; here we simply mark it).
            if ($customer && $selectedSavedAddressId !== null) {
                $owned = $customer->addresses()->whereKey($selectedSavedAddressId)->exists();
                if (! $owned) {
                    // Ownership lost; treat as manual entry.
                    $selectedSavedAddressId = null;
                    $hasOldAddress = false;
                }
            }
        } elseif ($customer && $savedAddresses->isNotEmpty()) {
            // Use the primary address (first after orderByDesc('is_primary').orderBy('id')).
            $selectedSavedAddressId = $savedAddresses->first()->id;
        }

        $selectedAddress = $selectedSavedAddressId !== null
            ? $savedAddresses->firstWhere('id', (int) $selectedSavedAddressId)
            : null;

        if ($selectedAddress) {
            $fp = $this->addressFingerprint([
                'province' => $selectedAddress->province?->name ?? '',
                'city' => $selectedAddress->regency?->name ?? '',
                'district' => $selectedAddress->district?->name ?? '',
                'village' => $selectedAddress->village?->name ?? '',
                'postal_code' => $selectedAddress->postal_code ?? '',
            ]);
            $storedAddress = $request->session()->get('checkout_rates_address');
            if (! $hasOldAddress && $storedAddress && $storedAddress !== $fp) {
                $request->session()->forget(['checkout_rates', 'checkout_rates_address']);
                $shippingRates = [];
            }
        }

        // Build prefill data so that the Blade template can render form fields with the
        // correct initial values. The `old()` helper in the view always takes precedence,
        // so if the user submitted the form with errors the old values will be kept;
        // otherwise the prefill values appear when the page first loads.
        $prefill = $selectedAddress ? [
            'recipient_name' => $selectedAddress->recipient_name,
            'recipient_phone' => $selectedAddress->recipient_phone,
            'address' => $selectedAddress->address,
            'province' => $selectedAddress->province?->name ?? '',
            'city' => $selectedAddress->regency?->name ?? '',
            'district' => $selectedAddress->district?->name ?? '',
            'village' => $selectedAddress->village?->name ?? '',
            'postal_code' => $selectedAddress->postal_code ?? '',
        ] : [];

        $products = new EloquentCollection($totals['lines']->pluck('variant.product')->filter()->all());
        $products->loadMissing('images');

        $response = $this->renderStorefront('checkout', 'checkout', $request, [
            'cartTotals' => $totals,
            'checkoutToken' => $token,
            'shippingRates' => $shippingRates,
            'availableMethods' => app(PaymentService::class)->availableMethods(),
            'savedAddresses' => $savedAddresses,
            'selectedSavedAddressId' => $selectedAddress?->id,
            'hasOldAddress' => $hasOldAddress,
            'prefill' => $prefill,
        ]);

        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma', 'no-cache');

        return $response;
    }

    public function shippingRates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'village' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        // Invalidate any previously calculated rates before attempting a new calculation.
        // This ensures a stale shipping service from an older address can never be reused.
        $request->session()->forget(['checkout_rates', 'checkout_rates_address']);

        $cart = $this->cart->current();

        if (! $cart || $cart->items()->count() === 0) {
            return response()->json(['message' => 'Keranjang masih kosong.'], 422);
        }

        try {
            $rates = $this->shipping->rates(
                new ShippingAddress(
                    $data['province'],
                    $data['city'],
                    $data['district'],
                    $data['postal_code'] ?? null,
                    $data['village'] ?? null,
                    isset($data['latitude']) ? (float) $data['latitude'] : null,
                    isset($data['longitude']) ? (float) $data['longitude'] : null,
                ),
                $cart
            );
        } catch (ShippingUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        session([
            'checkout_rates' => $rates,
            'checkout_rates_address' => $this->addressFingerprint($data),
        ]);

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
            'village' => ['required', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:500'],
            'shipping_service' => ['required', 'string', 'max:100'],
            'promotion_code' => ['nullable', 'string', 'max:64'],
            'saved_address_id' => ['nullable', 'integer', Rule::exists('customer_addresses', 'id')
                ->where(function ($query) use ($request) {
                    $customer = $request->user('customer');
                    if ($customer) {
                        $query->where('customer_id', $customer->id);
                    }
                })],
        ]);
        // If a saved_address_id was provided, it must belong to the logged-in customer.
        // Guest checkouts that include a saved_address_id are rejected silently (validation
        // above already prevents; this block is a safety net). If an owned address was
        // selected, the corresponding text fields are already pre-filled; otherwise they
        // remain empty for manual entry.
        if (! $request->user('customer') && array_key_exists('saved_address_id', $data) && $data['saved_address_id'] !== null) {
            return back()->withErrors(['saved_address_id' => 'Alamat tersimpan hanya untuk pelanggan yang sudah login.'])->withInput();
        }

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

    private function addressFingerprint(array $data): string
    {
        return hash('sha256', json_encode([
            'province' => trim((string) ($data['province'] ?? '')),
            'city' => trim((string) ($data['city'] ?? '')),
            'district' => trim((string) ($data['district'] ?? '')),
            'village' => trim((string) ($data['village'] ?? '')),
            'postal_code' => trim((string) ($data['postal_code'] ?? '')),
        ], JSON_THROW_ON_ERROR));
    }
}
