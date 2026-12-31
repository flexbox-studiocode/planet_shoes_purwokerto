<?php

namespace App\Services\Shipping;

use App\Models\Branch;
use App\Models\Cart;
use App\Services\Branch\BranchContext;
use App\Services\Cart\CartService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ShippingService
{
    private ?string $lastCarrierError = null;

    public function lastCarrierError(): ?string
    {
        return $this->lastCarrierError;
    }

    public function provider(): ShippingRateProvider
    {
        $name = config('shipping.provider');

        return match ($name) {
            'mock' => app(MockShippingProvider::class),
            'biteship' => app(BiteshipProvider::class),
            default => new class implements ShippingRateProvider
            {
                public function rates(ShippingAddress $address, array $packages, ?array $origin = null): array
                {
                    throw new ShippingUnavailableException(
                        'Provider ongkir belum dikonfigurasi. Hubungi admin untuk mengaktifkan layanan pengiriman.'
                    );
                }
            },
        };
    }

    /**
     * The origin a shipment from this cart must ship from: the branch that
     * owns the cart. Falls back to the configured default origin only when the
     * cart is not branch-scoped (legacy contexts).
     *
     * The returned array also carries the branch identity + instant-delivery
     * settings so InstantDeliveryProvider can enforce its branch gate without
     * a second query. An origin with no branch identity has instant disabled.
     *
     * @return array{name: string, phone: string, address: string, postal_code: string, latitude: ?float, longitude: ?float, slug: ?string, instant_delivery_enabled: bool, instant_delivery_radius_km: ?int}
     */
    public function originFor(Cart $cart): array
    {
        // A branch-scoped cart MUST ship strictly from its own owning branch —
        // never fall back to another branch or legacy global env coordinates.
        if ($cart->branch_id !== null) {
            $branch = Branch::query()->find($cart->branch_id);

            if (! $branch || ! $branch->is_active) {
                Log::error('Origin cabang cart tidak ditemukan atau nonaktif', [
                    'cart_id' => $cart->id,
                    'branch_id' => $cart->branch_id,
                ]);

                return [
                    'name' => 'Planet Shoes',
                    'phone' => '',
                    'address' => '',
                    'postal_code' => '',
                    'latitude' => null,
                    'longitude' => null,
                    'slug' => null,
                    'branch_scoped' => true,
                    'instant_delivery_enabled' => false,
                    'instant_delivery_radius_km' => null,
                    'instant_open_time' => null,
                    'instant_close_time' => null,
                    'instant_cutoff_time' => null,
                    'instant_eta_text' => null,
                    'instant_config_version' => 1,
                ];
            }
        } else {
            $branch = app(BranchContext::class)->current();
        }

        if ($branch) {
            $origin = $branch->shippingOrigin();
            $lat = $origin['latitude'] ?? null;
            $lng = $origin['longitude'] ?? null;
            if (! $this->isValidCoordinatePair($lat, $lng)) {
                Log::error('Koordinat asal cabang tidak valid atau kosong', [
                    'branch_id' => $branch->id,
                    'branch_slug' => $branch->slug,
                    'has_lat' => $lat !== null,
                    'has_lng' => $lng !== null,
                ]);
                $origin['latitude'] = null;
                $origin['longitude'] = null;
            }
            $origin['slug'] = $branch->slug;
            $origin['branch_scoped'] = true;
            $origin['instant_delivery_enabled'] = (bool) $branch->instant_delivery_enabled;
            $origin['instant_delivery_radius_km'] = (int) ($branch->instant_delivery_radius_km ?: config('shipping.instant.radius_km', 15));
            $origin['instant_open_time'] = $branch->instant_open_time;
            $origin['instant_close_time'] = $branch->instant_close_time;
            $origin['instant_cutoff_time'] = $branch->instant_cutoff_time;
            $origin['instant_eta_text'] = $branch->instant_eta_text;
            $origin['instant_config_version'] = (int) ($branch->instant_config_version ?: 1);

            return $origin;
        }

        // Legacy fallback ONLY when the application has no branches table rows at all.
        $fallback = (array) config('shipping.origin', []);
        $fallbackLat = $fallback['latitude'] ?? null;
        $fallbackLng = $fallback['longitude'] ?? null;
        if (! $this->isValidCoordinatePair($fallbackLat, $fallbackLng)) {
            $fallbackLat = null;
            $fallbackLng = null;
        }

        return [
            'name' => $fallback['name'] ?? 'Planet Shoes',
            'phone' => $fallback['phone'] ?? '',
            'address' => $fallback['address'] ?? '',
            'postal_code' => $fallback['postal_code'] ?? '',
            'latitude' => $fallbackLat !== null ? (float) $fallbackLat : null,
            'longitude' => $fallbackLng !== null ? (float) $fallbackLng : null,
            'slug' => null,
            'branch_scoped' => false,
            'instant_delivery_enabled' => false,
            'instant_delivery_radius_km' => null,
            'instant_open_time' => null,
            'instant_close_time' => null,
            'instant_cutoff_time' => null,
            'instant_eta_text' => null,
            'instant_config_version' => 1,
        ];
    }

    private function isValidCoordinatePair(mixed $lat, mixed $lng): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        $fLat = (float) $lat;
        $fLng = (float) $lng;

        return $fLat >= -90.0 && $fLat <= 90.0
            && $fLng >= -180.0 && $fLng <= 180.0
            && ! ($fLat === 0.0 && $fLng === 0.0);
    }

    /**
     * @return list<array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}>
     */
    public function rates(ShippingAddress $address, Cart $cart): array
    {
        $packages = $this->packages($cart);
        $origin = $this->originFor($cart);

        $rates = [];

        // Instant Planet Shoes is an internal service. Its availability is
        // evaluated against the cart branch's origin and never throws, so a
        // missing origin simply hides it.
        if ($this->instantEnabled()) {
            try {
                $instantRates = app(InstantDeliveryProvider::class)->rates($address, $origin);
                $rates = array_merge($rates, $instantRates);
            } catch (\Throwable) {
                // Instant delivery is additive; a failure here must never block
                // the carrier API rates.
            }
        }

        $this->lastCarrierError = null;

        try {
            $apiRates = $this->provider()->rates($address, $packages, $origin);

            $rates = array_merge($rates, $apiRates);
        } catch (ShippingUnavailableException $exception) {
            $this->lastCarrierError = $exception->getMessage();

            if ($rates === []) {
                throw $exception;
            }
        }

        // Deduplicate by service code so the frontend can't pick two rates for the same service.
        $seen = [];
        $deduped = [];
        foreach ($rates as $rate) {
            $svc = $rate['service'] ?? '';
            if (! isset($seen[$svc])) {
                $seen[$svc] = true;
                $deduped[] = $rate;
            }
        }

        Cache::put($this->cacheKey($cart, $origin, $address), [
            'address' => $this->addressFingerprint($address),
            'cart' => $this->cartFingerprint($cart),
            'rates' => $deduped,
        ], now()->addMinutes(30));

        return $deduped;
    }

    /**
     * Recompute the address fingerprint for a destination so a cached rate is
     * only ever reused for the exact same address.
     */
    public function addressFingerprint(ShippingAddress $address): string
    {
        return hash('sha256', json_encode([
            'province' => trim($address->province),
            'city' => trim($address->city),
            'district' => trim($address->district),
            'address' => trim((string) $address->address),
            'postal_code' => trim((string) $address->postalCode),
            'latitude' => $address->latitude !== null ? round($address->latitude, 5) : null,
            'longitude' => $address->longitude !== null ? round($address->longitude, 5) : null,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Cart fingerprint: item variants, quantities, and unit weights. Any
     * cart/weight change invalidates the cached rate set.
     */
    public function cartFingerprint(Cart $cart): string
    {
        $ids = app(CartService::class)->selectedItemIds($cart);
        $defaultWeight = (int) config('shipping.default_item_weight_grams', 1000);
        $rows = $cart->items()->with('variant:id,weight_grams')->whereIn('id', $ids)->orderBy('id')->get()
            ->map(fn ($item) => $item->product_variant_id.':'.$item->quantity.':'.((int) ($item->variant?->weight_grams ?? $defaultWeight)))
            ->implode(',');

        return hash('sha256', (string) $rows);
    }

    /**
     * Return the instant delivery evaluation (distance + reason) so the
     * checkout can show why Instant Planet Shoes is or is not available.
     *
     * @return array{available: bool, distance_km: ?float, reason: string, origin: ?string, rate: ?array}|null
     */
    public function instantInfo(ShippingAddress $address, ?Cart $cart = null): ?array
    {
        if (! $this->instantEnabled()) {
            return null;
        }

        $origin = $cart ? $this->originFor($cart) : null;

        return app(InstantDeliveryProvider::class)->evaluate($address, $origin);
    }

    /**
     * Whether Instant Planet Shoes is enabled for this cart's branch. The env
     * flag must be on AND the branch must be the designated instant branch
     * with its own flag on.
     */
    public function instantAvailableFor(Cart $cart): bool
    {
        if (! $this->instantEnabled()) {
            return false;
        }

        $origin = $this->originFor($cart);

        return ($origin['slug'] ?? null) === (string) config('shipping.instant.branch_slug', InstantDeliveryProvider::BRANCH_SLUG)
            && (bool) ($origin['instant_delivery_enabled'] ?? false);
    }

    /**
     * @return array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}|null
     */
    public function rateByService(Cart $cart, string $service, ?ShippingAddress $address = null): ?array
    {
        $origin = $this->originFor($cart);
        $entry = Cache::get($this->cacheKey($cart, $origin, $address));

        // Legacy fallback key without destination coordinates when called without $address
        if (! is_array($entry) && $address !== null) {
            $entry = Cache::get($this->cacheKey($cart, $origin, null));
        }

        if (! is_array($entry) || ! isset($entry['rates']) || ! is_array($entry['rates'])) {
            return null;
        }

        // Reject a cached rate set whose cart items/weights changed since it was fetched.
        if (($entry['cart'] ?? null) !== $this->cartFingerprint($cart)) {
            return null;
        }

        // Reject a cached rate set bound to a different destination address.
        if ($address !== null && ($entry['address'] ?? null) !== $this->addressFingerprint($address)) {
            return null;
        }

        foreach ($entry['rates'] as $rate) {
            if (($rate['service'] ?? null) === $service) {
                // Backend guard: Instant Planet Shoes is ALWAYS re-verified live
                // against Purwokerto origin, radius, and operational window so a
                // tampered/stale cache can never authorize PBG or out-of-radius orders.
                if ($service === InstantDeliveryProvider::SERVICE) {
                    if (! $this->instantEnabled() || $address === null) {
                        return null;
                    }
                    $live = app(InstantDeliveryProvider::class)->evaluate($address, $origin);
                    if (! $live['available'] || ! is_array($live['rate'])) {
                        return null;
                    }

                    return array_merge($rate, $live['rate'], ['cost_cents' => 0]);
                }

                return $rate;
            }
        }

        return null;
    }

    /**
     * Per-item packages: Biteship multiplies `weight` by `quantity`, so
     * `weight_grams` is the unit weight (not pre-multiplied).
     *
     * @return list<array{name: string, weight_grams: int, quantity: int, value: int}>
     */
    private function packages(Cart $cart): array
    {
        $ids = app(CartService::class)->selectedItemIds($cart);
        $items = $cart->items()->with('variant')->get();
        if ($ids !== [] && count($ids) !== count($items)) {
            $items = $items->whereIn('id', $ids)->values();
        }

        return $items->map(function ($item) {
            $weight = (int) ($item->variant->weight_grams ?? config('shipping.default_item_weight_grams', 1000));

            return [
                'name' => 'Planet Shoes',
                'description' => 'Sepatu',
                'weight_grams' => $weight,
                'quantity' => $item->quantity,
                'value' => (int) round((float) $item->variant->price),
            ];
        })->all();
    }

    private function instantEnabled(): bool
    {
        // Enabled only when the flag is on AND the origin is configured (branch
        // coordinates or config fallback). evaluate() further enforces that.
        return (bool) config('shipping.instant.enabled', false);
    }

    private function cacheKey(Cart $cart, ?array $origin = null, ?ShippingAddress $address = null): string
    {
        // Bind rate cache strictly to cart, branch, origin, radius, instant
        // operational config version, cart items/weights, and destination coords.
        $origin ??= $this->originFor($cart);

        return 'shipping-rates:'.$cart->id.':'.($cart->branch_id ?? 'global').':'.hash('sha256', json_encode([
            'branch_slug' => $origin['slug'] ?? null,
            'lat' => $origin['latitude'] ?? null,
            'lng' => $origin['longitude'] ?? null,
            'radius' => $origin['instant_delivery_radius_km'] ?? config('shipping.instant.radius_km', 15),
            'enabled' => $origin['instant_delivery_enabled'] ?? false,
            'config_version' => $origin['instant_config_version'] ?? 1,
            'open' => $origin['instant_open_time'] ?? null,
            'close' => $origin['instant_close_time'] ?? null,
            'cutoff' => $origin['instant_cutoff_time'] ?? null,
            'eta' => $origin['instant_eta_text'] ?? null,
            'cart' => $this->cartFingerprint($cart),
            'address' => $address ? $this->addressFingerprint($address) : null,
            'dest_lat' => $address?->latitude !== null ? round((float) $address->latitude, 5) : null,
            'dest_lng' => $address?->longitude !== null ? round((float) $address->longitude, 5) : null,
            'couriers' => config('shipping.biteship.couriers', []),
        ]));
    }
}
