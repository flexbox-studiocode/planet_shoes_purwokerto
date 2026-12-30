<?php

namespace App\Services\Shipping;

use App\Models\Branch;

/**
 * Internal Planet Shoes instant delivery.
 *
 * Origin is the designated Purwokerto branch (slug from config), whose
 * coordinates must be verified and stored in the database. A config fallback
 * lets ops pin an origin without editing the branch row. If no origin
 * coordinate exists the service is disabled rather than guessed. Delivery is
 * free inside the configured radius (default 15 km) measured with Haversine.
 */
class InstantDeliveryProvider
{
    public const SERVICE = 'instant-planet-shoes';

    public const BRANCH_SLUG = 'purwokerto';

    /**
     * @return list<array{provider: string, service: string, label: string, cost_cents: int, etd: ?string, is_mock: bool}>
     */
    public function rates(ShippingAddress $address, ?array $origin = null): array
    {
        $result = $this->evaluate($address, $origin);

        return $result['available'] ? [$result['rate']] : [];
    }

    /**
     * Evaluate availability for a destination and return a human-readable reason
     * plus the distance so the checkout can explain the outcome instead of
     * silently hiding the service.
     *
     * @param  array{name?: string, latitude?: ?float, longitude?: ?float, radius_km?: ?int}|null  $origin
     *                                                                                                      The branch origin for this cart. When null the designated
     *                                                                                                      Purwokerto branch (or config) is used (legacy behaviour).
     * @return array{available: bool, distance_km: ?float, reason: string, origin: ?string, rate: ?array}
     */
    public function evaluate(ShippingAddress $address, ?array $origin = null): array
    {
        $origin = $this->resolveOrigin($origin);

        if ($origin === null) {
            return [
                'available' => false,
                'distance_km' => null,
                'reason' => 'Instant Planet Shoes belum aktif: koordinat cabang belum terisi.',
                'origin' => null,
                'rate' => null,
            ];
        }

        if ($address->latitude === null || $address->longitude === null) {
            return [
                'available' => false,
                'distance_km' => null,
                'reason' => 'Instant Planet Shoes membutuhkan titik koordinat alamat tujuan.',
                'origin' => $origin['name'],
                'rate' => null,
            ];
        }

        $distance = $this->distanceKm(
            $origin['latitude'],
            $origin['longitude'],
            (float) $address->latitude,
            (float) $address->longitude,
        );

        if ($distance > $origin['radius_km']) {
            return [
                'available' => false,
                'distance_km' => $distance,
                'reason' => sprintf(
                    'Di luar radius %d km dari %s (jarak %.1f km). Instant Planet Shoes tidak tersedia.',
                    $origin['radius_km'],
                    $origin['name'],
                    $distance,
                ),
                'origin' => $origin['name'],
                'rate' => null,
            ];
        }

        return [
            'available' => true,
            'distance_km' => $distance,
            'reason' => sprintf(
                'Gratis ongkir, jarak %.1f km dari %s.',
                $distance,
                $origin['name'],
            ),
            'origin' => $origin['name'],
            'rate' => [
                'provider' => 'planet-shoes-instant',
                'service' => self::SERVICE,
                'courier' => 'instant',
                'courier_code' => 'instant',
                'courier_name' => 'Planet Shoes',
                'courier_service_code' => 'instant',
                'courier_service_name' => 'Instant Planet Shoes',
                'label' => 'Instant Planet Shoes (gratis, '.number_format($distance, 1, ',', '.').' km)',
                'cost_cents' => 0,
                'etd' => 'Kurir internal Planet Shoes',
                'is_mock' => false,
                'distance_km' => round($distance, 2),
            ],
        ];
    }

    /**
     * Resolve the origin used for the Haversine check.
     *
     * When a branch origin is supplied (the cart's branch), it is honoured only
     * if that branch has instant delivery enabled and usable coordinates. When
     * none is supplied we fall back to the designated Purwokerto branch/config.
     *
     * @param  array{name?: string, latitude?: ?float, longitude?: ?float, radius_km?: ?int}|null  $origin
     * @return array{name: string, latitude: float, longitude: float, radius_km: int}|null
     */
    private function resolveOrigin(?array $origin): ?array
    {
        if ($origin !== null) {
            $lat = $origin['latitude'] ?? null;
            $lng = $origin['longitude'] ?? null;

            if ($lat !== null && $lng !== null) {
                return [
                    'name' => (string) ($origin['name'] ?? 'Planet Shoes'),
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lng,
                    'radius_km' => (int) ($origin['radius_km'] ?? config('shipping.instant.radius_km', 15)),
                ];
            }
        }

        return $this->origin();
    }

    /**
     * Resolve the single designated origin and its radius. Prefers the branch
     * row (verified admin data); falls back to config coordinates so ops can
     * pin an origin without a verified branch row. Returns null when neither
     * has usable coordinates so instant delivery stays disabled.
     *
     * @return array{name: string, latitude: float, longitude: float, radius_km: int}|null
     */
    private function origin(): ?array
    {
        $slug = (string) config('shipping.instant.branch_slug', self::BRANCH_SLUG);
        $radius = (int) config('shipping.instant.radius_km', 15);

        $branch = Branch::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if ($branch && $branch->instant_delivery_enabled && $branch->latitude !== null && $branch->longitude !== null) {
            return [
                'name' => $branch->name,
                'latitude' => (float) $branch->latitude,
                'longitude' => (float) $branch->longitude,
                'radius_km' => (int) ($branch->instant_delivery_radius_km ?: $radius),
            ];
        }

        $latitude = config('shipping.origin.latitude');
        $longitude = config('shipping.origin.longitude');

        if ($latitude === null || $longitude === null) {
            return null;
        }

        return [
            'name' => $branch?->name ?? 'Planet Shoes Purwokerto',
            'latitude' => (float) $latitude,
            'longitude' => (float) $longitude,
            'radius_km' => $radius,
        ];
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
