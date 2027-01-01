<?php

namespace App\Services\Shipping\RateMapper;

use App\Support\Money;

/**
 * Adapter for Biteship Rates API response -> display-ready courier/service groups.
 *
 * Keeps courier identity, service identity, tariff, service info and visual
 * identity separate. All codes are read from the API response (not guessed):
 * the catalogue only *decorates* a known (courier_code, service_code) pair
 * with a description and icon key. Anything not in the catalogue keeps the
 * API's own courier_service_name / description.
 *
 * We never fabricate a tariff or show MOCK entries.
 */
final class ServiceCatalogue
{
    /**
     * Curated display info keyed by "courier_code:service_code".
     * Descriptions follow the requirement wording and are only attached
     * when the API actually returned that service for the route.
     * `icon` is a service badge key (not a claim of official logo).
     */
    public const SERVICES = [
        // Grab
        'grab:instant' => ['name' => 'Instant',     'description' => 'Pengiriman cepat untuk area yang dijangkau layanan Grab.',                'icon' => 'grab-instant'],
        'grab:same_day' => ['name' => 'Same Day',    'description' => 'Pengiriman pada hari yang sama sesuai ketersediaan dan jadwal operasional.', 'icon' => 'grab-same-day'],
        'grab:instant_car' => ['name' => 'Instant Car', 'description' => 'Pengiriman menggunakan kendaraan mobil sesuai cakupan layanan.',          'icon' => 'grab-instant-car'],

        // J&T
        'jnt:ez' => ['name' => 'EZ',  'description' => 'Layanan pengiriman reguler.',                                     'icon' => 'jnt-ez'],
        'jnt:jnd' => ['name' => 'JND', 'description' => 'Layanan pengiriman Next Day jika tersedia pada rute yang dipilih.', 'icon' => 'jnt-jnd'],

        // JNE
        'jne:reg' => ['name' => 'REG', 'description' => 'Layanan reguler.',                                       'icon' => 'jne-reg'],
        'jne:yes' => ['name' => 'YES', 'description' => 'Layanan cepat dengan ketentuan cakupan JNE.',            'icon' => 'jne-yes'],
        'jne:oke' => ['name' => 'OKE', 'description' => 'Layanan ekonomis.',                                      'icon' => 'jne-oke'],
        'jne:jtr' => ['name' => 'JTR', 'description' => 'Layanan kargo dengan ketentuan berat dan dimensi.',      'icon' => 'jne-jtr'],

        // GoSend (Biteship code `gojek`) — not part of the checkout grouping yet
        // but kept so a GoSend rate is never left with an empty description.
        'gojek:instant' => ['name' => 'Instant',  'description' => 'Pengiriman cepat dalam kota lewat kurir GoSend.',        'icon' => 'gojek-instant'],
        'gojek:same_day' => ['name' => 'Same Day', 'description' => 'Pengiriman pada hari yang sama sesuai jadwal kurir.',     'icon' => 'gojek-same-day'],

        // POS Indonesia
        'pos:reg' => ['name' => 'Reguler',   'description' => 'Layanan pos reguler ke seluruh Indonesia.',                    'icon' => 'pos-reg'],
        'pos:nextday' => ['name' => 'Next Day',  'description' => 'Pengiriman pos hari berikutnya jika tersedia pada rute.',      'icon' => 'pos-nextday'],
        'pos:sameday' => ['name' => 'Same Day',  'description' => 'Pengiriman pos di hari yang sama untuk area tertentu.',         'icon' => 'pos-sameday'],
        'pos:cargo' => ['name' => 'Cargo',     'description' => 'Layanan kargo pos untuk paket besar dengan ketentuan berat.',  'icon' => 'pos-cargo'],

        // J&T Cargo (distinct courier code `jntcargo`, never merged with J&T Express `jnt`)
        'jntcargo:ft' => [
            'name' => 'Kargo Standar',
            'description' => 'Layanan kargo J&T Cargo untuk paket berat dan bervolume besar.',
            'note' => 'Berlaku ketentuan berat dan dimensi J&T Cargo. Tarif dari Biteship sudah termasuk asuransi wajib.',
            'icon' => 'jntcargo-ft',
        ],
    ];

