<?php

namespace App\Services\Shipping;

use App\Models\Branch;

/**
 * Internal Planet Shoes instant delivery.
 *
 * Origin is the designated Purwokerto branch (slug from config), whose
 * coordinates must be verified and stored in the database. There is NO
 * config-coordinate fallback: if the branch row has no usable coordinates
 * the service stays disabled rather than guessing an origin.
 *
 * Branch gate: a cart origin is honoured only when it belongs to the
 * designated branch AND that branch has instant delivery enabled. Any other
 * branch (e.g. Purbalingga) — or a branch with the flag off — means Instant
 * is unavailable for that cart, even when coordinates exist. The same gate
 * protects order placement indirectly: an instant rate can only enter the
 * cached rate set after passing it, so CheckoutService::rateByService()
 * returns null (and the order is rejected) for a non-Purwokerto cart.
 *
 * Delivery is free inside the configured radius (default 15 km) measured
 * with Haversine.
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
     * @param  array{name?: string, slug?: ?string, latitude?: ?float, longitude?: ?float, instant_delivery_enabled?: bool, instant_delivery_radius_km?: ?int, radius_km?: ?int}|null  $origin
     *                                                                                                                                                                                      The branch origin for this cart (ShippingService::originFor). When null the designated
     *                                                                                                                                                                                      Purwokerto branch row is used (direct/legacy evaluation without a cart).
     * @return array{available: bool, distance_km: ?float, reason: string, origin: ?string, rate: ?array}
     */
    public function evaluate(ShippingAddress $address, ?array $origin = null): array
    {
        // Branch gate: a supplied origin must be the designated branch with
        // the per-branch instant flag on. Purbalingga carts (or a branch with
        // instant disabled) never get an instant rate.
        if ($origin !== null && ! $this->originAllowsInstant($origin)) {
            return [
                'available' => false,
                'distance_km' => null,
                'reason' => 'Instant Planet Shoes hanya tersedia untuk pesanan dari cabang '
                    .$this->designatedBranchName().'.',
                'origin' => isset($origin['name']) ? (string) $origin['name'] : null,
                'rate' => null,
            ];
        }

        $resolved = $this->resolveOrigin($origin);

        if ($resolved === null) {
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
                'origin' => $resolved['name'],
                'rate' => null,
            ];
        }

        $distance = $this->distanceKm(
            $resolved['latitude'],
            $resolved['longitude'],
            (float) $address->latitude,
            (float) $address->longitude,
        );

        if ($distance > $resolved['radius_km']) {
            return [
                'available' => false,
                'distance_km' => $distance,
                'reason' => sprintf(
                    'Di luar radius %d km dari %s (jarak %.1f km). Instant Planet Shoes tidak tersedia.',
                    $resolved['radius_km'],
                    $resolved['name'],
                    $distance,
                ),
                'origin' => $resolved['name'],
                'rate' => null,
            ];
        }

        return [
            'available' => true,
            'distance_km' => $distance,
            'reason' => sprintf(
                'Gratis ongkir, jarak %.1f km dari %s.',
                $distance,
                $resolved['name'],
            ),
            'origin' => $resolved['name'],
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
     * True when the supplied cart origin belongs to the designated branch and
     * that branch has instant delivery enabled.
     *
     * @param  array{name?: string, slug?: ?string, instant_delivery_enabled?: bool}  $origin
     */
    private function originAllowsInstant(array $origin): bool
    {
        $slug = (string) ($origin['slug'] ?? '');

        // An origin without branch identity (legacy config fallback) is
        // rejected: instant never ships from an unverified origin.
        if ($slug === '' || $slug !== $this->designatedSlug()) {
            return false;
        }

        return (bool) ($origin['instant_delivery_enabled'] ?? false);
    }

    /**
     * Resolve the origin used for the Haversine check.
     *
     * A supplied origin has already passed the branch gate; it is used only
     * when it carries usable coordinates. When none is supplied we fall back
     * to the designated Purwokerto branch row (never config coordinates).
     *
     * @param  array{name?: string, slug?: ?string, latitude?: ?float, longitude?: ?float, instant_delivery_radius_km?: ?int, radius_km?: ?int}|null  $origin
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
                    'radius_km' => (int) ($origin['instant_delivery_radius_km'] ?? $origin['radius_km'] ?? config('shipping.instant.radius_km', 15)),
                ];
            }

            return null;
        }

        return $this->origin();
    }

    /**
     * Resolve the designated branch origin and its radius from the branch row
     * (verified admin data). Returns null when the branch is missing,
     * inactive, has instant disabled or has no coordinates, so instant
     * delivery stays disabled rather than guessed.
     *
     * @return array{name: string, latitude: float, longitude: float, radius_km: int}|null
     */
    private function origin(): ?array
    {
        $branch = Branch::query()
            ->where('slug', $this->designatedSlug())
            ->where('is_active', true)
            ->first();

        if (! $branch || ! $branch->instant_delivery_enabled || $branch->latitude === null || $branch->longitude === null) {
            return null;
        }

        return [
            'name' => $branch->name,
            'latitude' => (float) $branch->latitude,
            'longitude' => (float) $branch->longitude,
            'radius_km' => (int) ($branch->instant_delivery_radius_km ?: config('shipping.instant.radius_km', 15)),
        ];
    }

    private function designatedSlug(): string
    {
        return (string) config('shipping.instant.branch_slug', self::BRANCH_SLUG);
    }

    private function designatedBranchName(): string
    {
        $branch = Branch::query()->where('slug', $this->designatedSlug())->first();

        return $branch?->name ?? 'Planet Shoes Purwokerto';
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
