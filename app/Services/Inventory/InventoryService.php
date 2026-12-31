<?php

namespace App\Services\Inventory;

use App\Enums\InventoryMovementType;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InventoryService
{
    /**
     * Adjust physical on-hand stock and record an audit movement.
     */
    public function adjust(
        ProductVariant $variant,
        int $delta,
        InventoryMovementType $type,
        ?User $actor = null,
        ?string $reason = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): InventoryMovement {
        return DB::transaction(function () use ($variant, $delta, $type, $actor, $reason, $referenceType, $referenceId) {
            $inventory = $this->lockInventory($variant);

            $before = (int) $inventory->quantity_on_hand;
            $after = $before + $delta;

            if ($after < 0) {
                throw new RuntimeException('Stok tidak boleh negatif untuk SKU '.$variant->sku.'.');
            }

            if ($after < (int) $inventory->quantity_reserved) {
                throw new RuntimeException('Stok tidak boleh lebih kecil dari jumlah yang sedang direservasi ('.$inventory->quantity_reserved.') untuk SKU '.$variant->sku.'.');
            }

            $inventory->update(['quantity_on_hand' => $after]);

            $movement = InventoryMovement::create([
                'branch_id' => $inventory->branch_id ?? $variant->branch_id ?? $variant->product?->branch_id,
                'product_variant_id' => $variant->id,
                'movement_type' => $type->value,
                'quantity_delta' => $delta,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'reason' => $reason,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'created_by' => $actor?->id,
            ]);

            app(AuditLogService::class)->record(
                action: 'inventory.adjusted',
                auditable: $inventory,
                actor: $actor,
                branchId: $inventory->branch_id ? (int) $inventory->branch_id : null,
                source: $actor ? 'admin' : 'system',
                oldValues: ['quantity_on_hand' => $before],
                newValues: ['quantity_on_hand' => $after],
                metadata: [
                    'sku' => $variant->sku,
                    'movement_type' => $type->value,
                    'delta' => $delta,
                    'reason' => $reason,
                ],
            );

            return $movement;
        });
    }

    /**
     * Atomically reserve stock for every line of a newly created order.
     * Uses row-level locks in deterministic variant_id order to prevent
     * deadlocks and concurrent overselling of the last item.
     */
    public function reserveForOrder(Order $order, ?Carbon $expiresAt = null): void
    {
        DB::transaction(function () use ($order, $expiresAt) {
            $order->loadMissing('items');

            $grouped = $order->items
                ->filter(fn ($item) => $item->product_variant_id !== null)
                ->groupBy('product_variant_id')
                ->sortKeys();

            foreach ($grouped as $variantId => $items) {
                $qty = (int) $items->sum('quantity');
                if ($qty <= 0) {
                    continue;
                }

                $variant = ProductVariant::query()->find($variantId);
                if (! $variant) {
                    throw new DomainException('Varian produk tidak ditemukan saat reservasi stok.');
                }

                // Skip duplicate reservation if already reserved for this order+variant.
                $existing = StockReservation::query()
                    ->where('order_id', $order->id)
                    ->where('product_variant_id', $variant->id)
                    ->where('source', StockReservation::SOURCE_ORDER)
                    ->where('status', StockReservation::STATUS_RESERVED)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    continue;
                }

                $inventory = Inventory::query()
                    ->where('product_variant_id', $variant->id)
                    ->lockForUpdate()
                    ->first();

                $available = $inventory ? max(0, (int) $inventory->quantity_on_hand - (int) $inventory->quantity_reserved) : 0;

                if (! $inventory || $available < $qty) {
                    throw new DomainException('Stok tidak mencukupi untuk SKU '.$variant->sku.'. Tersedia: '.$available.'.');
                }

                $inventory->increment('quantity_reserved', $qty);

                $reservation = StockReservation::create([
                    'order_id' => $order->id,
                    'branch_id' => $order->branch_id ?? $inventory->branch_id,
                    'product_variant_id' => $variant->id,
                    'quantity' => $qty,
                    'status' => StockReservation::STATUS_RESERVED,
                    'source' => StockReservation::SOURCE_ORDER,
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'expires_at' => $expiresAt ?? $order->payment_deadline_at,
                ]);

                InventoryMovement::create([
                    'branch_id' => $order->branch_id ?? $inventory->branch_id,
                    'product_variant_id' => $variant->id,
                    'movement_type' => InventoryMovementType::OrderReservation->value,
                    'quantity_delta' => 0,
                    'quantity_before' => $inventory->quantity_on_hand,
                    'quantity_after' => $inventory->quantity_on_hand,
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'reason' => 'Reservasi '.$qty.' unit untuk order '.$order->order_number,
                ]);

                app(AuditLogService::class)->record(
                    action: 'inventory.reserved',
                    auditable: $reservation,
                    actor: null,
                    branchId: $order->branch_id ? (int) $order->branch_id : null,
                    source: 'web',
                    newValues: [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'sku' => $variant->sku,
                        'quantity' => $qty,
                        'expires_at' => ($expiresAt ?? $order->payment_deadline_at)?->toIso8601String(),
                    ],
                );
            }
        });
    }

    /**
     * Reserve replacement stock for an exchange request.
     */
    public function reserveForExchange(
        ProductVariant $variant,
        int $quantity,
        ?int $branchId,
        string $referenceType,
        int $referenceId,
        ?Carbon $expiresAt = null,
        ?User $actor = null,
    ): StockReservation {
        if ($quantity <= 0) {
            throw new DomainException('Jumlah reservasi penukaran harus lebih dari 0.');
        }

        return DB::transaction(function () use ($variant, $quantity, $branchId, $referenceType, $referenceId, $expiresAt, $actor) {
            $inventory = Inventory::query()
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $available = $inventory ? max(0, (int) $inventory->quantity_on_hand - (int) $inventory->quantity_reserved) : 0;

            if (! $inventory || $available < $quantity) {
                throw new DomainException('Stok produk pengganti tidak mencukupi untuk SKU '.$variant->sku.'.');
            }

            $inventory->increment('quantity_reserved', $quantity);

            $reservation = StockReservation::create([
                'order_id' => null,
                'branch_id' => $branchId ?? $inventory->branch_id,
                'product_variant_id' => $variant->id,
                'quantity' => $quantity,
                'status' => StockReservation::STATUS_RESERVED,
                'source' => StockReservation::SOURCE_EXCHANGE,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'expires_at' => $expiresAt,
            ]);

            InventoryMovement::create([
                'branch_id' => $branchId ?? $inventory->branch_id,
                'product_variant_id' => $variant->id,
                'movement_type' => InventoryMovementType::ExchangeReservation->value,
                'quantity_delta' => 0,
                'quantity_before' => $inventory->quantity_on_hand,
                'quantity_after' => $inventory->quantity_on_hand,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => 'Reservasi penukaran '.$quantity.' unit untuk SKU '.$variant->sku,
                'created_by' => $actor?->id,
            ]);

            return $reservation;
        });
    }

    /**
     * Commit a reserved exchange item once shipped/approved (deduct once).
     */
    public function commitExchangeReservation(StockReservation $reservation, ?User $actor = null, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($reservation, $actor, $reason) {
            $locked = StockReservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($locked->status === StockReservation::STATUS_COMMITTED) {
                return false;
            }

            if ($locked->status !== StockReservation::STATUS_RESERVED) {
                throw new DomainException('Reservasi penukaran tidak lagi aktif.');
            }

            $inventory = Inventory::query()
                ->where('product_variant_id', $locked->product_variant_id)
                ->lockForUpdate()
                ->first();

            if (! $inventory || $inventory->quantity_on_hand < $locked->quantity) {
                throw new RuntimeException('Stok fisik tidak mencukupi untuk commit penukaran.');
            }

            $before = (int) $inventory->quantity_on_hand;
            $after = $before - $locked->quantity;
            $newReserved = max(0, (int) $inventory->quantity_reserved - $locked->quantity);

            $inventory->update([
                'quantity_on_hand' => $after,
                'quantity_reserved' => $newReserved,
            ]);

            $locked->update([
                'status' => StockReservation::STATUS_COMMITTED,
                'committed_at' => now(),
            ]);

            InventoryMovement::create([
                'branch_id' => $locked->branch_id ?? $inventory->branch_id,
                'product_variant_id' => $locked->product_variant_id,
                'movement_type' => InventoryMovementType::ExchangeDeduction->value,
                'quantity_delta' => -$locked->quantity,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'reference_type' => $locked->reference_type,
                'reference_id' => $locked->reference_id,
                'reason' => $reason ?: 'Pengurangan stok produk pengganti penukaran',
                'created_by' => $actor?->id,
            ]);

            return true;
        });
    }

    /**
     * Release a single exchange reservation.
     */
    public function releaseReservation(StockReservation $reservation, string $reason, bool $expired = false, ?User $actor = null): bool
    {
        return DB::transaction(function () use ($reservation, $reason, $expired, $actor) {
            $locked = StockReservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($locked->status !== StockReservation::STATUS_RESERVED) {
                return false;
            }

            $inventory = Inventory::query()
                ->where('product_variant_id', $locked->product_variant_id)
                ->lockForUpdate()
                ->first();

            if ($inventory) {
                $inventory->update([
                    'quantity_reserved' => max(0, (int) $inventory->quantity_reserved - $locked->quantity),
                ]);

                InventoryMovement::create([
                    'branch_id' => $locked->branch_id ?? $inventory->branch_id,
                    'product_variant_id' => $locked->product_variant_id,
                    'movement_type' => $locked->source === StockReservation::SOURCE_EXCHANGE
                        ? InventoryMovementType::ExchangeRelease->value
                        : InventoryMovementType::OrderReservationRelease->value,
                    'quantity_delta' => 0,
                    'quantity_before' => $inventory->quantity_on_hand,
                    'quantity_after' => $inventory->quantity_on_hand,
                    'reference_type' => $locked->reference_type,
                    'reference_id' => $locked->reference_id,
                    'reason' => $reason,
                    'created_by' => $actor?->id,
                ]);
            }

            $locked->update([
                'status' => $expired ? StockReservation::STATUS_EXPIRED : StockReservation::STATUS_RELEASED,
                'released_at' => now(),
                'release_reason' => mb_substr($reason, 0, 255),
            ]);

            return true;
        });
    }

    /**
     * Commit stock deduction for a paid order EXACTLY ONCE.
     * Consumes active stock reservations when present; otherwise falls back to
     * direct atomic deduction for legacy/unreserved orders.
     */
    public function deductForPaidOrder(Order $order, ?User $actor = null): bool
    {
        return DB::transaction(function () use ($order, $actor) {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            // Idempotency guard: never deduct stock twice for the same order.
            if ($lockedOrder->stock_committed_at !== null) {
                return false;
            }

            $alreadyDeducted = InventoryMovement::query()
                ->where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('movement_type', InventoryMovementType::OrderDeduction->value)
                ->exists();

            if ($alreadyDeducted) {
                $lockedOrder->update(['stock_committed_at' => now()]);

                return false;
            }

            $reservations = StockReservation::query()
                ->where('order_id', $lockedOrder->id)
                ->where('source', StockReservation::SOURCE_ORDER)
                ->where('status', StockReservation::STATUS_RESERVED)
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get();

            if ($reservations->isNotEmpty()) {
                foreach ($reservations as $reservation) {
                    $inventory = Inventory::query()
                        ->where('product_variant_id', $reservation->product_variant_id)
                        ->lockForUpdate()
                        ->first();

                    if (! $inventory || (int) $inventory->quantity_on_hand < $reservation->quantity) {
                        throw new RuntimeException('Stok tidak mencukupi saat commit reservasi untuk order '.$lockedOrder->order_number.'.');
                    }

                    $before = (int) $inventory->quantity_on_hand;
                    $after = $before - $reservation->quantity;
                    $newReserved = max(0, (int) $inventory->quantity_reserved - $reservation->quantity);

                    $inventory->update([
                        'quantity_on_hand' => $after,
                        'quantity_reserved' => $newReserved,
                    ]);

                    $reservation->update([
                        'status' => StockReservation::STATUS_COMMITTED,
                        'committed_at' => now(),
                    ]);

                    InventoryMovement::create([
                        'branch_id' => $lockedOrder->branch_id ?? $inventory->branch_id,
                        'product_variant_id' => $reservation->product_variant_id,
                        'movement_type' => InventoryMovementType::OrderDeduction->value,
                        'quantity_delta' => -$reservation->quantity,
                        'quantity_before' => $before,
                        'quantity_after' => $after,
                        'reference_type' => Order::class,
                        'reference_id' => $lockedOrder->id,
                        'reason' => 'Commit stok pembayaran terverifikasi untuk order '.$lockedOrder->order_number,
                        'created_by' => $actor?->id,
                    ]);
                }
            } else {
                // Legacy/direct path: order was placed without reservations.
                $lockedOrder->loadMissing('items');

                foreach ($lockedOrder->items->sortBy('product_variant_id') as $item) {
                    if (! $item->product_variant_id) {
                        continue;
                    }

                    $inventory = Inventory::query()
                        ->where('product_variant_id', $item->product_variant_id)
                        ->lockForUpdate()
                        ->first();

                    if (! $inventory || (int) $inventory->quantity_on_hand < $item->quantity) {
                        throw new RuntimeException('Stok tidak mencukupi untuk SKU '.$item->sku.' saat pembayaran diverifikasi.');
                    }

                    $before = (int) $inventory->quantity_on_hand;
                    $after = $before - $item->quantity;

                    $inventory->update(['quantity_on_hand' => $after]);

                    InventoryMovement::create([
                        'branch_id' => $lockedOrder->branch_id ?? $inventory->branch_id,
                        'product_variant_id' => $item->product_variant_id,
                        'movement_type' => InventoryMovementType::OrderDeduction->value,
                        'quantity_delta' => -$item->quantity,
                        'quantity_before' => $before,
                        'quantity_after' => $after,
                        'reference_type' => Order::class,
                        'reference_id' => $lockedOrder->id,
                        'reason' => 'Pembayaran terverifikasi untuk order '.$lockedOrder->order_number,
                        'created_by' => $actor?->id,
                    ]);
                }
            }

            $lockedOrder->update(['stock_committed_at' => now()]);

            app(AuditLogService::class)->record(
                action: 'inventory.committed',
                auditable: $lockedOrder,
                actor: $actor,
                branchId: $lockedOrder->branch_id ? (int) $lockedOrder->branch_id : null,
                source: $actor ? 'admin' : 'system',
                newValues: [
                    'order_number' => $lockedOrder->order_number,
                    'reservations_committed' => $reservations->count(),
                ],
            );

            return true;
        });
    }

    /**
     * Release every active reservation belonging to an order (cancel or expire).
     */
    public function releaseReservationsForOrder(
        Order $order,
        string $reason = 'Order dibatalkan.',
        bool $expired = false,
        ?User $actor = null,
    ): int {
        return DB::transaction(function () use ($order, $reason, $expired, $actor) {
            $reservations = StockReservation::query()
                ->where('order_id', $order->id)
                ->where('source', StockReservation::SOURCE_ORDER)
                ->where('status', StockReservation::STATUS_RESERVED)
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get();

            $releasedCount = 0;

            foreach ($reservations as $reservation) {
                $inventory = Inventory::query()
                    ->where('product_variant_id', $reservation->product_variant_id)
                    ->lockForUpdate()
                    ->first();

                if ($inventory) {
                    $inventory->update([
                        'quantity_reserved' => max(0, (int) $inventory->quantity_reserved - $reservation->quantity),
                    ]);

                    InventoryMovement::create([
                        'branch_id' => $order->branch_id ?? $inventory->branch_id,
                        'product_variant_id' => $reservation->product_variant_id,
                        'movement_type' => InventoryMovementType::OrderReservationRelease->value,
                        'quantity_delta' => 0,
                        'quantity_before' => $inventory->quantity_on_hand,
                        'quantity_after' => $inventory->quantity_on_hand,
                        'reference_type' => Order::class,
                        'reference_id' => $order->id,
                        'reason' => $reason,
                        'created_by' => $actor?->id,
                    ]);
                }

                $reservation->update([
                    'status' => $expired ? StockReservation::STATUS_EXPIRED : StockReservation::STATUS_RELEASED,
                    'released_at' => now(),
                    'release_reason' => mb_substr($reason, 0, 255),
                ]);

                $releasedCount++;
            }

            if ($releasedCount > 0) {
                app(AuditLogService::class)->record(
                    action: $expired ? 'inventory.reservation_expired' : 'inventory.reservation_released',
                    auditable: $order,
                    actor: $actor,
                    branchId: $order->branch_id ? (int) $order->branch_id : null,
                    source: $actor ? 'admin' : 'system',
                    metadata: [
                        'order_number' => $order->order_number,
                        'released_count' => $releasedCount,
                        'reason' => $reason,
                    ],
                );
            }

            return $releasedCount;
        });
    }

    /**
     * Available (sellable) stock: physical on-hand minus active reservations.
     */
    public function availableFor(ProductVariant $variant, ?int $branchId = null): int
    {
        $inventory = Inventory::query()
            ->where('product_variant_id', $variant->id)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->first();

        if (! $inventory) {
            return 0;
        }

        return max(0, (int) $inventory->quantity_on_hand - (int) $inventory->quantity_reserved);
    }

    private function lockInventory(ProductVariant $variant): Inventory
    {
        $inventory = Inventory::query()
            ->where('product_variant_id', $variant->id)
            ->lockForUpdate()
            ->first();

        if (! $inventory) {
            $inventory = Inventory::create([
                'branch_id' => $variant->branch_id ?? $variant->product?->branch_id,
                'product_variant_id' => $variant->id,
                'quantity_on_hand' => 0,
                'quantity_reserved' => 0,
            ]);
            $inventory = Inventory::query()->lockForUpdate()->findOrFail($inventory->id);
        }

        return $inventory;
    }
}