    /**
     * Requested services per courier (what checkout should present).
     * Any extra service returned by the API is kept but marked
     * `is_requested = false` so the UI can decide not to show it.
     */
    public const REQUESTED = [
        'grab' => ['instant', 'same_day', 'instant_car'],
        'jnt' => ['ez', 'jnd'],
        'jne' => ['reg', 'yes', 'oke', 'jtr'],
        'jntcargo' => ['ft'],
    ];

    /** Courier display identity. Keys are Biteship courier codes. */
    public const COURIERS = [
        'grab' => ['code' => 'grab',     'name' => 'GrabExpress', 'logo' => 'courier-grab',     'services' => ['instant', 'same_day', 'instant_car']],
        'jnt' => ['code' => 'jnt',      'name' => 'J&T Express', 'logo' => 'courier-jnt',      'services' => ['ez', 'jnd']],
        'jne' => ['code' => 'jne',      'name' => 'JNE',         'logo' => 'courier-jne',      'services' => ['reg', 'yes', 'oke', 'jtr']],

        // Not requested for checkout grouping, but kept so the mapper never
        // mislabels a code that may appear (e.g. GoSend uses `gojek`).
        'gojek' => ['code' => 'gojek',    'name' => 'GoSend',   'logo' => 'courier-gosend',   'services' => ['instant', 'same_day']],
        'jntcargo' => ['code' => 'jntcargo', 'name' => 'J&T Cargo', 'logo' => 'courier-jntcargo', 'services' => ['ft']],
        'pos' => ['code' => 'pos',      'name' => 'POS Indonesia', 'logo' => 'courier-pos', 'services' => ['reg', 'nextday', 'sameday', 'cargo']],
    ];

    /** Couriers grouped on checkout (GrabExpress, J&T Express, JNE, and J&T Cargo when returned by Biteship). */
    public const CHECKOUT_COURIERS = ['grab', 'jnt', 'jne', 'jntcargo'];

    /**
     * Decorate a single flat rate (from BiteshipProvider) with catalogue info.
     *
     * @param  array<string, mixed>  $rate
     * @return array<string, mixed>
     */
    public static function decorate(array $rate): array
    {
        $courierCode = strtolower((string) ($rate['courier_code'] ?? $rate['courier'] ?? ''));
        $serviceCode = strtolower((string) ($rate['courier_service_code'] ?? ''));
        if ($serviceCode === '' && isset($rate['service']) && str_contains((string) $rate['service'], ':')) {
            [, $serviceCode] = explode(':', (string) $rate['service'], 2);
            $serviceCode = strtolower($serviceCode);
        }

        $key = $courierCode.':'.$serviceCode;
        $catalogue = self::SERVICES[$key] ?? null;
        $courier = self::COURIERS[$courierCode] ?? null;

        $rate['courier_code'] = $courierCode;
        $rate['courier_name'] = $courier['name'] ?? ($rate['courier_name'] ?? $courierCode);
        $rate['courier_logo'] = $courier['logo'] ?? null;
        $rate['courier_service_code'] = $serviceCode;
        $rate['service'] = $courierCode.':'.$serviceCode;
        $rate['courier_service_name'] = $catalogue['name'] ?? ($rate['courier_service_name'] ?? $serviceCode);
        $rate['service_description'] = $catalogue['description'] ?? ($rate['description'] ?? '');
        $rate['service_note'] = $catalogue['note'] ?? ($rate['service_note'] ?? null);
        $rate['service_icon'] = $catalogue['icon'] ?? null;
        // Normalise a raw Biteship pricing entry (price in rupiah) to the
        // integer-cents field used by the rest of the checkout.
        if (! isset($rate['cost_cents']) && isset($rate['price'])) {
            $rate['cost_cents'] = (int) $rate['price'] * 100;
        }
        $rate['is_requested'] = isset(self::REQUESTED[$courierCode])
            ? in_array($serviceCode, self::REQUESTED[$courierCode], true)
            : false;

        return $rate;
    }

