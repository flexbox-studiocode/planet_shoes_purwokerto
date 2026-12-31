<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryService;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Member\LoyaltyPointService;
use App\Services\Payment\DoitPaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Single domain entry point for cancelling an order and keeping the
 * order_status + payment_status pair consistent.
 *
 * Rules enforced here (Milestone 2):
 *  - Only an unpaid order can be cancelled through this path.
 *  - A paid order MUST go through the refund flow; cancelling is refused.
 *  - Cancelling an unpaid order:
 *      * sets order_status = cancelled, records reason + actor;
 *      * sets every still-pending payment to `cancelled` (pending/expired
 *        mapping) so the payment badge never keeps showing "Menunggu pembayaran";
 *      * cancels a still-pending DOIT invoice (best effort, never blocks
 *        the cancellation if the provider call fails);
 *      * releases any stock reservation (no-op unless reservations exist);
 *      * appends an immutable OrderStatusHistory row.
 *  - A late `paid` webhook for an already-cancelled order is NOT resurrected
 *    here — PaymentService handles that (records late_paid + flags).
 */
class OrderCancellationService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly OrderEmailNotifier $emails,
    ) {}

    /**
     * Reason why an order may NOT be cancelled, or null when it may.
     */
    public function blockReason(Order $order): ?string
    {
        if ($order->isPaid()) {
            return 'Pesanan sudah dibayar. Gunakan alur refund untuk membatalkan pesanan yang sudah lunas.';
        }

        if ($order->order_status === OrderStatus::Completed) {
            return 'Pesanan yang sudah selesai tidak dapat dibatalkan.';
        }

        if ($order->order_status === OrderStatus::Cancelled) {
            return 'Pesanan sudah dibatalkan.';
        }

        if ($order->order_status === OrderStatus::Expired) {
            return 'Pesanan sudah kedaluwarsa.';
        }

        return null;
    }

    /**
     * Cancel an unpaid order atomically.
     *
     * @return array{ok: bool, message: string, provider_cancelled: bool}
     */
    public function cancel(Order $order, ?User $actor, ?string $reason = null): array
    {
        $reason = trim((string) $reason) ?: 'Pesanan dibatalkan.';

        $providerPayments = [];
        $result = DB::transaction(function () use ($order, $actor, $reason, &$providerPayments) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $block = $this->blockReason($locked);
            if ($block !== null) {
                return ['ok' => false, 'message' => $block, 'provider_cancelled' => false];
            }

            $fromStatus = $locked->order_status;

            // Mark the order cancelled BEFORE touching payments so any webhook
            // racing us will see the cancelled order and follow the late-paid path.
            $locked->update(['order_status' => OrderStatus::Cancelled]);

            // Pending payments no longer have a live instruction. Map them to
            // `cancelled`, except a payment that already expired (leave as
            // expired — it's already terminal and carries real provider truth).
            $pending = $locked->payments()
                ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::UnderReview])
                ->lockForUpdate()
                ->get();

            foreach ($pending as $payment) {
                $payment->update([
                    'status' => PaymentStatus::Cancelled,
                    'metadata' => array_merge($payment->metadata ?? [], array_filter([
                        'cancelled_at' => now()->toIso8601String(),
                        'cancelled_reason' => $reason,
                        'cancelled_by' => $actor?->id,
                    ], fn ($v) => $v !== null)),
                ]);

                // Collect DOIT invoices to cancel after the transaction commits
                // (network call must not hold row locks).
                if ($payment->provider === 'doit'
                    && filled($payment->metadata['doit_payment_id'] ?? null)) {
                    $providerPayments[] = $payment->metadata['doit_payment_id'];
                }
            }

            // Order-level payment_status: if there is no paid payment, reflect the
            // cancellation on the order as well so the pair is consistent.
            // If some earlier payment did reach `paid` but the order is being
            // cancelled, we still flip the *order* payment_status to reflect the
            // most recent pending->cancelled reality only when nothing is paid.
            if ($locked->payment_status !== PaymentStatus::Paid) {
                $locked->update(['payment_status' => PaymentStatus::Cancelled]);
            }

            $locked->histories()->create([
                'from_status' => $fromStatus->value,
                'to_status' => OrderStatus::Cancelled->value,
                'note' => $reason,
                'changed_by' => $actor?->id,
            ]);

            // Release any active stock reservations inside the same transaction.
            $this->releaseReservations($locked, $reason, $actor);

            app(AuditLogService::class)->record(
                action: 'order.cancelled',
                auditable: $locked,
                actor: $actor,
                branchId: $locked->branch_id ? (int) $locked->branch_id : null,
                source: $actor ? 'admin' : 'web',
                oldValues: ['order_status' => $fromStatus->value],
                newValues: ['order_status' => OrderStatus::Cancelled->value],
                metadata: ['reason' => $reason],
            );

            // Return redeemed points and reverse any earned points if present.
            $loyalty = app(LoyaltyPointService::class);
            $loyalty->refundRedeemedPoints($locked);
            $loyalty->reverseEarnedPoints($locked, 'pesanan dibatalkan');

            return ['ok' => true, 'message' => 'Pesanan dibatalkan.', 'provider_cancelled' => false];
        });

        if (! $result['ok']) {
            return $result;
        }

        // Best-effort: cancel the still-pending DOIT invoices. A provider failure
        // NEVER undoes the cancellation — DOIT will expire them naturally and
        // the late-paid webhook is handled by PaymentService.
        $providerCancelled = false;
        if ($providerPayments !== []) {
            $gateway = app(DoitPaymentGateway::class);
            if ($gateway->isConfigured()) {
                foreach ($providerPayments as $doitId) {
                    try {
                        $gateway->cancelInvoice($doitId);
                        $providerCancelled = true;
                    } catch (Throwable $exception) {
                        Log::warning('Gagal membatalkan invoice DOIT saat pembatalan order', [
                            'order_id' => $order->id,
                            'error' => class_basename($exception).': '.$exception->getMessage(),
                        ]);
                    }
                }
            }
        }

        // Notify customer (never blocks the cancellation).
        try {
            $this->emails->orderCancelled($order->fresh(), $reason);
        } catch (Throwable $exception) {
            Log::warning('Gagal mengirim email pembatalan pesanan', [
                'order_id' => $order->id,
                'error' => class_basename($exception),
            ]);
        }

        return [
            'ok' => true,
            'message' => 'Pesanan dibatalkan.',
            'provider_cancelled' => $providerCancelled,
        ];
    }

    /**
     * Stock reservation release seam. No reservation table exists today, so
     * this is intentionally a no-op — kept so paid-order stock deduction and
     * future reservations have a single place to live.
     */
    private function releaseReservations(Order $order, string $reason, ?User $actor = null): void
    {
        $this->inventory->releaseReservationsForOrder($order, $reason, false, $actor);
    }
}
