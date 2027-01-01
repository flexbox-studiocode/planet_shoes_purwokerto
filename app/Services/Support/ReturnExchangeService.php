<?php

namespace App\Services\Support;

use App\Enums\InventoryMovementType;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\ReturnInspection;
use App\Models\ReturnItem;
use App\Models\ReturnPolicy;
use App\Models\ReturnRequest;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Full return and product exchange workflow with strict inventory safety:
 *  - Returned goods NEVER enter sellable stock before physical inspection is
 *    completed and approved (`is_resellable = true` + `restock_approved = true`).
 *  - Replacement variants for exchanges are stock-checked and reserved
 *    atomically in the same branch.
 *  - No automatic cash refund on the storefront; agreed/required refunds are
 *    recorded manually by an authorized Admin with audit log history.
 *  - Policy priority: Legal/consumer floor -> Central -> Category -> Branch -> Inspection.
 */
class ReturnExchangeService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Customer submits a return or exchange request linked to their order.
     *
     * @param  array{
     *   order_id: int,
     *   complaint_id?: ?int,
     *   type: string,
     *   reason_category: string,
     *   reason_detail: string,
     *   packaging_condition?: ?string,
     *   items: list<array{order_item_id: int, quantity: int, replacement_variant_id?: ?int}>
     * }  $data
     */
    public function createRequest(Customer $customer, array $data): ReturnRequest
    {
        $order = Order::query()
            ->with('items.variant.product')
            ->where('customer_id', $customer->id)
            ->find((int) $data['order_id']);

        if (! $order) {
            throw new DomainException('Pesanan tidak ditemukan di akun Anda.');
        }

        if (! $order->isPaid()) {
            throw new DomainException('Retur atau penukaran hanya dapat diajukan untuk pesanan yang sudah dibayar.');
        }

        $type = $data['type'] === ReturnRequest::TYPE_EXCHANGE ? ReturnRequest::TYPE_EXCHANGE : ReturnRequest::TYPE_RETURN;
        $itemsInput = $data['items'] ?? [];
        if ($itemsInput === []) {
            throw new DomainException('Pilih minimal satu produk untuk retur atau penukaran.');
        }

        $complaint = null;
        if (! empty($data['complaint_id'])) {
            $complaint = Complaint::query()
                ->where('customer_id', $customer->id)
                ->find((int) $data['complaint_id']);
            if (! $complaint) {
                throw new DomainException('Tiket pengaduan tidak ditemukan di akun Anda.');
            }
        }

        return DB::transaction(function () use ($customer, $order, $complaint, $type, $data, $itemsInput) {
            $firstOrderItem = OrderItem::query()->with('variant.product')->find((int) $itemsInput[0]['order_item_id']);
            $categoryId = $firstOrderItem?->variant?->product?->category_id;
            $policy = ReturnPolicy::resolveEffective($categoryId, $order->branch_id);

            $returnRequest = ReturnRequest::create([
                'request_number' => ReturnRequest::generateNumber(),
                'branch_id' => $order->branch_id,
                'customer_id' => $customer->id,
                'order_id' => $order->id,
                'complaint_id' => $complaint?->id,
                'return_policy_id' => $policy?->id,
                'type' => $type,
                'status' => ReturnRequest::STATUS_REQUESTED,
                'reason_category' => $data['reason_category'],
                'reason_detail' => trim($data['reason_detail']),
                'packaging_condition' => $data['packaging_condition'] ?? null,
            ]);

            $totalPriceDiffCents = 0;

            foreach ($itemsInput as $row) {
                $orderItem = $order->items->firstWhere('id', (int) $row['order_item_id']);
                if (! $orderItem) {
                    throw new DomainException('Produk tidak termasuk dalam pesanan tersebut.');
                }

                $qty = max(1, (int) ($row['quantity'] ?? 1));
                if ($qty > $orderItem->quantity) {
                    throw new DomainException('Jumlah retur melebihi jumlah pembelian untuk SKU '.$orderItem->sku.'.');
                }

                $replacementVariant = null;
                $replacementUnitCents = null;
                $diffCents = 0;
                $originalUnitCents = Money::toCents($orderItem->unit_price);

                if ($type === ReturnRequest::TYPE_EXCHANGE && ! empty($row['replacement_variant_id'])) {
                    $replacementVariant = ProductVariant::query()
                        ->with(['product', 'inventory'])
                        ->find((int) $row['replacement_variant_id']);

                    if (! $replacementVariant || ! $replacementVariant->is_active) {
                        throw new DomainException('Produk pengganti tidak tersedia.');
                    }

                    if ($order->branch_id !== null
                        && ($replacementVariant->branch_id ?? $replacementVariant->product?->branch_id) !== null
                        && (int) ($replacementVariant->branch_id ?? $replacementVariant->product?->branch_id) !== (int) $order->branch_id) {
                        throw new DomainException('Produk pengganti harus berasal dari cabang yang sama dengan pesanan.');
                    }

                    $replacementUnitCents = Money::toCents($replacementVariant->price);
                    $diffCents = ($replacementUnitCents - $originalUnitCents) * $qty;
                    $totalPriceDiffCents += $diffCents;
                }

                $returnItem = ReturnItem::create([
                    'return_request_id' => $returnRequest->id,
                    'order_item_id' => $orderItem->id,
                    'quantity' => $qty,
                    'replacement_variant_id' => $replacementVariant?->id,
                    'original_unit_price' => Money::fromCents($originalUnitCents),
                    'replacement_unit_price' => $replacementUnitCents !== null ? Money::fromCents($replacementUnitCents) : null,
                    'price_difference' => Money::fromCents($diffCents),
                ]);

                // Reserve replacement stock immediately for exchange items when selected.
                if ($replacementVariant) {
                    $reservation = $this->inventory->reserveForExchange(
                        variant: $replacementVariant,
                        quantity: $qty,
                        branchId: $order->branch_id ? (int) $order->branch_id : null,
                        referenceType: ReturnRequest::class,
                        referenceId: $returnRequest->id,
                        expiresAt: now()->addDays(7),
                    );
                    $returnItem->update(['replacement_reservation_id' => $reservation->id]);
                }
            }

            if ($totalPriceDiffCents !== 0) {
                $returnRequest->update(['price_difference' => Money::fromCents($totalPriceDiffCents)]);
            }

            $this->audit->record(
                action: 'return.requested',
                auditable: $returnRequest,
                actor: $customer,
                branchId: $order->branch_id ? (int) $order->branch_id : null,
                source: 'web',
                newValues: [
                    'request_number' => $returnRequest->request_number,
                    'type' => $type,
                    'order_number' => $order->order_number,
                    'price_difference' => (string) $returnRequest->fresh()->price_difference,
                ],
            );

            return $returnRequest->load(['items.orderItem', 'items.replacementVariant', 'order', 'policy']);
        });
    }

    /**
     * Admin approves a return/exchange request and provides return instructions.
     */
    public function approve(ReturnRequest $returnRequest, User $admin, string $instructions): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $admin, $instructions) {
            $locked = ReturnRequest::query()->lockForUpdate()->findOrFail($returnRequest->id);

            if (! in_array($locked->status, [ReturnRequest::STATUS_REQUESTED, ReturnRequest::STATUS_UNDER_REVIEW], true)) {
                throw new DomainException('Pengajuan ini tidak dapat disetujui dari status '.$locked->statusLabel().'.');
            }

            $old = $locked->status;
            $locked->update([
                'status' => ReturnRequest::STATUS_APPROVED,
                'return_instructions' => trim($instructions),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            $this->audit->record(
                action: 'return.approved',
                auditable: $locked,
                actor: $admin,
                branchId: $locked->branch_id ? (int) $locked->branch_id : null,
                source: 'admin',
                oldValues: ['status' => $old],
                newValues: ['status' => ReturnRequest::STATUS_APPROVED],
            );

            return $locked->fresh();
        });
    }

    /**
     * Admin rejects a return/exchange request and releases any reserved replacement stock.
     */
    public function reject(ReturnRequest $returnRequest, User $admin, string $reason): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $admin, $reason) {
            $locked = ReturnRequest::query()->with('items')->lockForUpdate()->findOrFail($returnRequest->id);

            if (in_array($locked->status, [ReturnRequest::STATUS_COMPLETED, ReturnRequest::STATUS_REJECTED, ReturnRequest::STATUS_CANCELLED], true)) {
                throw new DomainException('Pengajuan ini sudah berada pada status akhir.');
            }

            foreach ($locked->items as $item) {
                if ($item->replacement_reservation_id) {
                    $reservation = StockReservation::query()->find($item->replacement_reservation_id);
                    if ($reservation) {
                        $this->inventory->releaseReservation($reservation, 'Pengajuan penukaran ditolak: '.$reason, false, $admin);
                    }
                }
            }

            $old = $locked->status;
            $locked->update([
                'status' => ReturnRequest::STATUS_REJECTED,
                'rejection_reason' => trim($reason),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $this->audit->record(
                action: 'return.rejected',
                auditable: $locked,
                actor: $admin,
                branchId: $locked->branch_id ? (int) $locked->branch_id : null,
                source: 'admin',
                oldValues: ['status' => $old],
                newValues: ['status' => ReturnRequest::STATUS_REJECTED, 'reason' => $reason],
            );

            return $locked->fresh();
        });
    }

    /**
     * Branch confirms physical receipt of the returned item(s).
     * Stock is NOT restocked here — physical inspection is required first.
     */
    public function markReceived(ReturnRequest $returnRequest, User $admin, ?string $trackingNumber = null): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $admin, $trackingNumber) {
            $locked = ReturnRequest::query()->lockForUpdate()->findOrFail($returnRequest->id);

            if ($locked->status !== ReturnRequest::STATUS_APPROVED) {
                throw new DomainException('Barang hanya dapat ditandai diterima setelah pengajuan disetujui.');
            }

            $locked->update([
                'status' => ReturnRequest::STATUS_RECEIVED,
                'return_tracking_number' => $trackingNumber ?: $locked->return_tracking_number,
                'received_at' => now(),
            ]);

            $this->audit->record(
                action: 'return.received',
                auditable: $locked,
                actor: $admin,
                branchId: $locked->branch_id ? (int) $locked->branch_id : null,
                source: 'admin',
                newValues: ['status' => ReturnRequest::STATUS_RECEIVED, 'return_tracking_number' => $locked->return_tracking_number],
            );

            return $locked->fresh();
        });
    }

    /**
     * Record physical inspection results. Only when `is_resellable` AND
     * `restock_approved` are BOTH true are returned items restored to stock
     * (guarded by `restocked_at === null` so it can never restock twice).
     */
    public function inspect(ReturnRequest $returnRequest, User $admin, array $data): ReturnInspection
    {
        return DB::transaction(function () use ($returnRequest, $admin, $data) {
            $locked = ReturnRequest::query()->with('items.orderItem.variant')->lockForUpdate()->findOrFail($returnRequest->id);

            if (! in_array($locked->status, [ReturnRequest::STATUS_RECEIVED, ReturnRequest::STATUS_INSPECTED], true)) {
                throw new DomainException('Inspeksi fisik hanya dapat dilakukan setelah barang diterima cabang.');
            }

            $isResellable = (bool) ($data['is_resellable'] ?? false);
            $restockApproved = $isResellable && (bool) ($data['restock_approved'] ?? false);

            $inspection = ReturnInspection::create([
                'return_request_id' => $locked->id,
                'inspector_id' => $admin->id,
                'item_condition' => $data['item_condition'],
                'packaging_condition' => $data['packaging_condition'],
                'is_resellable' => $isResellable,
                'restock_approved' => $restockApproved,
                'decision' => $data['decision'],
                'notes' => $data['notes'] ?? null,
                'inspected_at' => now(),
            ]);

            if ($restockApproved) {
                foreach ($locked->items as $item) {
                    $item->update(['is_resellable' => true]);

                    if ($item->restocked_at !== null) {
                        continue; // Idempotent guard.
                    }

                    $variant = $item->orderItem?->variant;
                    if ($variant) {
                        $this->inventory->adjust(
                            variant: $variant,
                            delta: (int) $item->quantity,
                            type: InventoryMovementType::ReturnRestock,
                            actor: $admin,
                            reason: 'Restock hasil inspeksi retur '.$locked->request_number,
                            referenceType: ReturnRequest::class,
                            referenceId: $locked->id,
                        );
                        $item->update(['restocked_at' => now()]);
                    }
                }
            }

            $locked->update(['status' => ReturnRequest::STATUS_INSPECTED]);

            $this->audit->record(
                action: 'return.inspected',
                auditable: $locked,
                actor: $admin,
                branchId: $locked->branch_id ? (int) $locked->branch_id : null,
                source: 'admin',
                newValues: [
                    'item_condition' => $inspection->item_condition,
                    'is_resellable' => $isResellable,
                    'restock_approved' => $restockApproved,
                    'decision' => $inspection->decision,
                ],
            );

            return $inspection;
        });
    }

    /**
     * Complete a return/exchange after physical inspection.
     * For exchanges, commits reserved replacement stock and stores courier/tracking.
     * For manual refunds, records admin refund metadata (never auto-refunds).
     */
    public function complete(ReturnRequest $returnRequest, User $admin, array $data = []): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $admin, $data) {
            $locked = ReturnRequest::query()->with('items')->lockForUpdate()->findOrFail($returnRequest->id);

            if ($locked->status === ReturnRequest::STATUS_COMPLETED) {
                return $locked;
            }

            if ($locked->status !== ReturnRequest::STATUS_INSPECTED) {
                throw new DomainException('Pengajuan hanya dapat diselesaikan setelah inspeksi fisik selesai.');
            }

            if ($locked->isExchange()) {
                foreach ($locked->items as $item) {
                    if ($item->replacement_reservation_id) {
                        $reservation = StockReservation::query()->find($item->replacement_reservation_id);
                        if ($reservation) {
                            $this->inventory->commitExchangeReservation(
                                $reservation,
                                $admin,
                                'Pengiriman produk pengganti penukaran '.$locked->request_number,
                            );
                        }
                    }
                }

                $locked->exchange_courier = $data['exchange_courier'] ?? $locked->exchange_courier;
                $locked->exchange_tracking_number = $data['exchange_tracking_number'] ?? $locked->exchange_tracking_number;
                $locked->exchange_shipped_at = ! empty($data['exchange_tracking_number']) ? now() : $locked->exchange_shipped_at;
            }

            if (! empty($data['manual_refund_amount'])) {
                $locked->manual_refund_amount = $data['manual_refund_amount'];
                $locked->manual_refund_reference = $data['manual_refund_reference'] ?? null;
                $locked->manual_refund_note = $data['manual_refund_note'] ?? null;
                $locked->manual_refund_at = now();
            }

            $locked->status = ReturnRequest::STATUS_COMPLETED;
            $locked->completed_at = now();
            $locked->save();

            $this->audit->record(
                action: 'return.completed',
                auditable: $locked,
                actor: $admin,
                branchId: $locked->branch_id ? (int) $locked->branch_id : null,
                source: 'admin',
                newValues: [
                    'status' => ReturnRequest::STATUS_COMPLETED,
                    'exchange_tracking_number' => $locked->exchange_tracking_number,
                    'manual_refund_amount' => $locked->manual_refund_amount,
                ],
            );

            return $locked->fresh();
        });
    }
}