    /**
     * Group flat rates into the tiered checkout structure:
     *   instant: Instant Planet Shoes (if available)
     *   couriers: [{code, name, logo, services: [...], unavailable_services: [...]}]
     *
     * Couriers that are requested but returned no service for this route are
     * still listed with an empty services array + `unavailable: true`.
     *
     * @param  list<array<string, mixed>>  $rates
     * @return array{instant: ?array<string, mixed>, couriers: list<array<string, mixed>>}
     */
    public static function group(array $rates): array
    {
        $instant = null;
        $byCourier = [];

        foreach ($rates as $rawRate) {
            $rate = self::decorate($rawRate);
            $courierCode = $rate['courier_code'];

            // Instant Planet Shoes internal service.
            if (($rate['provider'] ?? '') === 'planet-shoes-instant'
                || $rate['service'] === 'instant-planet-shoes'
                || ($rate['instant_info'] ?? null) !== null) {
                // Fill in the Planet Shoes identity/logo so the checkout card
                // can render a consistent left-hand logo.
                $rate['courier_logo'] = $rate['courier_logo'] ?? 'courier-instant';
                $rate['logo_url'] = '/assets/courier-instant.svg';
                $rate['courier_name'] = $rate['courier_name'] ?? 'Instant Planet Shoes';
                $rate['service_icon'] = $rate['service_icon'] ?? 'instant-planet-shoes';
                $rate['icon_url'] = '/assets/service-instant-planet-shoes.svg';
                $instant = $rate;

                continue;
            }

            if ($courierCode === '') {
                continue;
            }

            $byCourier[$courierCode][] = $rate;
        }

        $couriers = [];

        foreach (self::CHECKOUT_COURIERS as $code) {
            $meta = self::COURIERS[$code];
            $present = $byCourier[$code] ?? [];
            $services = [];

            foreach ($present as $rate) {
                if (! $rate['is_requested']) {
                    // Not requested: don't surface without a clear rule. Skip.
                    continue;
                }
                $services[] = self::servicePayload($rate);
            }

            // Sort services according to the requested order.
            $order = array_flip(self::REQUESTED[$code]);
            usort($services, fn ($a, $b) => ($order[$a['service_code']] ?? 99) <=> ($order[$b['service_code']] ?? 99));

            $unavailable = array_values(array_diff(self::REQUESTED[$code], array_column($services, 'service_code')));

            $couriers[] = [
                'code' => $code,
                'name' => $meta['name'],
                'logo' => $meta['logo'],
                'logo_url' => '/assets/'.$meta['logo'].'.svg',
                'available' => $services !== [],
                'services' => $services,
                'unavailable_services' => $unavailable,
                'message' => $services === []
                    ? 'Layanan '.$meta['name'].' tidak tersedia untuk alamat tersebut.'
                    : null,
            ];
        }

        return ['instant' => $instant, 'couriers' => $couriers];
    }

    /**
     * Normalise a decorated rate into the checkout service payload.
     *
     * @param  array<string, mixed>  $rate
     * @return array<string, mixed>
     */
    private static function servicePayload(array $rate): array
    {
        $icon = $rate['service_icon'] ?? null;

        return [
            'service' => $rate['service'],
            'service_code' => $rate['courier_service_code'],
            'service_name' => $rate['courier_service_name'],
            'service_icon' => $icon,
            'icon_url' => $icon ? '/assets/service-'.$icon.'.svg' : null,
            'courier_code' => $rate['courier_code'] ?? null,
            'courier_name' => $rate['courier_name'] ?? null,
            'courier_logo' => $rate['courier_logo'] ?? null,
            'logo_url' => isset($rate['courier_logo']) ? '/assets/'.$rate['courier_logo'].'.svg' : null,
            'description' => $rate['service_description'],
            'service_note' => $rate['service_note'] ?? null,
            'etd' => $rate['etd'] ?? null,
            'eta_source' => 'biteship',
            'price' => $rate['cost_cents'] ?? null,
            'price_rupiah' => Money::rupiah((int) ($rate['cost_cents'] ?? 0)),
            'available_for_insurance' => (bool) ($rate['available_for_insurance'] ?? false),
            'requires_insurance' => ($rate['courier_code'] ?? null) === 'jntcargo',
            'insurance_fee' => $rate['insurance_fee'] ?? null,
            'shipping_type' => $rate['shipping_type'] ?? null,
            'service_type' => $rate['service_type'] ?? null,
            'duration_raw' => $rate['raw']['duration'] ?? null,
            'description_api' => $rate['raw']['description'] ?? null,
        ];
    }
}
