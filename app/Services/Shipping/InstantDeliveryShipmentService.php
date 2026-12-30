<?php

namespace App\Services\Shipping;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Shipment;
use App\Models\ShipmentTrackingHistory;
use App\Models\User;
use App\Services\Mail\OrderEmailNotifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Operational state machine and shipment management for internal
 * Instant Planet Shoes (Purwokerto-only) deliveries.
 */
class InstantDeliveryShipmentService
{
    public const PROOF_DISK = 'local';

    public const PROOF_MAX_KB = 5120;

    /**
     * Valid server-enforced state transitions for internal instant deliveries.
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED_TRANSITIONS = [
        Shipment::INSTANT_PENDING => [
            Shipment::INSTANT_PREPARING,
            Shipment::INSTANT_COURIER_ASSIGNED,
            Shipment::INSTANT_CANCELLED,
        ],
        Shipment::INSTANT_PREPARING => [
            Shipment::INSTANT_COURIER_ASSIGNED,
            Shipment::INSTANT_PICKED_UP,
            Shipment::INSTANT_CANCELLED,
        ],
        Shipment::INSTANT_COURIER_ASSIGNED => [
            Shipment::INSTANT_PICKED_UP,
            Shipment::INSTANT_IN_TRANSIT,
            Shipment::INSTANT_FAILED,
            Shipment::INSTANT_CANCELLED,
        ],
        Shipment::INSTANT_PICKED_UP => [
            Shipment::INSTANT_IN_TRANSIT,
            Shipment::INSTANT_DELIVERED,
            Shipment::INSTANT_FAILED,
        ],
        Shipment::INSTANT_IN_TRANSIT => [
            Shipment::INSTANT_DELIVERED,
            Shipment::INSTANT_FAILED,
        ],
        Shipment::INSTANT_FAILED => [
            Shipment::INSTANT_PREPARING,
            Shipment::INSTANT_COURIER_ASSIGNED,
            Shipment::INSTANT_CANCELLED,
        ],
        Shipment::INSTANT_DELIVERED => [],
        Shipment::INSTANT_CANCELLED => [],
    ];

    public function __construct(private readonly OrderEmailNotifier $emails) {}

    public function isInstantOrder(Order $order): bool
    {
        return $order->shipping_service === InstantDeliveryProvider::SERVICE
            || $order->shipping_provider === 'planet-shoes-instant'
            || ($order->shipping_rate_snapshot['provider'] ?? null) === 'planet-shoes-instant';
    }

    /**
     * @return list<string>
     */
    public function allowedTransitions(?string $currentStatus): array
    {
        $status = $currentStatus ?: Shipment::INSTANT_PENDING;

        return self::ALLOWED_TRANSITIONS[$status] ?? [];
    }

    public function canTransition(?string $from, string $to): bool
    {
        $current = $from ?: Shipment::INSTANT_PENDING;
        if ($current === $to) {
            return true;
        }

        return in_array($to, $this->allowedTransitions($current), true);
    }

    /**
     * Ensure an internal shipment row exists for a Purwokerto Instant order.
     */
    public function ensureShipment(Order $order): Shipment
    {
        if (! $this->isInstantOrder($order)) {
            throw new \DomainException('Pesanan ini bukan pesanan Instant Planet Shoes.');
        }

        $purwokerto = Branch::query()->where('slug', Branch::PURWOKERTO)->first();
        if ($purwokerto && $order->branch_id !== null && (int) $order->branch_id !== (int) $purwokerto->id) {
            throw new \DomainException('Instant Planet Shoes hanya berlaku untuk cabang Purwokerto.');
        }

        $existing = $order->shipment()->first();
        if ($existing) {
            return $existing;
        }

        return Shipment::create([
            'order_id' => $order->id,
            'branch_id' => $order->branch_id ?? $purwokerto?->id,
            'origin_snapshot' => $purwokerto?->shippingOrigin(),
            'provider' => 'planet-shoes-instant',
            'service' => InstantDeliveryProvider::SERVICE,
            'courier_code' => 'instant',
            'courier_name' => 'Instant Planet Shoes',
            'courier_service_code' => 'instant',
            'courier_service_name' => 'Instant Planet Shoes',
            'shipping_status' => Shipment::INSTANT_PENDING,
            'shipping_fee' => 0,
            'creation_status' => Shipment::CREATION_MANUAL,
        ]);
    }

