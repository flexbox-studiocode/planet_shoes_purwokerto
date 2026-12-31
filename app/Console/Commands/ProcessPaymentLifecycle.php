<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryService;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Member\LoyaltyPointService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Processes manual payment lifecycle rules:
 *  - 6h reminder (before deadline, no proof uploaded yet)
 *  - 10h reminder (before deadline, no proof uploaded yet)
 *  - 12h expiry (ONLY when no payment is currently `under_review`)
 *    -> marks order & pending payments `expired`
 *    -> releases active stock reservations
 *    -> records order history, audit log, and sends customer notification
 */
class ProcessPaymentLifecycle extends Command
{
    protected $signature = 'payments:process-lifecycle';

    protected $description = 'Kirim pengingat pembayaran jam ke-6/ke-10 dan kedaluwarsakan pesanan melewati 12 jam tanpa bukti pembayaran.';

    public function handle(InventoryService $inventory, OrderEmailNotifier $emails, AuditLogService $audit): int
    {
        $now = now();
        $reminded6h = 0;
        $reminded10h = 0;
        $expiredCount = 0;

        // 1. Reminders for unpaid orders that still have a live pending manual payment (not under_review).
        $candidatePayments = Payment::query()
            ->with('order.customer')
            ->where('provider', 'manual')
            ->where('status', PaymentStatus::Pending)
            ->whereHas('order', function ($query) {
                $query->whereIn('order_status', [OrderStatus::PendingPayment, OrderStatus::PaymentRejected])
                    ->where('payment_status', '!=', PaymentStatus::Paid)
                    ->whereNotNull('payment_deadline_at');
            })
            ->get();

        foreach ($candidatePayments as $payment) {
            $order = $payment->order;
            if (! $order || ! $order->payment_deadline_at) {
                continue;
            }

            // Skip orders that have passed deadline (handled by expiry step below).
            if ($order->payment_deadline_at->lte($now)) {
                continue;
            }

            $windowStart = $order->payment_deadline_at->copy()->subHours(12);
            $elapsedHours = $windowStart->diffInMinutes($now, false) / 60;

            if ($elapsedHours >= 10 && $payment->reminder_10h_sent_at === null) {
                $payment->update(['reminder_10h_sent_at' => $now]);
                $emails->paymentReminder($order, 2);
                $audit->record(
                    action: 'payment.reminder_10h_sent',
                    auditable: $payment,
                    actor: null,
                    branchId: $order->branch_id ? (int) $order->branch_id : null,
                    source: 'scheduler',
                    metadata: ['order_number' => $order->order_number],
                );
                $reminded10h++;
            } elseif ($elapsedHours >= 6 && $payment->reminder_6h_sent_at === null) {
                $payment->update(['reminder_6h_sent_at' => $now]);
                $emails->paymentReminder($order, 6);
                $audit->record(
                    action: 'payment.reminder_6h_sent',
                    auditable: $payment,
                    actor: null,
                    branchId: $order->branch_id ? (int) $order->branch_id : null,
                    source: 'scheduler',
                    metadata: ['order_number' => $order->order_number],
                );
                $reminded6h++;
            }
        }

        // 2. Expire orders whose 12h deadline has passed AND have NO under_review payment.
        $expiringOrderIds = Order::query()
            ->whereIn('order_status', [OrderStatus::PendingPayment, OrderStatus::PaymentRejected])
            ->where('payment_status', '!=', PaymentStatus::Paid)
            ->whereNotNull('payment_deadline_at')
            ->where('payment_deadline_at', '<=', $now)
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', PaymentStatus::UnderReview))
            ->pluck('id');

        foreach ($expiringOrderIds as $orderId) {
            try {
                $expiredOrder = DB::transaction(function () use ($orderId, $now, $inventory, $audit) {
                    $order = Order::query()->lockForUpdate()->find($orderId);
                    if (! $order) {
                        return null;
                    }

                    if (! in_array($order->order_status, [OrderStatus::PendingPayment, OrderStatus::PaymentRejected], true)
                        || $order->payment_status === PaymentStatus::Paid) {
                        return null;
                    }

                    // Double-check inside lock: never expire if a proof just arrived.
                    $hasUnderReview = $order->payments()
                        ->where('status', PaymentStatus::UnderReview)
                        ->lockForUpdate()
                        ->exists();

                    if ($hasUnderReview) {
                        return null;
                    }

                    $fromStatus = $order->order_status;

                    $order->update([
                        'order_status' => OrderStatus::Expired,
                        'payment_status' => PaymentStatus::Expired,
                        'expired_at' => $now,
                    ]);

                    $order->payments()
                        ->where('status', PaymentStatus::Pending)
                        ->update(['status' => PaymentStatus::Expired]);

                    $inventory->releaseReservationsForOrder(
                        $order,
                        'Pesanan kedaluwarsa melewati batas waktu pembayaran 12 jam.',
                        expired: true,
                    );

                    try {
                        $loyalty = app(LoyaltyPointService::class);
                        $loyalty->refundRedeemedPoints($order);
                    } catch (Throwable $exception) {
                        Log::warning('Gagal mengembalikan poin pada order expired', [
                            'order_id' => $order->id,
                            'error' => class_basename($exception),
                        ]);
                    }

                    $order->histories()->create([
                        'from_status' => $fromStatus->value,
                        'to_status' => OrderStatus::Expired->value,
                        'note' => 'Batas waktu pembayaran 12 jam berakhir tanpa bukti pembayaran. Reservasi stok dilepas.',
                        'changed_by' => null,
                    ]);

                    $audit->record(
                        action: 'order.expired',
                        auditable: $order,
                        actor: null,
                        branchId: $order->branch_id ? (int) $order->branch_id : null,
                        source: 'scheduler',
                        oldValues: ['order_status' => $fromStatus->value],
                        newValues: ['order_status' => OrderStatus::Expired->value, 'expired_at' => $now->toIso8601String()],
                        metadata: ['order_number' => $order->order_number],
                    );

                    return $order->fresh();
                });

                if ($expiredOrder) {
                    $emails->paymentExpired($expiredOrder);
                    $expiredCount++;
                }
            } catch (Throwable $exception) {
                Log::error('Gagal memproses expiry order', [
                    'order_id' => $orderId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        $this->info("Lifecycle processed: {$reminded6h} reminder(6h), {$reminded10h} reminder(10h), {$expiredCount} expired.");

        return self::SUCCESS;
    }
}
