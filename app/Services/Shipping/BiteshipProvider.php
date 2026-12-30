<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Shipping\RateMapper\ServiceCatalogue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Biteship integration: rates, order creation, and tracking.
 *
 * Endpoints used (see https://biteship.com/id/docs):
 *  - POST /v1/rates/couriers      (rate quotes)
 *  - POST /v1/orders              (create shipment)
 *  - GET  /v1/trackings/{id}      (tracking status)
 *
 * Authentication: `Authorization: <API key>` header (NOT Bearer).
 * Biteship keys: biteship_test_ (sandbox) / biteship_live_ (production).
 *
 * Nothing is fabricated: if the API fails or the key is missing we throw
 * ShippingUnavailableException so the checkout never shows a fake rate.
 */
class BiteshipProvider implements ShippingRateProvider
{
    /** Friendly, provider-agnostic checkout message. The real failure
     *  reason is logged server-side (sanitized, key never included). */
    public const FRIENDLY_UNAVAILABLE_MESSAGE = 'Maaf, layanan pengiriman sedang mengalami kendala. Silakan coba kembali beberapa saat lagi.';

    /**
     * Detect the environment from the Biteship API key prefix.
     * Biteship issues keys as JWTs prefixed with "biteship_test." (sandbox) or
     * "biteship_live." (production). Older keys used an underscore form
     * ("biteship_test_…"), so both separators are accepted.
     */
    public static function environmentFromKey(?string $key): string
    {
        $key = (string) $key;

        if (str_starts_with($key, 'biteship_live_') || str_starts_with($key, 'biteship_live.')) {
            return 'live';
        }

        if (str_starts_with($key, 'biteship_test_') || str_starts_with($key, 'biteship_test.')) {
            return 'sandbox';
        }

        return 'unknown';
    }

    public function apiKey(): string
    {
        return self::sanitizeKey((string) config('shipping.biteship.api_key'));
    }

    /**
     * Normalize a configured API key: strip a UTF-8 BOM, surrounding
     * whitespace/newlines, matched surrounding quotes, and an accidental
     * "Bearer " prefix. A stray quote or trailing newline from a copy-paste
     * into .env otherwise reaches the Authorization header verbatim and
     * Biteship rejects the whole key. The value itself is never logged.
     */
    public static function sanitizeKey(?string $key): string
    {
        $key = (string) $key;
        $key = preg_replace('/^\xEF\xBB\xBF/', '', $key) ?? $key;
        $key = trim($key, " \t\n\r\0\x0B");

        if (strlen($key) >= 2
            && ($key[0] === '"' || $key[0] === "'")
            && str_ends_with($key, $key[0])) {
            $key = substr($key, 1, -1);
            $key = trim($key, " \t\n\r\0\x0B");
        }

        return trim((string) preg_replace('/^Bearer\s+/i', '', $key));
    }

    /**
     * Safe key diagnostics for admin/log surfaces. NEVER returns the key
     * itself — only its configuration status, detected environment, and a
     * human-readable explanation.
     *
     * @return array{status: string, environment: ?string, message: string}
     */
    public function keyDiagnostics(): array
    {
        $key = $this->apiKey();

        if ($key === '') {
            return [
                'status' => 'unconfigured',
                'environment' => null,
                'message' => 'BITESHIP_API_KEY belum diisi. Checkout tidak dapat menampilkan ongkir dan pemesanan kurir tidak aktif.',
            ];
        }

        $environment = self::environmentFromKey($key);

        if ($environment === 'unknown') {
            return [
                'status' => 'unknown_prefix',
                'environment' => 'unknown',
                'message' => 'API key tidak diawali "biteship_test." (sandbox) atau "biteship_live." (production). Salin ulang API key dari dashboard Biteship.',
            ];
        }

        return [
            'status' => $environment,
            'environment' => $environment,
            'message' => $environment === 'live'
                ? 'API key production (biteship_live.) terpasang.'
                : 'API key sandbox (biteship_test.) terpasang. Ongkir berjalan di mode uji Biteship.',
        ];
    }

    public function apiEnvironment(): string
    {
        $env = self::environmentFromKey($this->apiKey());
        if ($env !== 'unknown') {
            return $env;
        }

        return app()->environment('production') ? 'live' : 'sandbox';
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('shipping.biteship.base_url', 'https://api.biteship.com'), '/');
    }

    /**
     * Build a Biteship HTTP client with the correct Authorization header.
     * Biteship uses `Authorization: <key>`, not `Bearer`.
     */
    private function client(): PendingRequest
    {
        $key = $this->apiKey();

        if ($key === '') {
            throw new ShippingUnavailableException('Biteship API key belum dikonfigurasi (BITESHIP_API_KEY).');
        }

        return Http::baseUrl($this->baseUrl())
            ->withHeaders(['Authorization' => $key])
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('shipping.biteship.timeout_seconds', 15));
    }

    /**
     * Build a Biteship order (shipment) for a paid order.
     *
     * @return array{order_id: string, tracking_id: ?string, waybill_id: ?string, courier_company: string, courier_service_code: string, price: int, status: string, raw: array}
     *
     * @throws ShippingUnavailableException
     */
    public function createOrder(Order $order, array $payload): array
    {
        try {
            $response = $this->client()->post('/v1/orders', $payload);
        } catch (ConnectionException $exception) {
            Log::warning('Biteship create order timeout', ['message' => $exception->getMessage()]);

            throw new ShippingUnavailableException('Biteship tidak dapat dihubungi saat membuat pengiriman.');
        }

        if ($response->failed()) {
            $body = $response->json() ?? [];
            $message = (string) ($body['error'] ?? $body['message'] ?? 'Biteship gagal membuat pengiriman (HTTP '.$response->status().').');

            // Include the structured details (e.g. the existing order_id on a
            // duplicate reference_id) so callers can recover the prior order
            // instead of creating a second one.
            if (! empty($body['details'])) {
                $message .= ' '.json_encode($body['details']);
            }

            // Sanitized operational log: same auth classification as rates.
            // The API key is never written — only the non-secret marker prefix.
            $authRejected = in_array($response->status(), [400, 401], true)
                && str_contains(Str::lower((string) ($body['error'] ?? '')), 'authentication');

            Log::warning('Biteship create order gagal', [
                'status' => $response->status(),
                'reason' => $authRejected ? 'auth_rejected' : 'api_error',
                'key_prefix' => substr($this->apiKey(), 0, 14),
                'body' => mb_substr((string) $response->body(), 0, 800),
            ]);

            throw new ShippingUnavailableException($message);
        }

        $data = $response->json() ?? [];

        if (($data['success'] ?? false) !== true) {
            throw new ShippingUnavailableException((string) ($data['error'] ?? $data['message'] ?? 'Biteship gagal membuat pengiriman.'));
        }

        return [
            'order_id' => (string) ($data['id'] ?? ''),
            'tracking_id' => isset($data['courier']['tracking_id']) ? (string) $data['courier']['tracking_id'] : null,
            'waybill_id' => isset($data['courier']['waybill_id']) ? (string) $data['courier']['waybill_id'] : null,
            'courier_company' => (string) ($data['courier']['company'] ?? ''),
            'courier_service_code' => (string) ($data['courier']['type'] ?? ''),
            'courier_service_name' => $data['courier']['name'] ?? null,
            'price' => (int) ($data['price'] ?? 0),
            'status' => (string) ($data['status'] ?? 'confirmed'),
            'driver_name' => $data['courier']['driver_name'] ?? null,
            'driver_phone' => $data['courier']['driver_phone'] ?? null,
            'driver_plate_number' => $data['courier']['driver_plate_number'] ?? null,
            'driver_photo_url' => $data['courier']['driver_photo_url'] ?? null,
            'link' => $data['courier']['link'] ?? null,
            'raw' => $data,
        ];
    }

    /**
     * Retrieve the current tracking state for a Biteship order.
     *
     * @return array<string, mixed>|null
     *
     * @throws ShippingUnavailableException
     */
    public function getTracking(string $trackingId): ?array
    {
        try {
            $response = $this->client()->get('/v1/trackings/'.urlencode($trackingId));
        } catch (ConnectionException $exception) {
            throw new ShippingUnavailableException('Biteship tidak dapat dihubungi saat mengambil tracking.');
        }

        if ($response->failed()) {
            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * Biteship returns durations as "2 - 3 days", "1 - 3 hours", or minutes.
     * Convert to a short Indonesian label preserving unit & range; return null
     * when provider gave no duration (never fabricate an ETA).
     */
    public function formatDuration(string|int|float|null $duration): ?string
    {
        if ($duration === null) {
            return null;
        }

        $text = trim((string) $duration);
        if ($text === '') {
            return null;
        }

        $unit = match (true) {
            (bool) preg_match('/min|menit/i', $text) => 'menit',
            (bool) preg_match('/hour|jam/i', $text) => 'jam',
            default => 'hari',
        };

        if (preg_match('/(\d+)\s*[-–]\s*(\d+)/u', $text, $matches)) {
            if ($matches[1] === $matches[2]) {
                return $matches[1].' '.$unit;
            }

            return $matches[1].'–'.$matches[2].' '.$unit;
        }

        if (preg_match('/(\d+)/', $text, $matches)) {
            return $matches[1].' '.$unit;
        }

        return $text;
    }

    /**
     * Get rates from Biteship's /v1/rates/couriers endpoint.
     *
     * Each returned rate is decorated with ServiceCatalogue description/icon
     * metadata. Grouping into the tiered checkout happens in the controller
     * via ServiceCatalogue::group(). No fake prices, no MOCK entries.
     *
     * @param  list<array{name?: string, description?: string, weight_grams: int, quantity: int, value?: int, length?: ?int, width?: ?int, height?: ?int}>  $packages
     * @return list<array<string, mixed>> Flat, catalogue-decorated rate list.
     *
     * @throws ShippingUnavailableException
     */
    public function rates(ShippingAddress $address, array $packages, ?array $origin = null): array
    {
        $origin = $origin ?? (array) config('shipping.origin', []);
        $originLat = $origin['latitude'] ?? null;
        $originLng = $origin['longitude'] ?? null;

        if (! $this->isValidCoordinatePair($originLat, $originLng)) {
            Log::error('Biteship origin tidak valid atau belum dikonfigurasi', [
                'branch' => $origin['slug'] ?? null,
                'has_lat' => $originLat !== null,
                'has_lng' => $originLng !== null,
            ]);

            throw new ShippingUnavailableException(
                'Konfigurasi koordinat asal cabang belum lengkap. Silakan hubungi admin toko atau coba kembali beberapa saat lagi.'
            );
        }

        $destinationLat = $address->latitude ?? null;
        $destinationLng = $address->longitude ?? null;
        $hasDestinationCoords = $this->isValidCoordinatePair($destinationLat, $destinationLng);
        $destinationPostal = preg_replace('/\D+/', '', (string) ($address->postalCode ?? '')) ?? '';
        $hasDestinationPostal = strlen($destinationPostal) === 5;
        $destinationAreaId = null;

        // Regular couriers do not require GPS: prefer coordinates when valid,
        // otherwise use 5-digit postal code, and finally try Biteship area
        // lookup from administrative address (district/city/province).
        if (! $hasDestinationCoords && ! $hasDestinationPostal) {
            $destinationAreaId = $this->resolveDestinationAreaId($address);

            if ($destinationAreaId === null) {
                throw new ShippingUnavailableException(
                    'Masukkan kode pos 5 digit atau tentukan titik lokasi di peta untuk menghitung ongkir.'
                );
            }
        }

        // Never pass internal Instant Planet Shoes identifiers to Biteship API.
        $couriers = array_values(array_filter(
            array_map(fn ($c) => strtolower(trim((string) $c)), (array) config('shipping.biteship.couriers', [])),
            fn (string $code) => $code !== '' && ! in_array($code, ['instant', 'planet-shoes-instant', 'instant-planet-shoes'], true),
        ));

        if ($couriers === []) {
            throw new ShippingUnavailableException('Daftar kurir Biteship kosong. Isi BITESHIP_COURIERS.');
        }

        // Keep checkout priority order (grab, jnt, jne, jntcargo) when plan max_couriers caps the request.
        $maxCouriers = (int) config('shipping.biteship.max_couriers', 4);
        if ($maxCouriers > 0 && count($couriers) > $maxCouriers) {
            $priority = ['grab', 'jnt', 'jne', 'jntcargo'];
            $couriers = array_values(array_unique(array_merge(
                array_values(array_intersect($priority, $couriers)),
                $couriers,
            )));
            $dropped = array_slice($couriers, $maxCouriers);

            if ($dropped !== []) {
                Log::warning('Biteship: sebagian kurir dikonfigurasi melebihi batas paket dan tidak dikirim', [
                    'requested' => $couriers,
                    'dropped' => $dropped,
                    'max' => $maxCouriers,
                ]);
            }

            $couriers = array_slice($couriers, 0, $maxCouriers);
        }

        // Build payload for Biteship API
        $items = array_map(fn (array $item) => array_filter([
            'name' => $item['name'] ?? 'Planet Shoes',
            'description' => $item['description'] ?? 'Sepatu',
            'category' => 'fashion',
            'value' => (int) ($item['value'] ?? 0),
            'length' => $item['length'] ?? null,
            'width' => $item['width'] ?? null,
            'height' => $item['height'] ?? null,
            'weight' => (int) $item['weight_grams'],
            'quantity' => (int) $item['quantity'],
        ], fn ($value) => $value !== null && $value !== ''), $packages);

        $body = [
            'origin_latitude' => (float) $originLat,
            'origin_longitude' => (float) $originLng,
            'couriers' => implode(',', $couriers),
            'items' => $items,
        ];

        $originPostal = preg_replace('/\D+/', '', (string) ($origin['postal_code'] ?? '')) ?? '';
        if (strlen($originPostal) === 5) {
            $body['origin_postal_code'] = (int) $originPostal;
        }

        if ($hasDestinationCoords) {
            $body['destination_latitude'] = (float) $destinationLat;
            $body['destination_longitude'] = (float) $destinationLng;
            if ($hasDestinationPostal) {
                $body['destination_postal_code'] = (int) $destinationPostal;
            }
        } elseif ($hasDestinationPostal) {
            $body['destination_postal_code'] = (int) $destinationPostal;
        } elseif ($destinationAreaId !== null) {
            $body['destination_area_id'] = $destinationAreaId;
        }

        try {
            $response = $this->client()->post('/v1/rates/couriers', $body);
        } catch (ConnectionException $exception) {
            Log::warning('Biteship timeout/koneksi gagal', ['message' => $exception->getMessage()]);

            throw new ShippingUnavailableException(self::FRIENDLY_UNAVAILABLE_MESSAGE);
        }

        if ($response->failed()) {
            $body = $response->json() ?? [];
            $biteshipError = (string) ($body['error'] ?? $body['message'] ?? '');
            $status = $response->status();

            // Detect an authentication rejection (invalid/expired/revoked key).
            // Biteship answers HTTP 400 with "Authentication for your key is failed."
            $authRejected = in_array($status, [400, 401], true)
                && str_contains(Str::lower($biteshipError), 'authentication');

            // Log the sanitized detail server-side: status, detected reason and
            // response body. The API key itself is NEVER included — only the
            // non-secret prefix marker (biteship_test./biteship_live.).
            Log::warning('Biteship mengembalikan error', [
                'status' => $status,
                'reason' => $authRejected ? 'auth_rejected' : 'api_error',
                'key_prefix' => str_contains($this->apiKey(), ' ')
                    ? 'invalid_whitespace' : substr($this->apiKey(), 0, 14),
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);

            // The customer sees one friendly, provider-agnostic message. Never
            // the raw provider error, never a fake rate.
            throw new ShippingUnavailableException(self::FRIENDLY_UNAVAILABLE_MESSAGE);
        }

        $pricing = $response->json('pricing', []);

        if (! is_array($pricing)) {
            throw new ShippingUnavailableException('Respons provider ongkir gagal: pricing tidak valid.');
        }

        $rates = [];

        foreach ($pricing as $rate) {
            // Map Biteship's real response fields. The response provides:
            //   courier_code, courier_name, courier_service_code, courier_service_name,
            //   duration, shipment_duration_range, shipment_duration_unit,
            //   price, shipping_fee, service_type, shipping_type, description,
            //   available_for_insurance, insurance_fee, available_for_cash_on_delivery
            $courierCode = (string) ($rate['courier_code'] ?? $rate['company'] ?? '');
            $serviceCode = (string) ($rate['courier_service_code'] ?? $rate['type'] ?? '');
            $price = (int) ($rate['price'] ?? 0);

            // Skip entries without a usable courier/service/price rather than
            // showing a fake "Rp0" option.
            if ($courierCode === '' || $serviceCode === '' || $price <= 0) {
                continue;
            }

            $courierName = (string) ($rate['courier_name'] ?? $courierCode);
            $serviceName = (string) ($rate['courier_service_name'] ?? $serviceCode);
            $duration = $rate['duration'] ?? null;

            // duration_unit/duration_range are preferred, but `duration` string
            // is always present. Fall back to the range+unit when it is missing.
            if (blank($duration) && filled($rate['shipment_duration_range'] ?? null)) {
                $duration = trim((string) $rate['shipment_duration_range'].' '.($rate['shipment_duration_unit'] ?? 'days'));
            }

            $serviceDescription = (string) ($rate['description'] ?? '');

            // Use the catalogue name/description when known, without overwriting
            // the courier's own service name from the API.
            $catalogueKey = $courierCode.':'.$serviceCode;
            $catalogueService = ServiceCatalogue::SERVICES[$catalogueKey] ?? null;

            $rates[] = [
                'provider' => 'biteship',
                'courier' => $courierCode,
                'courier_code' => $courierCode,
                'courier_name' => $courierName,
                'courier_service_code' => $serviceCode,
                'courier_service_name' => $catalogueService['name'] ?? $serviceName,
                'service' => $courierCode.':'.$serviceCode,
                'label' => $courierName.' - '.($catalogueService['name'] ?? $serviceName),
                'service_description' => $catalogueService['description'] ?? $serviceDescription,
                'service_note' => $catalogueService['note'] ?? null,
                'service_icon' => $catalogueService['icon'] ?? null,
                'cost_cents' => $price * 100,
                'etd' => $this->formatDuration($duration),
                'eta_source' => 'biteship',
                'is_mock' => false,
                'insurance_fee' => (int) ($rate['insurance_fee'] ?? 0),
                'available_for_insurance' => (bool) ($rate['available_for_insurance'] ?? false),
                'available_for_cash_on_delivery' => (bool) ($rate['available_for_cash_on_delivery'] ?? false),
                'service_type' => $rate['service_type'] ?? null,
                'shipping_type' => $rate['shipping_type'] ?? null,
                'shipping_fee' => (int) ($rate['shipping_fee'] ?? $price),
                'raw' => $rate,
            ];
        }

        return $rates;
    }

    private function isValidCoordinatePair(mixed $lat, mixed $lng): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        $fLat = (float) $lat;
        $fLng = (float) $lng;

        return $fLat >= -90.0 && $fLat <= 90.0
            && $fLng >= -180.0 && $fLng <= 180.0
            && ! ($fLat === 0.0 && $fLng === 0.0);
    }

    /**
     * Resolve a Biteship area ID from administrative destination fields
     * (district, city, province) when neither GPS coordinates nor a 5-digit
     * postal code are available. Never throws — returns null on miss/failure.
     */
    private function resolveDestinationAreaId(ShippingAddress $address): ?string
    {
        $query = trim(implode(', ', array_filter([
            trim($address->district),
            trim($address->city),
            trim($address->province),
        ])));

        if ($query === '' || $this->apiKey() === '') {
            return null;
        }

        try {
            $response = $this->client()->get('/v1/maps/areas', [
                'countries' => 'ID',
                'input' => $query,
                'type' => 'single',
            ]);

            if ($response->failed()) {
                return null;
            }

            $areas = $response->json('areas', []);
            if (! is_array($areas) || $areas === []) {
                return null;
            }

            $id = $areas[0]['id'] ?? null;

            return is_string($id) && trim($id) !== '' ? trim($id) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