    /**
     * Server-validated operational transition + courier assignment + notes + optional handover proof.
     *
     * @param  array{
     *   status: string,
     *   assigned_courier_name?: ?string,
     *   assigned_courier_phone?: ?string,
     *   note?: ?string
     * }  $data
     */
    public function transition(Order $order, User $actor, array $data, ?UploadedFile $handoverProof = null): Shipment
    {
        if (! $this->isInstantOrder($order)) {
            throw new \DomainException('Pesanan ini bukan pesanan Instant Planet Shoes.');
        }

        $targetStatus = (string) ($data['status'] ?? '');
        if (! array_key_exists($targetStatus, Shipment::INSTANT_STATUS_LABELS)) {
            throw new \DomainException('Status pengiriman Instant tidak valid.');
        }

        $storedProofPath = null;
        $storedProofMime = null;
        $storedProofOriginal = null;

        if ($handoverProof) {
            $ext = strtolower((string) ($handoverProof->extension() ?: $handoverProof->getClientOriginalExtension() ?: 'jpg'));
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $ext = 'jpg';
            }
            $storedProofPath = $handoverProof->storeAs(
                'instant-handover-proofs/'.$order->id,
                'proof-'.Str::lower(Str::random(12)).'.'.$ext,
                self::PROOF_DISK,
            );
            if (! $storedProofPath) {
                throw new \DomainException('Gagal menyimpan bukti serah terima.');
            }
            $storedProofMime = $handoverProof->getMimeType() ?: 'image/jpeg';
            $storedProofOriginal = $handoverProof->getClientOriginalName();
        }

        $shouldNotifyShipped = false;
        $previousProofToDelete = null;

