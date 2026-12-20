<?php

namespace App\Services\Shipping;

use App\Models\Branch;

/**
 * Internal Planet Shoes instant delivery. Free within the configured radius
 * around a branch that has coordinates and instant delivery enabled.
 */
class InstantDeliveryProvider
{
    public const SERVICE = 'instant-planet-shoes';

    /**
     * @return list<array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}>
     */
    public function rates(ShippingAddress $address): array
    {
        if ($address->latitude === null || $address->longitude === null) {
            return [];
        }

        $branches = Branch::query()
            ->where('is_active', true)
            ->where('instant_delivery_enabled', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get();

        foreach ($branches as $branch) {
            $distance = $this->distanceKm(
                (float) $branch->latitude,
                (float) $branch->longitude,
                (float) $address->latitude,
                (float) $address->longitude,
            );

            if ($distance <= (int) $branch->instant_delivery_radius_km) {
                return [[
                    'provider' => 'planet-shoes-instant',
                    'service' => self::SERVICE,
                    'label' => 'Instant Planet Shoes - '.$branch->name.' (gratis, '.number_format($distance, 1, ',', '.').' km)',
                    'cost_cents' => 0,
                    'etd' => 'Hari ini (kurir internal Planet Shoes)',
                    'is_mock' => false,
                ]];
            }
        }

        return [];
    }

    public function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
