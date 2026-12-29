<?php

namespace App\Services\Shipping;

/**
 * Development/testing only. Rates are explicitly marked as mock and never presented
 * as courier rates. Real provider integration is BLOCKED on client credentials.
 */
class MockShippingProvider implements ShippingRateProvider
{
    public function rates(ShippingAddress $address, array $packages, ?array $origin = null): array
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new ShippingUnavailableException('Mock shipping provider hanya tersedia di local/testing.');
        }

        $weight = array_sum(array_column($packages, 'weight_grams'));

        return [
            [
                'provider' => 'mock',
                'service' => 'mock-reg',
                'label' => 'MOCK Reguler (bukan tarif kurir nyata)',
                'cost_cents' => 1500000 + max(0, $weight - 1000) * 200,
                'etd' => '2-4 hari (mock)',
                'is_mock' => true,
            ],
            [
                'provider' => 'mock',
                'service' => 'mock-yes',
                'label' => 'MOCK Yes (bukan tarif kurir nyata)',
                'cost_cents' => 2500000 + max(0, $weight - 1000) * 300,
                'etd' => '1-2 hari (mock)',
                'is_mock' => true,
            ],
        ];
    }
}
