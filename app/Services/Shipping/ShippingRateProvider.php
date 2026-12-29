<?php

namespace App\Services\Shipping;

interface ShippingRateProvider
{
    /**
     * @param  list<array{weight_grams: int, quantity: int}>  $packages
     * @param  array{name?: string, phone?: string, address?: string, postal_code?: string, latitude?: ?float, longitude?: ?float}|null  $origin
     *                                                                                                                                            The branch origin. When null the provider falls back to the
     *                                                                                                                                            configured default origin (legacy behaviour).
     * @return list<array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}>
     *
     * @throws ShippingUnavailableException
     */
    public function rates(ShippingAddress $address, array $packages, ?array $origin = null): array;
}
