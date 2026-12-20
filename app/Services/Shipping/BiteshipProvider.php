<?php

namespace App\Services\Shipping;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class BiteshipProvider implements ShippingRateProvider
{
    public function rates(ShippingAddress $address, array $packages): array
    {
        $token = (string) config('shipping.biteship.api_key');
        $originLat = config('shipping.origin.latitude');
        $originLng = config('shipping.origin.longitude');
        if ($token === '' || $originLat === null || $originLng === null || $address->latitude === null || $address->longitude === null) {
            throw new ShippingUnavailableException('Biteship belum dikonfigurasi lengkap: API key dan koordinat asal/tujuan wajib.');
        }

        $items = array_map(fn (array $item) => [
            'name' => 'Planet Shoes',
            'category' => 'fashion',
            'value' => $item['value'] ?? 0,
            'weight' => $item['weight_grams'],
            'quantity' => $item['quantity'],
        ], $packages);

        $response = Http::withToken($token)->acceptJson()->timeout(20)->post(
            rtrim((string) config('shipping.biteship.base_url'), '/').'/v1/rates/couriers',
            [
                'origin_latitude' => (float) $originLat,
                'origin_longitude' => (float) $originLng,
                'destination_latitude' => (float) $address->latitude,
                'destination_longitude' => (float) $address->longitude,
                'couriers' => implode(',', config('shipping.biteship.couriers', [])),
                'items' => $items,
            ]
        );

        if ($response->failed()) {
            throw new ShippingUnavailableException('Provider ongkir gagal merespons.');
        }

        return array_map(fn (array $rate) => [
            'provider' => 'biteship',
            'service' => $rate['company'].':'.$rate['courier_service_code'],
            'label' => ($rate['courier_name'] ?? $rate['company']).' - '.($rate['courier_service_name'] ?? $rate['courier_service_code']),
            'cost_cents' => ((int) ($rate['price'] ?? 0)) * 100,
            'etd' => $rate['duration'] ?? null,
            'is_mock' => false,
        ], $response->json('pricing', []));
    }
}
