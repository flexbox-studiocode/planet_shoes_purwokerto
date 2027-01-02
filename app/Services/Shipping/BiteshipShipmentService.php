<?php

namespace App\Services\Shipping;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentApiLog;
use App\Models\ShipmentTrackingHistory;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Creates and tracks Biteship shipments for paid Planet Shoes orders.
 *
 * Key behaviours:
 *  - Only a PAID order can have a shipment created.
 *  - Creation is idempotent: the shipment row is locked, and if a Biteship
 *    order id already exists we never call the API again. Biteship's
 *    `reference_id` is set to our unique order_number, so retries with the
 *    same reference return the original order (HTTP 400 code 40002060 with
 *    the existing order_id in `details`).
 *  - If creation fails, the payment stays Paid. The shipment row records
 *    `creation_status = failed` and admin can safely retry.
 */
class BiteshipShipmentService
{
    public function __construct(private readonly BiteshipProvider $biteship) {}

    /**
     * Attempt to create the Biteship shipment for a paid order.
     * Safe to call repeatedly — returns the existing shipment when present.
     *
     * @return array{created: bool, shipment: ?Shipment, error: ?string}
     */
    public function ensureShipmentForOrder(Order $order): array
    {
        if (! $order->isPaid()) {
            return ['created' => false, 'shipment' => $order->shipment, 'error' => 'Pesanan belum lunas; pengiriman belum dapat dibuat.'];
        }

        // Instant Planet Shoes is an internal service, not Biteship. It still
        // needs a shipment row so admin can record dispatch/tracking.
        if ($this->isInstantOrder($order)) {
            return $this->ensureInstantShipment($order);
        }

        if (config('shipping.provider') !== 'biteship') {
            return ['created' => false, 'shipment' => $order->shipment, 'error' => 'Provider pengiriman Biteship tidak aktif.'];
        }

        // Lock the shipment row (create it first if needed) to prevent a double
        // call creating two Biteship orders from concurrent requests.
        $shipment = DB::transaction(function () use ($order) {
            $existing = Shipment::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($existing) {
                return $existing;
            }

            return Shipment::create([
                'order_id' => $order->id,
                'branch_id' => $order->branch_id,
                'provider' => 'biteship',
                'courier_code' => $order->shipping_rate_snapshot['courier'] ?? null,
                'courier_service_code' => $this->serviceCodeFromSnapshot($order),
                'service' => $order->shipping_service,
                'creation_status' => Shipment::CREATION_PENDING,
            ]);
        });

        if ($shipment->biteship_order_id) {
            return ['created' => false, 'shipment' => $shipment, 'error' => null];
        }

        $payload = $this->buildOrderPayload($order, $shipment);

        $shipment->update([
            'creation_attempts' => $shipment->creation_attempts + 1,
            'last_attempt_at' => now(),
        ]);

        $startedAt = microtime(true);

        try {
            $result = $this->biteship->createOrder($order, $payload);
            $this->logApiCall(
                shipment: $shipment,
                order: $order,
                action: 'create_order',
                method: 'POST',
                endpoint: '/v1/orders',
                httpStatus: 200,
                success: true,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                requestPayload: $payload,
                responsePayload: $result['raw'] ?? [],
            );
        } catch (ShippingUnavailableException $exception) {
            $this->logApiCall(
                shipment: $shipment,
                order: $order,
                action: 'create_order',
                method: 'POST',
                endpoint: '/v1/orders',
                httpStatus: null,
                success: false,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                requestPayload: $payload,
                responsePayload: null,
                errorMessage: $exception->getMessage(),
            );

            // Biteship may reject a retry with reference-id duplicate. Try to
            // reconcile by looking up the existing order id from the error.
            $resolved = $this->recoverExistingOrder($order, $exception);

            if ($resolved !== null) {
                return $resolved;
            }

            $shipment->update([
                'creation_status' => Shipment::CREATION_FAILED,
                'creation_error' => mb_substr($exception->getMessage(), 0, 500),
            ]);

            Log::warning('Gagal membuat pengiriman Biteship', [
                'order_id' => $order->id,
                'error' => $exception->getMessage(),
            ]);

            return ['created' => false, 'shipment' => $shipment->fresh(), 'error' => $exception->getMessage()];
        } catch (Throwable $exception) {
            $this->logApiCall(
                shipment: $shipment,
                order: $order,
                action: 'create_order',
                method: 'POST',
                endpoint: '/v1/orders',
                httpStatus: null,
                success: false,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                requestPayload: $payload,
                responsePayload: null,
                errorMessage: $exception->getMessage(),
            );

            $shipment->update([
                'creation_status' => Shipment::CREATION_FAILED,
                'creation_error' => mb_substr($exception->getMessage(), 0, 500),
            ]);
            report($exception);

            return ['created' => false, 'shipment' => $shipment->fresh(), 'error' => 'Terjadi kesalahan saat membuat pengiriman.'];
        }

        $this->applyCreateResult($shipment, $order, $result);

        app(AuditLogService::class)->record(
            action: 'shipment.created',
            auditable: $shipment->fresh(),
            actor: null,
            branchId: $order->branch_id ? (int) $order->branch_id : null,
            source: 'system',
            newValues: [
                'order_number' => $order->order_number,
                'biteship_order_id' => $result['order_id'] ?? null,
                'waybill_id' => $result['waybill_id'] ?? null,
                'actual_shipping_cost' => $result['price'] ?? null,
            ],
        );

        return ['created' => true, 'shipment' => $shipment->fresh(), 'error' => null];
    }

