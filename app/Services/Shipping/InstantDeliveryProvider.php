<?php

namespace App\Services\Shipping;

use App\Models\Branch;
use Illuminate\Support\Carbon;

/**
 * Internal Planet Shoes instant delivery (Purwokerto-only).
 *
 * Origin policy:
 *  - Always originates strictly from the active Purwokerto master branch row
 *    (`branches` table). Never uses Purbalingga origin, legacy env coordinates,
 *    browser coordinates, or fallback guesses.
 *  - Free shipping (Rp0) when Haversine distance <= configured radius (15 km
 *    inclusive), branch is active with instant enabled, and current Jakarta
 *    time falls within configured operational hours / cutoff (when configured).
 */
class InstantDeliveryProvider
{
    public const SERVICE = 'instant-planet-shoes';

    public const BRANCH_SLUG = 'purwokerto';

    public const DESCRIPTION = 'Layanan pengantaran internal gratis khusus wilayah Purwokerto.';

    public const DEFAULT_ETA = 'Estimasi 1–3 jam pada jam operasional toko';

    /**
     * @return list<array<string, mixed>>
     */
    public function rates(ShippingAddress $address, ?array $origin = null): array
    {
        $result = $this->evaluate($address, $origin);

        return $result['available'] ? [$result['rate']] : [];
    }

    /**
     * Evaluate Instant Planet Shoes availability and return full diagnostic
     * metadata (radius, distance, operational ETA, hours, cutoff, reason).
     *
     * @param  array<string, mixed>|null  $origin
     * @return array{
     *   available: bool,
     *   distance_km: ?float,
     *   max_radius_km: int,
     *   reason: string,
     *   description: string,
     *   eta: string,
     *   eta_source: string,
     *   operational_hours: ?string,
     *   cutoff_time: ?string,
     *   origin: ?string,
     *   rate: ?array<string, mixed>
     * }
     */
    public function evaluate(ShippingAddress $address, ?array $origin = null): array
    {
        $designated = $this->designatedBranch();
        $defaultRadius = (int) ($designated?->instant_delivery_radius_km ?: config('shipping.instant.radius_km', 15));
        $etaText = $this->etaText($designated);
        $hoursText = $this->operationalHoursLabel($designated);
        $cutoffText = $designated?->instant_cutoff_time ? $designated->instant_cutoff_time.' WIB' : null;

        $unavailable = fn (string $reason, ?float $distance = null, ?string $originName = null, ?int $radius = null, string $reasonCode = 'unavailable'): array => [
            'available' => false,
            'distance_km' => $distance !== null ? round($distance, 2) : null,
            'max_radius_km' => $radius ?? $defaultRadius,
            'reason' => $reason,
            'reason_code' => $reasonCode,
            'description' => self::DESCRIPTION,
            'eta' => $etaText,
            'eta_source' => 'internal_operational',
            'operational_hours' => $hoursText,
            'cutoff_time' => $cutoffText,
            'origin' => $originName,
            'rate' => null,
        ];

        // 1. Branch gate: if a cart/request origin was supplied, it MUST be the
        //    designated Purwokerto branch (never Purbalingga or anonymous origin).
        if ($origin !== null) {
            $slug = (string) ($origin['slug'] ?? '');
            if ($slug === '' || $slug !== $this->designatedSlug()) {
                return $unavailable(
                    'Instant Planet Shoes hanya tersedia untuk pesanan dari cabang '.($designated?->name ?? 'Planet Shoes Purwokerto').'.',
                    null,
                    isset($origin['name']) ? (string) $origin['name'] : null,
                    null,
                    'branch_mismatch',
                );
            }
        }

        // 2. Master Purwokerto branch must exist, be active, and have instant enabled.
        if (! $designated || ! $designated->is_active) {
            return $unavailable('Instant Planet Shoes belum aktif: cabang Purwokerto tidak aktif.', null, null, null, 'branch_inactive');
        }

        if (! $designated->instant_delivery_enabled) {
            return $unavailable(
                'Instant Planet Shoes sedang dinonaktifkan sementara oleh '.$designated->name.'.',
                null,
                $designated->name,
                null,
                'disabled',
            );
        }

        // 3. Authoritative origin coordinates come ONLY from the master Purwokerto row.
        $originLat = $designated->latitude;
        $originLng = $designated->longitude;
        if (! $this->validCoordinates($originLat, $originLng)) {
            return $unavailable('Instant Planet Shoes belum aktif: koordinat cabang belum terisi.', null, $designated->name, null, 'origin_missing');
        }

        $radiusKm = max(1, (int) ($designated->instant_delivery_radius_km ?: config('shipping.instant.radius_km', 15)));

        // 4. Operational hours / cutoff check (Asia/Jakarta).
        // Empty hours never grant unlimited 24/7 delivery.
        $hoursCheck = $this->checkOperationalWindow($designated);
        if ($hoursCheck !== null) {
            return $unavailable($hoursCheck['message'], null, $designated->name, $radiusKm, $hoursCheck['code']);
        }

        // 5. Destination coordinates must be valid.
        if (! $this->validCoordinates($address->latitude, $address->longitude)) {
            return $unavailable(
                'Instant Planet Shoes membutuhkan titik koordinat alamat tujuan. Gunakan GPS atau pilih lokasi di peta.',
                null,
                $designated->name,
                $radiusKm,
                'coords_missing',
            );
        }

        // 6. Haversine distance calculated strictly server-side (<= radius is inclusive).
        $distance = $this->distanceKm(
            (float) $originLat,
            (float) $originLng,
            (float) $address->latitude,
            (float) $address->longitude,
        );

        if ($distance > $radiusKm) {
            return $unavailable(
                sprintf(
                    'Di luar radius %d km dari %s (jarak %.1f km). Instant Planet Shoes tidak tersedia.',
                    $radiusKm,
                    $designated->name,
                    $distance,
                ),
                $distance,
                $designated->name,
                $radiusKm,
                'out_of_radius',
            );
        }

        $roundedDistance = round($distance, 2);

        return [
            'available' => true,
            'distance_km' => $roundedDistance,
            'max_radius_km' => $radiusKm,
            'reason' => sprintf(
                'Gratis ongkir · jarak %.1f km dari %s (maks. %d km).',
                $distance,
                $designated->name,
                $radiusKm,
            ),
            'reason_code' => 'available',
            'description' => self::DESCRIPTION,
            'eta' => $etaText,
            'eta_source' => 'internal_operational',
            'operational_hours' => $hoursText,
            'cutoff_time' => $cutoffText,
            'origin' => $designated->name,
            'rate' => [
                'provider' => 'planet-shoes-instant',
                'service' => self::SERVICE,
                'courier' => 'instant',
                'courier_code' => 'instant',
                'courier_name' => 'Instant Planet Shoes',
                'courier_service_code' => 'instant',
                'courier_service_name' => 'Instant Planet Shoes',
                'label' => 'Instant Planet Shoes (gratis, '.number_format($distance, 1, ',', '.').' km)',
                'service_description' => self::DESCRIPTION,
                'cost_cents' => 0,
                'etd' => $etaText,
                'eta_source' => 'internal_operational',
                'is_mock' => false,
                'distance_km' => $roundedDistance,
                'max_radius_km' => $radiusKm,
                'operational_hours' => $hoursText,
                'cutoff_time' => $cutoffText,
                'origin_branch_slug' => $designated->slug,
                'origin_latitude' => (float) $originLat,
                'origin_longitude' => (float) $originLng,
            ],
        ];
    }

