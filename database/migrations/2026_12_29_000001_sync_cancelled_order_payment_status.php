<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-time repair for Milestone 2: orders that were already marked `cancelled`
 * before the cancellation flow synced payment status still show
 * `payment_status = pending` alongside a pending payment row.
 *
 * This migration only touches rows that are provably inconsistent:
 *   - orders where order_status = 'cancelled' AND payment_status = 'pending'
 *   - payments of those orders whose status is still 'pending'
 *
 * It never deletes history, never touches paid orders, and is safe to run on
 * a database that has no such rows (idempotent no-op).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Orders cancelled but still carrying a pending payment status.
            $cancelledOrders = DB::table('orders')
                ->where('order_status', 'cancelled')
                ->where('payment_status', 'pending')
                ->pluck('id');

            if ($cancelledOrders->isEmpty()) {
                return;
            }

            $now = now();

            // Any pending payment on those orders is no longer payable — mark it
            // cancelled, matching what the cancellation service now does live.
            DB::table('payments')
                ->whereIn('order_id', $cancelledOrders)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'updated_at' => $now,
                ]);

            // Sync the order's mirror column.
            DB::table('orders')
                ->whereIn('id', $cancelledOrders)
                ->update([
                    'payment_status' => 'cancelled',
                    'updated_at' => $now,
                ]);

            // Audit trail for the repair.
            foreach ($cancelledOrders as $orderId) {
                DB::table('order_status_histories')->insert([
                    'order_id' => $orderId,
                    'from_status' => 'cancelled',
                    'to_status' => 'cancelled',
                    'note' => 'Status pembayaran diselaraskan otomatis (pembatalan lama).',
                    'changed_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Data repair only — nothing to revert safely (would re-create the bug).
    }
};