    /**
     * Create the internal shipment record for an Instant Planet Shoes order.
     * Idempotent: an existing shipment row is returned unchanged.
     *
     * @return array{created: bool, shipment: ?Shipment, error: ?string}
     */
    private function ensureInstantShipment(Order $order): array
    {
        $wasCreated = false;

        $shipment = DB::transaction(function () use ($order, &$wasCreated) {
            $existing = Shipment::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($existing) {
                return $existing;
            }

            $wasCreated = true;
            $snapshot = $order->shipping_rate_snapshot ?? [];

            $shipment = Shipment::create([
                'order_id' => $order->id,
                'branch_id' => $order->branch_id,
                'provider' => 'planet-shoes-instant',
                'courier_code' => 'instant',
                'courier_service_code' => 'instant',
                'courier_service_name' => 'Instant Planet Shoes',
                'courier_name' => 'Planet Shoes',
                'service' => $order->shipping_service ?: 'Instant Planet Shoes',
                'shipping_status' => 'pending_pickup',
                'shipping_fee' => 0,
                'creation_status' => Shipment::CREATION_MANUAL,
                'metadata' => array_filter([
                    'internal' => true,
                    'distance_km' => $snapshot['distance_km'] ?? null,
                    'source' => 'instant-planet-shoes',
                ], fn ($value) => $value !== null),
            ]);

            $shipment->trackingHistories()->create([
                'status' => 'pending_pickup',
                'note' => 'Pesanan Instant Planet Shoes diterima. Menunggu penugasan kurir internal.',
                'occurred_at' => now(),
            ]);

            return $shipment;
        });

        // Move a Processing order to ReadyToShip once, like a carrier shipment.
        if ($wasCreated && $order->order_status === OrderStatus::Processing) {
            $order->update(['order_status' => OrderStatus::ReadyToShip]);
            $order->histories()->create([
                'from_status' => OrderStatus::Processing->value,
                'to_status' => OrderStatus::ReadyToShip->value,
                'note' => 'Pesanan Instant Planet Shoes siap diantar kurir internal.',
            ]);
        }

        return ['created' => $wasCreated, 'shipment' => $shipment->fresh(), 'error' => null];
    }

    /**
     * Sync tracking state from Biteship for an existing shipment.
     * Uses the Biteship tracking_id (falling back to waybill_id/order id).
     */
    public function syncTracking(Shipment $shipment): array
    {
        $trackingId = $shipment->tracking_id ?: $shipment->waybill_id ?: $shipment->biteship_order_id;

        if (! $trackingId) {
            return ['updated' => false, 'error' => 'Belum ada tracking ID Biteship untuk disinkronkan.'];
        }

        try {
            $data = $this->biteship->getTracking($trackingId);
        } catch (ShippingUnavailableException $exception) {
            return ['updated' => false, 'error' => $exception->getMessage()];
        }

        if (! $data || ($data['success'] ?? false) !== true) {
            return ['updated' => false, 'error' => 'Tracking Biteship tidak ditemukan.'];
        }

        $this->applyTrackingPayload($shipment, $data);

        return ['updated' => true, 'error' => null];
    }

