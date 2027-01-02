<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\District;
use App\Models\LoyaltySetting;
use App\Models\PaymentMethod;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Services\Branch\BranchContext;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Member\LoyaltyPointService;
use App\Services\Member\MemberBenefitService;
use App\Services\Payment\PaymentService;
use App\Services\Promotion\PromotionService;
use App\Services\Shipping\RateMapper\ServiceCatalogue;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use App\Services\Shipping\ShippingUnavailableException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    use RendersStorefrontPage;

    public function __construct(
        private readonly CartService $cart,
        private readonly ShippingService $shipping,
        private readonly PromotionService $promotions,
        private readonly BranchContext $branchContext,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        try {
            $this->cart->resumeBuyNow();
        } catch (\DomainException $exception) {
            return redirect()->route('cart')->withErrors(['cart' => $exception->getMessage()]);
        }

        $totals = $this->cart->totals(null, $this->cart->selectedItemIds());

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
        // The selected saved address ALWAYS becomes the source of truth for address data
        // and shipping rate fingerprint, overriding any stale old input to prevent
        // tampered province/city/district values from being submitted.
        $selectedSavedAddressId = null;
        $hasOldAddress = false;

        if ($request->session()->hasOldInput()) {
            $hasOldAddress = true;
            $oldSavedAddressId = $request->old('saved_address_id');
            if ($oldSavedAddressId !== null && $oldSavedAddressId !== '') {
                // If old ID was provided and we have a customer, verify ownership
                if ($customer && $customer->addresses()->whereKey($oldSavedAddressId)->exists()) {
                    $selectedSavedAddressId = $oldSavedAddressId;
                }
                // Otherwise (guest or non-owned) treat as manual entry.
                $hasOldAddress = false;
            }
        } elseif ($customer && $savedAddresses->isNotEmpty()) {
            // Use the primary address (first after orderByDesc('is_primary').orderBy('id')).
            $selectedSavedAddressId = $savedAddresses->first()->id;
        }

        $selectedAddress = $selectedSavedAddressId !== null
            ? $savedAddresses->firstWhere('id', (int) $selectedSavedAddressId)
            : null;

        // When a saved address is selected, always derive address data and fingerprint
        // from the database record, regardless of old input. This ensures the order
        // snapshot uses correct, owned data and prevents tampered region values.
        if ($selectedAddress) {
            // Always invalidate stale rates when a saved address takes over,
            // regardless of old input presence, to force a fresh calculation.
            $request->session()->forget(['checkout_rates', 'checkout_rates_address']);
            $shippingRates = [];
        }

        // Build prefill data so that the Blade template can render form fields with the
        // correct initial values. The `old()` helper in the view always takes precedence,
        // so if the user submitted the form with errors the old values will be kept;
        // otherwise the prefill values appear when the page first loads.
        // When a saved address is selected, DB values are the source of truth even
        // if old() contains different values (prevents tampering).
        if ($selectedAddress) {
            $prefill = [
                'recipient_name' => $selectedAddress->recipient_name,
                'recipient_phone' => $selectedAddress->recipient_phone,
                'address' => $selectedAddress->address,
                'notes' => $selectedAddress->notes ?? '',
                'province' => $selectedAddress->province?->name ?? '',
                'city' => $selectedAddress->regency?->name ?? '',
                'district' => $selectedAddress->district?->name ?? '',
                'village' => $selectedAddress->village?->name ?? '',
                'postal_code' => $selectedAddress->postal_code ?? '',
                'latitude' => $selectedAddress->latitude !== null ? (string) $selectedAddress->latitude : '',
                'longitude' => $selectedAddress->longitude !== null ? (string) $selectedAddress->longitude : '',
            ];
        } elseif ($hasOldAddress) {
            $prefill = [
                'recipient_name' => $request->old('recipient_name'),
                'recipient_phone' => $request->old('recipient_phone'),
                'address' => $request->old('address'),
                'province' => $request->old('province'),
                'city' => $request->old('city'),
                'district' => $request->old('district'),
                'village' => $request->old('village'),
                'postal_code' => $request->old('postal_code'),
                'latitude' => $request->old('latitude'),
                'longitude' => $request->old('longitude'),
            ];
        } else {
            $prefill = [];
        }

        $products = new EloquentCollection($totals['lines']->pluck('variant.product')->filter()->all());
        $products->loadMissing('images');

        $cart = $this->cart->current();
        $cartFingerprint = $cart ? $this->shipping->cartFingerprint($cart) : '';

        // Loyalty points panel data: shown to every logged-in customer whenever
        // the program is enabled (balance 0 shows a short explainer instead).
        $loyalty = app(LoyaltyPointService::class);
        $loyaltyEnabled = $loyalty->enabled();
        $loyaltyBalance = $customer ? (int) $customer->membership_points : 0;
        $loyaltyMaxRedeemable = $customer && $loyaltyEnabled
            ? $loyalty->maxRedeemablePoints($customer, (int) $totals['subtotal_cents'])
            : 0;
        $loyaltyRupiahPer100 = (int) LoyaltySetting::settings()->redeem_rupiah_per_100_points;
        $loyaltyMinRedeem = (int) LoyaltySetting::settings()->min_redeem_points;
        $isMember = (bool) $customer?->isMember();
        $memberDiscount = app(MemberBenefitService::class)->discountFor($customer, (int) $totals['subtotal_cents']);
        $estimatedEarnBaseCents = max(0, (int) $totals['subtotal_cents'] - (int) ($memberDiscount['cents'] ?? 0));
        $estimatedEarnPoints = $loyaltyEnabled
            ? $loyalty->pointsForSpend(Money::fromCents($estimatedEarnBaseCents))
            : 0;

        $paymentService = app(PaymentService::class);
        $manualMethodGroups = $this->buildCheckoutPaymentCards($paymentService->activeManualMethods());

        $response = $this->renderStorefront('checkout', 'checkout', $request, [
            'cartTotals' => $totals,
            'checkoutToken' => $token,
            'shippingRates' => $shippingRates,
            'instantEnabledForCart' => $cart && $this->shipping->instantAvailableFor($cart),
            'availableMethods' => $paymentService->availableMethods(),
            'manualPaymentCards' => $manualMethodGroups,
            'savedAddresses' => $savedAddresses,
            'selectedSavedAddressId' => $selectedAddress?->id,
            'hasOldAddress' => $hasOldAddress,
            'prefill' => $prefill,
            'cartFingerprint' => $cartFingerprint,
            'loyaltyEnabled' => $loyaltyEnabled,
            'loyaltyBalance' => $loyaltyBalance,
            'loyaltyMaxRedeemable' => $loyaltyMaxRedeemable,
            'loyaltyRupiahPer100' => $loyaltyRupiahPer100,
            'loyaltyMinRedeem' => $loyaltyMinRedeem,
            'isMember' => $isMember,
            'memberDiscount' => $memberDiscount,
            'estimatedEarnPoints' => $estimatedEarnPoints,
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
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        // Region names are never trusted from the frontend alone: they must
        // resolve to a real hierarchy row (province → regency → district).
        $regionChain = $this->resolveRegionChain($data);
        if ($regionChain === null) {
            return response()->json(['message' => 'Wilayah pengiriman tidak dikenali. Pilih ulang provinsi, kota/kabupaten, dan kecamatan.'], 422);
        }

        // Backfill postal_code from the verified administrative village when the
        // customer did not type a postal code or share GPS coordinates.
        $resolvedPostalCode = filled($data['postal_code'] ?? null)
            ? trim((string) $data['postal_code'])
            : ($regionChain['village']?->postal_code ?? null);
        $data['postal_code'] = $resolvedPostalCode;

        // Invalidate any previously calculated rates before attempting a new calculation.
        // This ensures a stale shipping service from an older address can never be reused.
        $request->session()->forget(['checkout_rates', 'checkout_rates_address']);

        $cart = $this->cart->current();

        if (! $cart || $cart->items()->count() === 0) {
            return response()->json(['message' => 'Keranjang masih kosong.'], 422);
        }

        $address = new ShippingAddress(
            $data['province'],
            $data['city'],
            $data['district'],
            $resolvedPostalCode,
            $data['address'] ?? null,
            isset($data['latitude']) ? (float) $data['latitude'] : null,
            isset($data['longitude']) ? (float) $data['longitude'] : null,
        );

        try {
            $rates = $this->shipping->rates($address, $cart);
        } catch (ShippingUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $instantInfo = $this->shipping->instantInfo($address, $cart);

        // Persist the destination coordinates in each rate snapshot so the
        // Biteship order payload can carry destination_coordinate later.
        $ratesWithDestination = array_map(function (array $rate) use ($address) {
            $rate['destination_latitude'] = $address->latitude;
            $rate['destination_longitude'] = $address->longitude;
            $rate['destination_address'] = $address->address;
            $rate['destination_postal_code'] = $address->postalCode;

            return $rate;
        }, $rates);

        session([
            'checkout_rates' => $ratesWithDestination,
            'checkout_rates_address' => $this->addressFingerprint($data),
        ]);

        // Map ServiceCatalogue descriptions to the 'description' field so
        // service blurbs (e.g. "Pengiriman cepat untuk area yang dijangkau
        // layanan Grab.") are available for the checkout card detail. This is
        // rendered by the inline checkout script; CheckoutFlow.js is unused.
        $descriptionMap = [];
        foreach ($rates as $rate) {
            $svcKey = $rate['service'] ?? '';
            if ($svcKey && isset($rate['service_description'])) {
                $descriptionMap[$svcKey] = $rate['service_description'];
            }
        }

        $mappedRates = array_map(fn (array $rate) => [
            'service' => $rate['service'],
            'label' => $rate['label'],
            'cost' => Money::rupiah($rate['cost_cents']),
            'cost_cents' => $rate['cost_cents'],
            'etd' => $rate['etd'],
            'is_mock' => $rate['is_mock'],
            'courier' => $rate['courier'] ?? ($rate['courier_code'] ?? null),
            'provider' => $rate['provider'] ?? null,
            'description' => $descriptionMap[$rate['service']] ?? '',
        ], $rates);

        // Tiered grouping (Instant Planet Shoes / Grab / J&T / JNE) for the
        // checkout UI. This is built from the same stored rates — the frontend
        // never sees prices that aren't already server-validated.
        $grouped = ServiceCatalogue::group($rates);

        return response()->json([
            'rates' => $mappedRates,
            'grouped' => $grouped,
            'carrier_notice' => $this->shipping->lastCarrierError(),
            'instant' => $instantInfo === null ? null : [
                'available' => $instantInfo['available'],
                'distance_km' => $instantInfo['distance_km'],
                'max_radius_km' => $instantInfo['max_radius_km'] ?? 15,
                'reason' => $instantInfo['reason'],
                'description' => $instantInfo['description'] ?? 'Layanan pengantaran internal gratis khusus wilayah Purwokerto.',
                'eta' => $instantInfo['eta'] ?? null,
                'eta_source' => $instantInfo['eta_source'] ?? 'internal_operational',
                'operational_hours' => $instantInfo['operational_hours'] ?? null,
                'cutoff_time' => $instantInfo['cutoff_time'] ?? null,
                'origin' => $instantInfo['origin'] ?? null,
            ],
        ]);
    }

    public function promotionQuote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'shipping_service' => ['nullable', 'string', 'max:100'],
        ]);
        $totals = $this->cart->totals(null, $this->cart->selectedItemIds());
        if ($totals['lines']->isEmpty()) {
            return response()->json(['message' => 'Keranjang masih kosong.'], 422);
        }

        try {
            $resolved = $this->promotions->resolve(trim($data['code']), $totals['subtotal_cents'], $this->branchContext->current());
        } catch (\DomainException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        $promo = $resolved['promotion'];
        $subtotalCents = (int) $totals['subtotal_cents'];
        $discountCents = (int) ($resolved['discount_cents'] ?? 0);
        $minimumCents = Money::toCents($promo->minimum_purchase);

        // The selected shipping cost, when present, is looked up from the
        // server-side rate cache (never trusted from the request) so the
        // voucher result can show an accurate final total.
        $shippingCents = 0;
        $selectedService = $data['shipping_service'] ?? null;
        if (filled($selectedService)) {
            foreach ((array) session('checkout_rates', []) as $rate) {
                if (($rate['service'] ?? null) === $selectedService) {
                    $shippingCents = (int) ($rate['cost_cents'] ?? 0);
                    break;
                }
            }
        }
        $finalTotalCents = max(0, $subtotalCents - $discountCents + $shippingCents);

        $valueLabel = $promo->type === 'percent'
            ? rtrim(rtrim(number_format((float) $promo->value, 2, '.', ''), '0'), '.').'%'
            : Money::rupiah(Money::toCents($promo->value));

        return response()->json([
            'message' => 'Voucher berhasil digunakan.',
            'code' => $promo->code,
            'name' => $promo->name,
            'type' => $promo->type,
            'type_label' => $promo->type === 'percent' ? 'Persentase' : 'Nominal',
            'value' => (float) $promo->value,
            'value_label' => $valueLabel,
            'minimum_purchase_cents' => $minimumCents,
            'minimum_purchase_label' => $minimumCents > 0 ? Money::rupiah($minimumCents) : 'Tanpa minimum',
            'subtotal_cents' => $subtotalCents,
            'shipping_cents' => $shippingCents,
            'discount_cents' => $discountCents,
            'discount_label' => '−'.Money::rupiah($discountCents),
            'final_total_cents' => $finalTotalCents,
            'final_total_label' => Money::rupiah($finalTotalCents),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'checkout_token' => ['required', 'string'],
            'terms' => ['required', 'accepted'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{8,32}$/'],
            'address' => ['required', 'string', 'max:500'],
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'village' => ['required', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'notes' => ['nullable', 'string', 'max:500'],
            'shipping_service' => ['required', 'string', 'max:100'],
            'payment_method' => ['nullable', 'string', 'max:48'],
            'promotion_code' => ['nullable', 'string', 'max:64'],
            'loyalty_points' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'saved_address_id' => ['nullable', 'integer', Rule::exists('customer_addresses', 'id')
                ->where(function ($query) use ($request) {
                    $customer = $request->user('customer');
                    if ($customer) {
                        $query->where('customer_id', $customer->id);
                    }
                })],
        ]);
        // When a saved_address_id is selected and belongs to the customer,
        // override the submitted address data with the database record.
        // This ensures the order snapshot uses the true, owned address data
        // and prevents any tampered province/city/district values from the frontend.
        $finalData = $data;
        if ($request->user('customer') && array_key_exists('saved_address_id', $data) && $data['saved_address_id'] !== null) {
            $savedAddress = $request->user('customer')->addresses()
                ->with(['province', 'regency', 'district', 'village'])
                ->where('id', $data['saved_address_id'])
                ->first();

            if ($savedAddress) {
                $finalData = array_merge($data, [
                    'recipient_name' => $savedAddress->recipient_name,
                    'recipient_phone' => $savedAddress->recipient_phone,
                    'address' => $savedAddress->address,
                    'notes' => filled($data['notes'] ?? null) ? $data['notes'] : ($savedAddress->notes ?? null),
                    'province' => $savedAddress->province?->name ?? $data['province'],
                    'city' => $savedAddress->regency?->name ?? $data['city'],
                    'district' => $savedAddress->district?->name ?? $data['district'],
                    'village' => $savedAddress->village?->name ?? $data['village'],
                    'postal_code' => $savedAddress->postal_code ?? $data['postal_code'],
                    'latitude' => $savedAddress->latitude !== null ? (float) $savedAddress->latitude : ($data['latitude'] ?? null),
                    'longitude' => $savedAddress->longitude !== null ? (float) $savedAddress->longitude : ($data['longitude'] ?? null),
                ]);
            }
        }

        // If a saved_address_id was provided, it must belong to the logged-in customer.
        // Guest checkouts that include a saved_address_id are rejected silently (validation
        // above already prevents; this block is a safety net).
        if (! $request->user('customer') && array_key_exists('saved_address_id', $finalData) && $finalData['saved_address_id'] !== null) {
            return redirect()->route('checkout.show')->withErrors(['saved_address_id' => 'Alamat tersimpan hanya untuk pelanggan yang sudah login.'])->withInput();
        }

        // The final address (manual entry or saved-address override) must resolve
        // to a real region hierarchy in the database; names from the frontend are
        // never trusted on their own.
        $regionChain = $this->resolveRegionChain($finalData);
        if ($regionChain === null) {
            return redirect()->route('checkout.show')->withErrors(['province' => 'Wilayah yang dipilih tidak dikenali. Pilih ulang provinsi, kota/kabupaten, kecamatan, dan kelurahan.'])->withInput();
        }
        if (blank($finalData['postal_code'] ?? null) && filled($regionChain['village']?->postal_code ?? null)) {
            $finalData['postal_code'] = $regionChain['village']->postal_code;
        }

        if (! hash_equals((string) session('checkout_token'), $finalData['checkout_token'])) {
            return redirect()->route('checkout.show')->withErrors(['checkout' => 'Sesi checkout tidak valid. Muat ulang halaman checkout.'])->withInput();
        }

        // The shipping rate cached in the session is bound to the address that was
        // used when "Hitung ongkir" was clicked. If the address has changed since then
        // (saved-address switch or manual edit), reject the stale rate and require a
        // fresh calculation so a customer is never charged for the previous address.
        // Even without a stored fingerprint, CheckoutService::placeOrder re-validates
        // the address fingerprint against the cached rate set, so a stale rate can
        // never be accepted.
        $ratesAddress = session('checkout_rates_address');
        if ($ratesAddress !== null && ! hash_equals((string) $ratesAddress, $this->addressFingerprint($finalData))) {
            return redirect()->route('checkout.show')->withErrors([
                'shipping_service' => 'Alamat berubah. Hitung ulang ongkir sebelum membuat pesanan.',
            ])->withInput();
        }

        try {
            $this->cart->current(); // ensure guest cart token remains available
            $this->validateAvailability();
            $order = app(CheckoutService::class)->placeOrder($finalData);
        } catch (\DomainException $exception) {
            return redirect()->route('checkout.show')->withErrors(['checkout' => $exception->getMessage()])->withInput();
        }

        session()->forget(['checkout_token', 'checkout_rates', 'checkout_rates_address']);

        $selectedMethod = trim((string) ($finalData['payment_method'] ?? ''));
        if ($selectedMethod !== '') {
            try {
                app(PaymentService::class)->start($order, $selectedMethod);
            } catch (\DomainException|\RuntimeException $exception) {
                return redirect()->route('order.status', $order)->withErrors(['payment' => $exception->getMessage()]);
            }

            return redirect()->route('order.status', $order)->with('success', 'Pesanan '.$order->order_number.' dibuat. Selesaikan pembayaran sesuai instruksi di bawah.');
        }

        return redirect()->route('order.status', $order)->with('success', 'Pesanan '.$order->order_number.' dibuat. Pilih metode pembayaran.');
    }

    /**
     * Group active CMS manual payment methods into exactly 4 checkout cards:
     * QRIS, BCA, BNI, and BRI (which displays both official accounts on the payment page).
     *
     * @param  Collection<int, PaymentMethod>  $methods
     * @return list<array{code: string, key: string, title: string, description: string}>
     */
    private function buildCheckoutPaymentCards(Collection $methods): array
    {
        $cards = [];
        $qris = $methods->first(fn ($m) => $m->isQris());
        if ($qris) {
            $cards[] = [
                'code' => $qris->code,
                'key' => 'qris',
                'title' => 'QRIS',
                'description' => 'Scan QRIS resmi '.($qris->merchant_name ?: 'PLANET SHOES').($qris->nmid ? ' (NMID: '.$qris->nmid.')' : ''),
            ];
        }

        foreach (['BCA' => 'Transfer Bank BCA', 'BNI' => 'Transfer Bank BNI', 'BRI' => 'Transfer Bank BRI'] as $bank => $desc) {
            $matching = $methods->filter(fn ($m) => $m->isBankTransfer() && strtoupper((string) $m->bank_name) === $bank)->values();
            if ($matching->isEmpty()) {
                continue;
            }
            $first = $matching->first();
            $cards[] = [
                'code' => $first->code,
                'key' => strtolower($bank),
                'title' => $bank,
                'description' => $matching->count() > 1
                    ? $desc.' ('.$matching->count().' pilihan rekening resmi)'
                    : $desc.' a.n. '.($first->account_holder ?: 'Reno Satriyo Pambudi'),
            ];
        }

        return $cards;
    }

    private function validateAvailability(): void
    {
        app(CheckoutService::class)->validateCartStillAvailable();
    }

    /**
     * Resolve submitted region names against the database hierarchy
     * (province → regency → district → village). Returns null when any
     * level is missing or does not belong to its parent, so checkout data
     * can never be placed with invented region values.
     *
     * @return array{province: Province, regency: Regency, district: District, village?: Village}|null
     */
    private function resolveRegionChain(array $data): ?array
    {
        $province = Province::query()->where('name', trim((string) $data['province']))->first();
        if (! $province) {
            return null;
        }

        $regency = Regency::query()
            ->where('name', trim((string) $data['city']))
            ->where('province_id', $province->id)
            ->first();
        if (! $regency) {
            return null;
        }

        $district = District::query()
            ->where('name', trim((string) $data['district']))
            ->where('regency_id', $regency->id)
            ->first();
        if (! $district) {
            return null;
        }

        $chain = ['province' => $province, 'regency' => $regency, 'district' => $district];

        $villageName = trim((string) ($data['village'] ?? ''));
        if ($villageName !== '') {
            $village = Village::query()
                ->where('name', $villageName)
                ->where('district_id', $district->id)
                ->first();
            if (! $village) {
                return null;
            }
            $chain['village'] = $village;
        }

        return $chain;
    }

    private function addressFingerprint(array $data): string
    {
        $parts = [
            'province' => trim((string) ($data['province'] ?? '')),
            'city' => trim((string) ($data['city'] ?? '')),
            'district' => trim((string) ($data['district'] ?? '')),
            'address' => trim((string) ($data['address'] ?? '')),
            'postal_code' => trim((string) ($data['postal_code'] ?? '')),
        ];

        // Only include coordinates when they are actually provided and valid.
        if (isset($data['latitude']) && is_numeric($data['latitude'])) {
            $parts['latitude'] = round((float) $data['latitude'], 5);
        }
        if (isset($data['longitude']) && is_numeric($data['longitude'])) {
            $parts['longitude'] = round((float) $data['longitude'], 5);
        }

        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }
}
