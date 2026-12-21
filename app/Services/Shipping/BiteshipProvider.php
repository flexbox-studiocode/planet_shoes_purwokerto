<?php

namespace App\Services\Shipping;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Biteship rate provider.
 *
 * Calls POST /v1/rates/couriers with the configured courier codes and maps the
 * returned pricing entries into storefront rates. Nothing is fabricated: if the
 * API is unavailable, times out, or returns an error, we throw
 * ShippingUnavailableException and let the caller fall back to other providers.
 *
 * Biteship's pricing entry uses `courier_code`/`courier_service_code` (not the
 * legacy `company` field). We accept either to stay compatible with older
 * responses.
 */
class BiteshipProvider implements ShippingRateProvider
{
    public function rates(ShippingAddress $address, array $packages): array
    {
        $token = (string) config('shipping.biteship.api_key');
        $originLat = config('shipping.origin.latitude');
        $originLng = config('shipping.origin.longitude');

        if ($token === '' || $originLat === null || $originLng === null) {
            throw new ShippingUnavailableException('Biteship belum dikonfigurasi lengkap: API key dan koordinat asal wajib.');
        }

        if ($address->latitude === null || $address->longitude === null) {
            throw new ShippingUnavailableException('Biteship membutuhkan koordinat alamat tujuan.');
        }

        $couriers = array_values(array_filter((array) config('shipping.biteship.couriers', [])));

        if ($couriers === []) {
            throw new ShippingUnavailableException('Daftar kurir Biteship kosong. Isi BITESHIP_COURIERS.');
        }

        $items = array_map(fn (array $item) => [
            'name' => $item['name'] ?? 'Planet Shoes',
            'description' => $item['description'] ?? 'Sepatu',
            'category' => 'fashion',
            'value' => (int) ($item['value'] ?? 0),
            'weight' => (int) $item['weight_grams'],
            'quantity' => (int) $item['quantity'],
        ], $packages);

        $timeout = (int) config('shipping.biteship.timeout_seconds', 15);

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout($timeout)
                ->post(
                    rtrim((string) config('shipping.biteship.base_url'), '/').'/v1/rates/couriers',
                    [
                        'origin_latitude' => (float) $originLat,
                        'origin_longitude' => (float) $originLng,
                        'destination_latitude' => (float) $address->latitude,
                        'destination_longitude' => (float) $address->longitude,
                        'couriers' => implode(',', $couriers),
                        'items' => $items,
                    ]
                );
        } catch (ConnectionException $exception) {
            Log::warning('Biteship timeout/koneksi gagal', ['message' => $exception->getMessage()]);

            throw new ShippingUnavailableException('Layanan cek ongkir sedang tidak dapat dihubungi. Coba lagi beberapa saat.');
        }

        if ($response->failed()) {
            Log::warning('Biteship mengembalikan error', [
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);

            throw new ShippingUnavailableException('Provider ongkir gagal merespons (HTTP '.$response->status().').');
        }

        $pricing = $response->json('pricing', []);

        if (! is_array($pricing)) {
            throw new ShippingUnavailableException('Respons provider ongkir tidak valid.');
        }

        $rates = [];
        $labels = (array) config('shipping.biteship.courier_labels', []);

        foreach ($pricing as $rate) {
            $courierCode = (string) ($rate['courier_code'] ?? $rate['company'] ?? '');
            $serviceCode = (string) ($rate['courier_service_code'] ?? $rate['type'] ?? '');
            $price = (int) ($rate['price'] ?? 0);

            // Skip entries without a usable courier/service/price rather than
            // showing a fake "Rp0" option.
            if ($courierCode === '' || $serviceCode === '' || $price <= 0) {
                continue;
            }

            $courierName = $rate['courier_name'] ?? $labels[$courierCode] ?? ucfirst($courierCode);
            $serviceName = $rate['courier_service_name'] ?? $serviceCode;
            $duration = $rate['duration'] ?? $rate['shipment_duration_range'] ?? null;

            $rates[] = [
                'provider' => 'biteship',
                'courier' => $courierCode,
                'service' => $courierCode.':'.$serviceCode,
                'label' => $courierName.' - '.$serviceName,
                'cost_cents' => $price * 100,
                'etd' => $duration ? $this->formatDuration($duration) : null,
                'is_mock' => false,
            ];
        }

        return $rates;
    }

    /**
     * Biteship returns durations as "2 - 3 days" (or a plain number). Convert to
     * a short Indonesian-friendly label while preserving the range.
     */
    private function formatDuration(string|int|float $duration): string
    {
        $text = trim((string) $duration);

        if (preg_match('/(\d+)\s*-\s*(\d+)/', $text, $matches)) {
            return $matches[1].'–'.$matches[2].' hari';
        }

        if (preg_match('/(\d+)/', $text, $matches)) {
            return $matches[1].' hari';
        }

        return $text;
    }
}