    public function designatedBranch(): ?Branch
    {
        return Branch::query()
            ->where('slug', $this->designatedSlug())
            ->first();
    }

    private function designatedSlug(): string
    {
        return (string) config('shipping.instant.branch_slug', self::BRANCH_SLUG);
    }

    private function validCoordinates(mixed $lat, mixed $lng): bool
    {
        if ($lat === null || $lng === null || ! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        $fLat = (float) $lat;
        $fLng = (float) $lng;

        return $fLat >= -90.0 && $fLat <= 90.0 && $fLng >= -180.0 && $fLng <= 180.0;
    }

    private function etaText(?Branch $branch): string
    {
        $configured = trim((string) ($branch?->instant_eta_text ?? ''));

        return $configured !== '' ? $configured : self::DEFAULT_ETA;
    }

    private function operationalHoursLabel(?Branch $branch): ?string
    {
        if (! $branch?->instant_open_time || ! $branch?->instant_close_time) {
            return null;
        }

        return $branch->instant_open_time.' – '.$branch->instant_close_time.' WIB';
    }

    /**
     * @return array{code: string, message: string}|null
     */
    private function checkOperationalWindow(Branch $branch): ?array
    {
        $open = trim((string) ($branch->instant_open_time ?? ''));
        $close = trim((string) ($branch->instant_close_time ?? ''));
        $cutoff = trim((string) ($branch->instant_cutoff_time ?? ''));

        $validTime = fn (string $v): bool => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);

        if (! $validTime($open) || ! $validTime($close) || $open >= $close) {
            return [
                'code' => 'hours_unconfigured',
                'message' => 'Jam operasional Instant Planet Shoes belum dikonfigurasi dengan lengkap oleh admin cabang.',
            ];
        }

        $nowWib = Carbon::now('Asia/Jakarta')->format('H:i');

        if ($nowWib < $open) {
            return [
                'code' => 'before_open',
                'message' => sprintf('Instant Planet Shoes belum buka (jam operasional mulai %s WIB).', $open),
            ];
        }

        if ($validTime($cutoff) && $nowWib > $cutoff) {
            return [
                'code' => 'after_cutoff',
                'message' => sprintf('Melewati batas pemesanan Instant hari ini (cutoff %s WIB).', $cutoff),
            ];
        }

        if ($nowWib > $close) {
            return [
                'code' => 'after_close',
                'message' => sprintf('Instant Planet Shoes sudah tutup untuk hari ini (jam operasional sampai %s WIB).', $close),
            ];
        }

        return null;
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