    /**
     * Apply a Biteship `GET /v1/trackings/{id}` payload to a shipment.
     */
    public function applyTrackingPayload(Shipment $shipment, array $data): void
    {
        $status = (string) ($data['status'] ?? $shipment->shipping_status ?? '');

        $shipment->fill([
            'waybill_id' => ($data['waybill_id'] ?? null) ?: $shipment->waybill_id,
            'tracking_link' => ($data['link'] ?? null) ?: $shipment->tracking_link,
        ]);

        if ($status !== '') {
            $shipment->shipping_status = $status;
        }

        $courier = $data['courier'] ?? [];
        if (is_array($courier)) {
            $shipment->driver_name = $courier['driver_name'] ?? $shipment->driver_name;
            $shipment->driver_phone = $courier['driver_phone'] ?? $shipment->driver_phone;
            $shipment->driver_plate_number = $courier['driver_plate_number'] ?? $shipment->driver_plate_number;
            $shipment->driver_photo_url = $courier['driver_photo_url'] ?? $shipment->driver_photo_url;
        }

        if (in_array($status, ['delivered', 'picked', 'dropping_off'], true) && $shipment->shipped_at === null && $status !== 'picked') {
            // Only mark shipped when it's actually delivered.
        }

        $shipment->tracking_synced_at = now();

        if ($status === 'delivered') {
            $shipment->delivered_at = $shipment->delivered_at ?? now();
        }

        $shipment->save();

        // Persist the tracking history entries (dedupe by status+note+time).
        $history = $data['history'] ?? [];
        if (is_array($history)) {
            foreach ($history as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $occurredAt = isset($entry['updated_at']) ? Carbon::parse($entry['updated_at']) : now();

                $exists = ShipmentTrackingHistory::query()
                    ->where('shipment_id', $shipment->id)
                    ->where('status', $entry['status'] ?? null)
                    ->where('note', $entry['note'] ?? null)
                    ->where('occurred_at', $occurredAt->format('Y-m-d H:i:s'))
                    ->exists();

                if ($exists) {
                    continue;
                }

                ShipmentTrackingHistory::create([
                    'shipment_id' => $shipment->id,
                    'status' => $entry['status'] ?? null,
                    'note' => $entry['note'] ?? null,
                    'service_type' => $entry['service_type'] ?? null,
                    'occurred_at' => $occurredAt,
                    'raw' => $entry,
                ]);
            }
        }

        $this->reconcileOrderStatusFromShipment($shipment, $status);
    }