        try {
            $shipment = DB::transaction(function () use (
                $order,
                $actor,
                $data,
                $targetStatus,
                $storedProofPath,
                $storedProofMime,
                $storedProofOriginal,
                &$shouldNotifyShipped,
                &$previousProofToDelete
            ) {
                $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
                $shipment = $this->ensureShipment($lockedOrder);
                $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

                $currentStatus = $shipment->shipping_status ?: Shipment::INSTANT_PENDING;
                if (! $this->canTransition($currentStatus, $targetStatus)) {
                    throw new \DomainException(sprintf(
                        'Transisi status dari "%s" ke "%s" tidak diperbolehkan.',
                        Shipment::INSTANT_STATUS_LABELS[$currentStatus] ?? $currentStatus,
                        Shipment::INSTANT_STATUS_LABELS[$targetStatus] ?? $targetStatus,
                    ));
                }

                $courierName = array_key_exists('assigned_courier_name', $data)
                    ? (filled($data['assigned_courier_name']) ? trim((string) $data['assigned_courier_name']) : null)
                    : $shipment->assigned_courier_name;
                $courierPhone = array_key_exists('assigned_courier_phone', $data)
                    ? (filled($data['assigned_courier_phone']) ? trim((string) $data['assigned_courier_phone']) : null)
                    : $shipment->assigned_courier_phone;

                if (in_array($targetStatus, [Shipment::INSTANT_COURIER_ASSIGNED, Shipment::INSTANT_PICKED_UP, Shipment::INSTANT_IN_TRANSIT], true) && blank($courierName)) {
                    throw new \DomainException('Nama petugas pengantar wajib diisi sebelum status '.$targetStatus.'.');
                }

                $updates = [
                    'shipping_status' => $targetStatus,
                    'assigned_courier_name' => $courierName,
                    'assigned_courier_phone' => $courierPhone,
                    'driver_name' => $courierName,
                    'driver_phone' => $courierPhone,
                    'notes' => array_key_exists('note', $data) && filled($data['note'])
                        ? trim((string) $data['note'])
                        : $shipment->notes,
                ];

                if (in_array($targetStatus, [Shipment::INSTANT_PICKED_UP, Shipment::INSTANT_IN_TRANSIT], true) && $shipment->shipped_at === null) {
                    $updates['shipped_at'] = now();
                }

                if ($targetStatus === Shipment::INSTANT_DELIVERED) {
                    $updates['delivered_at'] = $shipment->delivered_at ?? now();
                    $updates['handover_at'] = now();
                }

                if ($storedProofPath !== null) {
                    if ($shipment->handover_proof_path && $shipment->handover_proof_path !== $storedProofPath) {
                        $previousProofToDelete = $shipment->handover_proof_path;
                    }
                    $updates['handover_proof_path'] = $storedProofPath;
                    $updates['handover_proof_mime'] = $storedProofMime;
                    $updates['handover_proof_original_name'] = $storedProofOriginal;
                }

                $shipment->update($updates);

                $noteText = trim((string) ($data['note'] ?? ''));
                $defaultNote = Shipment::INSTANT_STATUS_LABELS[$targetStatus];
                if ($courierName && $targetStatus === Shipment::INSTANT_COURIER_ASSIGNED) {
                    $defaultNote .= ' (Petugas: '.$courierName.')';
                }

                ShipmentTrackingHistory::create([
                    'shipment_id' => $shipment->id,
                    'actor_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'status' => $targetStatus,
                    'note' => $noteText !== '' ? $noteText : $defaultNote,
                    'service_type' => InstantDeliveryProvider::SERVICE,
                    'location' => 'Planet Shoes Purwokerto',
                    'occurred_at' => now(),
                ]);

                // Sync parent paid order status forward cleanly
                if ($lockedOrder->isPaid()) {
                    $fromOrderStatus = $lockedOrder->order_status;
                    $nextOrderStatus = match ($targetStatus) {
                        Shipment::INSTANT_PREPARING, Shipment::INSTANT_COURIER_ASSIGNED => $fromOrderStatus === OrderStatus::Processing ? OrderStatus::ReadyToShip : null,
                        Shipment::INSTANT_PICKED_UP, Shipment::INSTANT_IN_TRANSIT => in_array($fromOrderStatus, [OrderStatus::Processing, OrderStatus::ReadyToShip], true) ? OrderStatus::Shipped : null,
                        Shipment::INSTANT_DELIVERED => in_array($fromOrderStatus, [OrderStatus::Processing, OrderStatus::ReadyToShip, OrderStatus::Shipped], true) ? OrderStatus::Completed : null,
                        default => null,
                    };

                    if ($nextOrderStatus !== null && $nextOrderStatus !== $fromOrderStatus) {
                        $lockedOrder->update(['order_status' => $nextOrderStatus]);
                        OrderStatusHistory::create([
                            'order_id' => $lockedOrder->id,
                            'from_status' => $fromOrderStatus->value,
                            'to_status' => $nextOrderStatus->value,
                            'changed_by' => $actor->id,
                            'note' => 'Instant Planet Shoes: '.($noteText !== '' ? $noteText : Shipment::INSTANT_STATUS_LABELS[$targetStatus]),
                        ]);

                        if ($nextOrderStatus === OrderStatus::Shipped) {
                            $shouldNotifyShipped = true;
                        }
                    }
                }

                return $shipment->fresh(['trackingHistories']);
            });
        } catch (\Throwable $exception) {
            if ($storedProofPath !== null) {
                Storage::disk(self::PROOF_DISK)->delete($storedProofPath);
            }

            throw $exception;
        }

        if ($previousProofToDelete !== null) {
            Storage::disk(self::PROOF_DISK)->delete($previousProofToDelete);
        }

        if ($shouldNotifyShipped) {
            $this->emails->shipped($order->fresh(), $shipment);
        }

        return $shipment;
    }
}
