<?php

namespace App\Services\Shipping;

use App\Models\Cart;
use Illuminate\Support\Facades\Cache;

class ShippingService
{
    public function provider(): ShippingRateProvider
    {
        $name = config('shipping.provider');

        return match ($name) {
            'mock' => app(MockShippingProvider::class),
            'biteship' => app(BiteshipProvider::class),
            default => new class implements ShippingRateProvider
            {
                public function rates(ShippingAddress $address, array $packages): array
                {
                    throw new ShippingUnavailableException(
                        'Provider ongkir belum dikonfigurasi. Hubungi admin untuk mengaktifkan layanan pengiriman.'
                    );
                }
            },
        };
    }

    /**
     * @return list<array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}>
     */
    public function rates(ShippingAddress $address, Cart $cart): array
    {
        $packages = $this->packages($cart);

        $rates = [];

        // Instant Planet Shoes is an internal service. Its availability is
        // evaluated against the designated Purwokerto origin and never throws,
        // so a missing origin simply hides it.
        if ($this->instantEnabled()) {
            $rates = app(InstantDeliveryProvider::class)->rates($address);
        }

        try {
            $rates = array_merge($rates, $this->provider()->rates($address, $packages));
        } catch (ShippingUnavailableException $exception) {
            if ($rates === []) {
                throw $exception;
            }
        }

        Cache::put($this->cacheKey($cart), $rates, now()->addMinutes(30));

        return $rates;
    }

    /**
     * Return the instant delivery evaluation (distance + reason) so the
     * checkout can show why Instant Planet Shoes is or is not available.
     *
     * @return array{available: bool, distance_km: ?float, reason: string, origin: ?string, rate: ?array}|null
     */
    public function instantInfo(ShippingAddress $address): ?array
    {
        if (! $this->instantEnabled()) {
            return null;
        }

        return app(InstantDeliveryProvider::class)->evaluate($address);
    }

    /**
     * @return array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}|null
     */
    public function rateByService(Cart $cart, string $service): ?array
    {
        $rates = Cache::get($this->cacheKey($cart), []);

        foreach ($rates as $rate) {
            if ($rate['service'] === $service) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * @return list<array{name: string, weight_grams: int, quantity: int, value: int}>
     */
    private function packages(Cart $cart): array
    {
        return $cart->items()->with('variant')->get()->map(function ($item) {
            $weight = (int) ($item->variant->weight_grams ?? config('shipping.default_item_weight_grams', 1000));

            return [
                'name' => 'Planet Shoes',
                'description' => 'Sepatu',
                'weight_grams' => $weight * $item->quantity,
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

    private function cacheKey(Cart $cart): string
    {
        return 'shipping-rates:'.$cart->id;
    }
}