    /**
     * Apply a Biteship webhook payload (order.status / order.waybill_id /
     * order.price) to the matching shipment.
     */
    public function applyWebhookEvent(array $payload): ?Shipment
    {
        $biteshipOrderId = (string) ($payload['order_id'] ?? '');
        $event = (string) ($payload['event'] ?? '');

        if ($biteshipOrderId === '') {
            return null;
        }

        $shipment = Shipment::query()->where('biteship_order_id', $biteshipOrderId)->first();

        if (! $shipment) {
            // Try matching on waybill id for waybill events.
            if (! empty($payload['courier_waybill_id'])) {
                $shipment = Shipment::query()->where('waybill_id', $payload['courier_waybill_id'])->first();
            }
        }

        if (! $shipment) {
            return null;
        }

        if ($event === 'order.waybill_id') {
            if (! empty($payload['courier_waybill_id'])) {
                $shipment->waybill_id = $payload['courier_waybill_id'];
            }
            if (! empty($payload['courier_tracking_id'])) {
                $shipment->tracking_id = $payload['courier_tracking_id'];
            }
            if (! empty($payload['status'])) {
                $shipment->shipping_status = $payload['status'];
            }
            $shipment->save();

            if (! empty($payload['courier_waybill_id'])) {
                $shipment->order()->first()?->histories()->create([
                    'from_status' => $shipment->order->order_status->value,
                    'to_status' => $shipment->order->order_status->value,
                    'note' => 'Nomor resi diperbarui: '.$payload['courier_waybill_id'],
                ]);
            }

            return $shipment;
        }

        if ($event === 'order.price') {
            $price = isset($payload['price']) ? (int) $payload['price'] : null;
            if ($price !== null) {
                $shipment->shipping_fee = $price; // in rupiah units → stored as decimal rupiah
                $shipment->actual_shipping_cost = $price;
                $shipment->metadata = array_merge($shipment->metadata ?? [], [
                    'biteship_price_event' => [
                        'price' => $price,
                        'shippment_fee' => $payload['shippment_fee'] ?? null,
                        'cash_on_delivery_fee' => $payload['cash_on_delivery_fee'] ?? null,
                        'proof_of_delivery_fee' => $payload['proof_of_delivery_fee'] ?? null,
                        'received_at' => now()->toIso8601String(),
                    ],
                ]);
            }
            if (! empty($payload['status'])) {
                $shipment->shipping_status = $payload['status'];
            }
            $shipment->save();

            return $shipment;
        }

        // order.status (or any other event with status)
        if (! empty($payload['status'])) {
            $shipment->shipping_status = (string) $payload['status'];
        }
        if (! empty($payload['courier_waybill_id'])) {
            $shipment->waybill_id = $payload['courier_waybill_id'];
        }
        if (! empty($payload['courier_tracking_id'])) {
            $shipment->tracking_id = $payload['courier_tracking_id'];
        }
        if (! empty($payload['courier_company'])) {
            $shipment->courier_name = $payload['courier_company'];
        }

        $shipment->metadata = array_merge($shipment->metadata ?? [], [
            'last_webhook' => array_filter([
                'event' => $event,
                'status' => $payload['status'] ?? null,
                'courier_driver_name' => $payload['courier_driver_name'] ?? null,
                'courier_driver_phone' => $payload['courier_driver_phone'] ?? null,
                'courier_driver_plate_number' => $payload['courier_driver_plate_number'] ?? null,
                'received_at' => now()->toIso8601String(),
            ]),
        ]);

        if (! empty($payload['courier_driver_name'])) {
            $shipment->driver_name = $payload['courier_driver_name'];
        }
        if (! empty($payload['courier_driver_phone'])) {
            $shipment->driver_phone = $payload['courier_driver_phone'];
        }
        if (! empty($payload['courier_driver_plate_number'])) {
            $shipment->driver_plate_number = $payload['courier_driver_plate_number'];
        }
        if (! empty($payload['courier_link'])) {
            $shipment->tracking_link = $payload['courier_link'];
        }

        $shipment->save();

        if (! empty($payload['status'])) {
            $this->applyShipmentMilestoneTimestamps($shipment, (string) $payload['status']);
            $this->reconcileOrderStatusFromShipment($shipment, (string) $payload['status']);
        }

        return $shipment;
    }

    /**
     * Stamp shipped_at / delivered_at on the shipment when a milestone status
     * arrives via webhook, so the storefront timeline reflects real timestamps.
     */
    private function applyShipmentMilestoneTimestamps(Shipment $shipment, string $status): void
    {
        $shippedStatuses = ['picked', 'dropping_off', 'on_process', 'allocated', 'confirmed', 'shipping'];

        if (in_array($status, $shippedStatuses, true) && $shipment->shipped_at === null) {
            $shipment->shipped_at = now();
        }

        if ($status === 'delivered' && $shipment->delivered_at === null) {
            $shipment->delivered_at = now();
        }

        $shipment->save();
    }

    /**
     * Move the Planet Shoes order status forward when Biteship reports a
     * delivery milestone. Never moves backward or touches payment status.
     */
    private function reconcileOrderStatusFromShipment(Shipment $shipment, string $shippingStatus): void
    {
        DB::transaction(function () use ($shipment, $shippingStatus) {
            $this->reconcileOrderStatusInTransaction($shipment, $shippingStatus);
        });
    }

    private function reconcileOrderStatusInTransaction(Shipment $shipment, string $shippingStatus): void
    {
        $order = $shipment->order()->lockForUpdate()->first();

        if (! $order) {
            return;
        }

        if (in_array($shippingStatus, ['picked', 'dropping_off', 'on_process', 'allocated', 'confirmed', 'shipping'], true)
            && $order->order_status === OrderStatus::ReadyToShip) {
            $order->update(['order_status' => OrderStatus::Shipped]);
            if (! $shipment->shipped_at) {
                $shipment->update(['shipped_at' => now()]);
            }
            $order->histories()->create([
                'from_status' => OrderStatus::ReadyToShip->value,
                'to_status' => OrderStatus::Shipped->value,
                'note' => 'Status pengiriman Biteship: '.$shippingStatus,
            ]);
        }

        if ($shippingStatus === 'delivered' && $order->order_status !== OrderStatus::Completed && $order->order_status !== OrderStatus::Cancelled) {
            $from = $order->order_status;
            $order->update(['order_status' => OrderStatus::Completed]);
            $order->histories()->create([
                'from_status' => $from->value,
                'to_status' => OrderStatus::Completed->value,
                'note' => 'Paket telah diterima (delivered) per Biteship.',
            ]);
        }
    }

