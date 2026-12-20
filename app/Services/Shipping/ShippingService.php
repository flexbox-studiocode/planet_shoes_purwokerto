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
        $packages = $cart->items()->with('variant')->get()->map(fn ($item) => [
            'weight_grams' => (int) ($item->variant->weight_grams ?? config('shipping.default_item_weight_grams', 1000)) * $item->quantity,
            'quantity' => $item->quantity,
            'value' => (int) round((float) $item->variant->price),
        ])->all();

        $rates = app(InstantDeliveryProvider::class)->rates($address);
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

    private function cacheKey(Cart $cart): string
    {
        return 'shipping-rates:'.$cart->id;
    }
}
