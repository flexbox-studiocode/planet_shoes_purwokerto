<?php

namespace App\Services\Inventory;

use App\Enums\InventoryMovementType;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InventoryService
{
    /**
     * Adjust global stock and record an audit movement. Must run in a transaction.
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
            $inventory = Inventory::query()
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            if (! $inventory) {
                $inventory = Inventory::create([
                    'branch_id' => $variant->branch_id ?? $variant->product?->branch_id,
                    'product_variant_id' => $variant->id,
                    'quantity_on_hand' => 0,
                ]);
                $inventory = Inventory::query()->lockForUpdate()->findOrFail($inventory->id);
            }

            $before = $inventory->quantity_on_hand;
            $after = $before + $delta;

            if ($after < 0) {
                throw new RuntimeException('Stok tidak boleh negatif untuk SKU '.$variant->sku.'.');
            }

            $inventory->update(['quantity_on_hand' => $after]);

            return InventoryMovement::create([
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
        });
    }

    /**
     * Deduct stock once a payment is verified. No reservation is applied at checkout.
     */
    public function deductForPaidOrder(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order->loadMissing('items');

            foreach ($order->items as $item) {
                if (! $item->product_variant_id) {
                    continue;
                }

                $variant = ProductVariant::query()->find($item->product_variant_id);
                if (! $variant) {
                    continue;
                }

                $inventory = Inventory::query()
                    ->where('product_variant_id', $variant->id)
                    ->lockForUpdate()
                    ->first();

                if (! $inventory || $inventory->quantity_on_hand < $item->quantity) {
                    throw new RuntimeException('Stok tidak mencukupi untuk SKU '.$item->sku.' saat pembayaran diverifikasi.');
                }

                $inventory->decrement('quantity_on_hand', $item->quantity);

                InventoryMovement::create([
                    'branch_id' => $order->branch_id ?? $inventory->branch_id,
                    'product_variant_id' => $variant->id,
                    'movement_type' => InventoryMovementType::OrderDeduction->value,
                    'quantity_delta' => -$item->quantity,
                    'quantity_before' => $inventory->quantity_on_hand + $item->quantity,
                    'quantity_after' => $inventory->quantity_on_hand,
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'reason' => 'Pembayaran terverifikasi untuk order '.$order->order_number,
                ]);
            }
        });
    }

    public function availableFor(ProductVariant $variant, ?int $branchId = null): int
    {
        return (int) Inventory::query()
            ->where('product_variant_id', $variant->id)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->value('quantity_on_hand');
    }
}