    public function isInstantOrder(Order $order): bool
    {
        return ($order->shipping_provider ?? '') === 'planet-shoes-instant'
            || ($order->shipping_rate_snapshot['provider'] ?? '') === 'planet-shoes-instant'
            || ($order->shipping_service ?? '') === 'instant-planet-shoes'
            || str_starts_with((string) $order->shipping_service, 'instant-planet-shoes');
    }

    private function serviceCodeFromSnapshot(Order $order): ?string
    {
        $service = $order->shipping_service ?? '';

        if (str_contains($service, ':')) {
            [, $code] = explode(':', $service, 2);

            return $code;
        }

        $snapshot = $order->shipping_rate_snapshot ?? [];
        if (! empty($snapshot['service']) && str_contains($snapshot['service'], ':')) {
            [, $code] = explode(':', $snapshot['service'], 2);

            return $code;
        }

        return $snapshot['courier_service_code'] ?? null;
    }

    private function courierCompanyFromOrder(Order $order): string
    {
        $snapshot = $order->shipping_rate_snapshot ?? [];

        $candidate = (string) ($snapshot['courier_code'] ?? $snapshot['courier'] ?? '');

        if ($candidate === '' && str_contains((string) $order->shipping_service, ':')) {
            [$candidate] = explode(':', (string) $order->shipping_service, 2);
        }

        if ($candidate === '') {
            $candidate = (string) ($order->shipping_provider ?? '');
        }

        // `biteship` is the provider name, not a courier company code.
        if (in_array(strtolower($candidate), ['', 'biteship', 'planet-shoes-instant', 'mock'], true)) {
            return '';
        }

        return $candidate;
    }

    /**
     * Resolve the shipping origin for an order. The order's branch master
     * data always wins (so the shipment never ships from the wrong store);
     * config is only a fallback for legacy orders with no branch.
     *
     * @return array{name: string, phone: string, address: string, postal_code: string, latitude: ?float, longitude: ?float}
     */
    private function resolveOrigin(Order $order): array
    {
        $branch = $order->branch_id
            ? Branch::query()->find($order->branch_id)
            : null;

        if ($branch) {
            return $branch->shippingOrigin();
        }

        $fallback = (array) config('shipping.origin', []);

        return [
            'name' => $fallback['name'] ?? 'Planet Shoes Purwokerto',
            'phone' => $fallback['phone'] ?? '',
            'address' => $fallback['address'] ?? '',
            'postal_code' => $fallback['postal_code'] ?? '',
            'latitude' => $fallback['latitude'] ?? null,
            'longitude' => $fallback['longitude'] ?? null,
        ];
    }

