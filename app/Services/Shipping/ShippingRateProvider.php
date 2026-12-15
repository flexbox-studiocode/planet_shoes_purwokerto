<?php

namespace App\Services\Shipping;

interface ShippingRateProvider
{
    /**
     * @param  list<array{weight_grams: int, quantity: int}>  $packages
     * @return list<array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}>
     *
     * @throws ShippingUnavailableException
     */
    public function rates(ShippingAddress $address, array $packages): array;
}