    /**
     * Build the POST /v1/orders payload from an Order.
     *
     * The store address is read from the ORDER'S BRANCH master data, so a
     * Purbalingga order ships from Purbalingga and a Purwokerto order ships
     * from Purwokerto. The active browser branch is never consulted here.
     */
    private function buildOrderPayload(Order $order, Shipment $shipment): array
    {
        $origin = $this->resolveOrigin($order);
        $snapshot = $order->shipping_rate_snapshot ?? [];

        // Snapshot both origin and destination so later edits to branches or
        // customer saved addresses never rewrite historical shipment records.
        $destinationSnapshot = array_filter([
            'recipient_name' => $order->recipient_name,
            'recipient_phone' => $order->recipient_phone,
            'address' => $order->address,
            'village' => $order->village,
            'district' => $order->district,
            'city' => $order->city,
            'province' => $order->province,
            'postal_code' => $order->postal_code,
            'latitude' => $snapshot['destination_latitude'] ?? null,
            'longitude' => $snapshot['destination_longitude'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $shipment->update([
            'origin_snapshot' => $origin,
            'destination_snapshot' => $destinationSnapshot,
        ]);

        $items = $order->items()->with('variant')->get()->map(function ($item) {
            $variant = $item->variant;
            $weight = (int) ($variant?->weight_grams ?? config('shipping.default_item_weight_grams', 1000));
            $dimensions = $this->variantDimensions($variant);

            return array_filter([
                'name' => mb_substr($item->product_name, 0, 100),
                'description' => trim($item->product_name.' '.$item->variant_size.' '.($item->variant_color ?? '')),
                'category' => 'fashion',
                'value' => (int) round((float) $item->unit_price),
                'quantity' => (int) $item->quantity,
                'weight' => $weight,
                'length' => $dimensions['length'],
                'width' => $dimensions['width'],
                'height' => $dimensions['height'],
            ], fn ($value) => $value !== null && $value !== '');
        })->all();

        // Branch master data is authoritative; env/config is a last-resort
        // fallback for legacy orders that have no branch row.
        $shipperName = $origin['name'] ?: config('shipping.biteship.shipper_name', 'Planet Shoes');
        $shipperPhone = $origin['phone'] ?: config('shipping.biteship.shipper_phone', '');
        $shipperAddress = $origin['address'] ?: config('shipping.biteship.shipper_address', '');
        $shipperPostal = $origin['postal_code'] ?: config('shipping.biteship.shipper_postal_code');

        $payload = [
            'shipper_contact_name' => $shipperName,
            'shipper_contact_phone' => $shipperPhone,
            'shipper_contact_email' => config('shipping.biteship.shipper_email', config('mail.from.address')),
            'shipper_organization' => $origin['name'] ?: config('shipping.biteship.shipper_organization', $shipperName),
            'origin_contact_name' => $shipperName,
            'origin_contact_phone' => $shipperPhone,
            'origin_address' => trim((string) $shipperAddress),
            'origin_postal_code' => $shipperPostal,
            'origin_coordinate' => ($origin['latitude'] ?? null) !== null && ($origin['longitude'] ?? null) !== null
                ? ['latitude' => (float) $origin['latitude'], 'longitude' => (float) $origin['longitude']]
                : null,
            'origin_collection_method' => 'pickup',
            'destination_contact_name' => $order->recipient_name,
            'destination_contact_phone' => $order->recipient_phone,
            'destination_address' => trim(implode(', ', array_filter([
                $order->address,
                $order->district,
                $order->city,
                $order->province,
                $order->postal_code,
            ]))),
            'destination_postal_code' => $order->postal_code ? (int) $order->postal_code : null,
            'destination_note' => $order->notes ?: null,
            'courier_company' => $this->courierCompanyFromOrder($order),
            'courier_type' => $this->serviceCodeFromSnapshot($order),
            'delivery_type' => 'now',
            'order_note' => $order->notes ?: null,
            'reference_id' => $order->order_number,
            'metadata' => [
                'order_number' => $order->order_number,
                'order_id' => $order->id,
                'shipment_id' => $shipment->id,
            ],
            'items' => $items,
        ];

        // Add destination coordinate when available on the shipping snapshot.
        $snapshot = $order->shipping_rate_snapshot ?? [];
        if (isset($snapshot['destination_latitude'], $snapshot['destination_longitude'])) {
            $payload['destination_coordinate'] = [
                'latitude' => (float) $snapshot['destination_latitude'],
                'longitude' => (float) $snapshot['destination_longitude'],
            ];
        }

        return array_filter($payload, fn ($value) => $value !== null && $value !== '');
    }

    private function variantDimensions(?object $variant): array
    {
        // Dimensions are optional; only send when genuinely set.
        return [
            'length' => $variant?->length_cm ?? null,
            'width' => $variant?->width_cm ?? null,
            'height' => $variant?->height_cm ?? null,
        ];
    }

    /**
     * When Biteship rejects a create with a duplicate reference_id it means an
     * order for this order_number already exists (a previous attempt succeeded
     * but the response was lost). Try to recover its id from the error message
     * so the shipment row can be reconciled without creating a second order.
     */
    private function recoverExistingOrder(Order $order, ShippingUnavailableException $exception): ?array
    {
        $message = $exception->getMessage();
        $orderId = null;

        // Biteship returns the existing order id inside the error details, e.g.
        // `reference_id already exists` with `{"order_id":"..."}` or an id in
        // the message body.
        if (preg_match('/"order_id"\s*:\s*"([^"]+)"/', $message, $m)) {
            $orderId = $m[1];
        } elseif (preg_match('/order[_\s]?id[^a-z0-9]*([A-Za-z0-9_-]{6,})/i', $message, $m)) {
            $orderId = $m[1];
        }

        $isDuplicate = str_contains(strtolower($message), 'reference')
            && (str_contains(strtolower($message), 'exist') || str_contains(strtolower($message), 'duplicate')
                || str_contains(strtolower($message), 'already'));

        if (! $isDuplicate || $orderId === null) {
            return null;
        }

        $shipment = Shipment::query()->where('order_id', $order->id)->first();

        if (! $shipment) {
            return null;
        }

        $shipment->update([
            'biteship_order_id' => $orderId,
            'creation_status' => Shipment::CREATION_CREATED,
            'creation_error' => null,
            'api_environment' => $this->biteship->apiEnvironment(),
        ]);

        Log::info('Biteship: memulihkan order yang sudah ada dari error reference duplikat', [
            'order_id' => $order->id,
            'biteship_order_id' => $orderId,
        ]);

        return ['created' => false, 'shipment' => $shipment->fresh(), 'error' => null];
    }

    private function applyCreateResult(Shipment $shipment, Order $order, array $result): void
    {
        $shipment->update([
            'biteship_order_id' => $result['order_id'] ?: null,
            'tracking_id' => $result['tracking_id'] ?: null,
            'waybill_id' => $result['waybill_id'] ?: null,
            'courier_code' => $result['courier_company'] ?: $shipment->courier_code,
            'courier_service_code' => $result['courier_service_code'] ?: $shipment->courier_service_code,
            'courier_service_name' => $result['courier_service_name'] ?? $shipment->courier_service_name,
            'courier_name' => $result['courier_company'] ?: $shipment->courier_name,
            'shipping_status' => $result['status'] ?: 'confirmed',
            'shipping_fee' => $result['price'] ?? null,
            'actual_shipping_cost' => $result['price'] ?? null,
            'api_environment' => $this->biteship->apiEnvironment(),
            'raw_response' => $result['raw'],
            'tracking_link' => $result['link'] ?? null,
            'driver_name' => $result['driver_name'] ?? null,
            'driver_phone' => $result['driver_phone'] ?? null,
            'driver_plate_number' => $result['driver_plate_number'] ?? null,
            'driver_photo_url' => $result['driver_photo_url'] ?? null,
            'creation_status' => Shipment::CREATION_CREATED,
            'creation_error' => null,
            'tracking_number' => $result['waybill_id'] ?: $shipment->tracking_number,
            'created_at_biteship' => now(),
        ]);

        $shipment->trackingHistories()->create([
            'status' => $result['status'] ?: 'confirmed',
            'note' => 'Order Biteship dibuat ('.$result['courier_company'].').',
            'occurred_at' => now(),
        ]);

        // Move the order to a shipping-ready state (it was Processing after payment).
        if ($order->order_status === OrderStatus::Processing) {
            $order->update(['order_status' => OrderStatus::ReadyToShip]);
            $order->histories()->create([
                'from_status' => OrderStatus::Processing->value,
                'to_status' => OrderStatus::ReadyToShip->value,
                'note' => 'Pengiriman Biteship dibuat untuk pesanan ini.',
            ]);
        }
    }

    /**
     * Persist a sanitized Biteship API request/response record.
     * Sensitive headers/keys are never stored.
     */
    private function logApiCall(
        ?Shipment $shipment,
        Order $order,
        string $action,
        string $method,
        string $endpoint,
        ?int $httpStatus,
        bool $success,
        int $durationMs,
        ?array $requestPayload,
        ?array $responsePayload,
        ?string $errorMessage = null,
    ): void {
        try {
            ShipmentApiLog::create([
                'shipment_id' => $shipment?->id,
                'order_id' => $order->id,
                'branch_id' => $order->branch_id,
                'provider' => 'biteship',
                'action' => $action,
                'method' => $method,
                'endpoint' => $endpoint,
                'http_status' => $httpStatus,
                'is_success' => $success,
                'duration_ms' => max(0, $durationMs),
                'request_payload' => $requestPayload ? app(AuditLogService::class)->redact($requestPayload) : null,
                'response_payload' => $responsePayload ? app(AuditLogService::class)->redact($responsePayload) : null,
                'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 500) : null,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // API log failures must never disrupt shipment processing.
        }
    }
}
