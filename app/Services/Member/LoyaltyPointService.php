<?php

namespace App\Services\Member;

use App\Models\Customer;
use App\Models\LoyaltyPointsEntry;
use App\Models\LoyaltySetting;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\CustomerNotificationService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Loyalty points domain service (Milestone 5).
 *
 * Rules (defaults, configurable in the admin CMS):
 *   - Earning: every Rp10.000 of a PAID order grants 100 points
 *     (points = floor(grand_total / 10.000) × earn_rate). Points are granted
 *     once, when the order is marked paid — never at placement, so a
 *     cancelled order can never have earned points.
 *   - Redemption: at checkout a member spends points; 100 points = Rp1.000.
 *     Redemption is capped to `max_redeem_percent` % of the subtotal and
 *     must be at least `min_redeem_points`.
 *   - Refunds: cancelling an unpaid order refunds redeemed points
 *     (redeem_refund row). Earned points are never clawed back by this flow
 *     (an earned order was paid; refunds are a manual admin adjustment).
 *
 * Every movement is one ledger row; `customers.membership_points` is the
 * cached balance the ledger maintains (balance_after on each row). The
 * UNIQUE(customer_id, order_id, type) constraint makes earn/redeem
 * idempotent per order at the database level.
 */
class LoyaltyPointService
{
    public function enabled(): bool
    {
        return self::settings()->is_enabled;
    }

    /** Current singleton config (fresh read; admin edits apply at once). */
    private static function settings(): LoyaltySetting
    {
        return LoyaltySetting::settings();
    }

    /**
     * Points a given order amount would earn.
     */
    public function pointsForSpend(int|string|null $amount): int
    {
        $rupiah = (int) round(Money::toCents($amount) / 100);
        if ($rupiah <= 0) {
            return 0;
        }

        $rate = max(0, self::settings()->earn_points_per_10000);

        return intdiv($rupiah, 10000) * $rate;
    }

    /**
     * Discount (cents) for a number of redeemed points.
     */
    public function discountCentsForPoints(int $points): int
    {
        if ($points <= 0) {
            return 0;
        }

        $rupiahPer100 = max(0, self::settings()->redeem_rupiah_per_100_points);

        return intdiv($points * $rupiahPer100, 100) * 100;
    }

    /**
     * Maximum points the customer may redeem against a subtotal (cents):
     * their balance, capped by max_redeem_percent of the subtotal.
     */
    public function maxRedeemablePoints(Customer $customer, int $subtotalCents): int
    {
        $settings = self::settings();

        $maxDiscountCents = intdiv($subtotalCents * max(0, $settings->max_redeem_percent), 100);
        $pointsByCap = $this->pointsForDiscountCents($maxDiscountCents);

        return max(0, min((int) $customer->membership_points, $pointsByCap));
    }

    /**
     * Largest whole point amount whose discount does not exceed the cap.
     */
    private function pointsForDiscountCents(int $cents): int
    {
        $rupiahPer100 = max(0, self::settings()->redeem_rupiah_per_100_points);
        if ($rupiahPer100 === 0) {
            return 0;
        }

        // cents = intdiv(points * rupiahPer100, 100) * 100 → invert conservatively.
        $points = intdiv($cents * 100, $rupiahPer100 * 100);

        // Walk back until the forward conversion fits the cap.
        while ($points > 0 && $this->discountCentsForPoints($points) > $cents) {
            $points--;
        }

        return $points;
    }

    /**
     * Grant the earn points for a paid order. Idempotent: the UNIQUE
     * (customer_id, order_id, type='earn') constraint collapses repeats, and
     * a failure never breaks the payment flow.
     */
    public function earnForPaidOrder(Order $order): ?LoyaltyPointsEntry
    {
        if (! $this->enabled()) {
            return null;
        }

        $customer = $order->customer;
        if (! $customer || ! $customer->isMember() || $customer->membership_points === null) {
            return null;
        }

        $points = $this->pointsForSpend($order->grand_total);
        if ($points <= 0) {
            return null;
        }

        try {
            $entry = $this->append(
                $customer,
                LoyaltyPointsEntry::TYPE_EARN,
                $points,
                $order,
                Money::toCents($order->grand_total),
                'Poin dari pesanan '.$order->order_number,
            );

            try {
                app(CustomerNotificationService::class)->notifyPointsEarned(
                    $customer,
                    $order,
                    (int) $entry->points,
                    (int) $entry->balance_after,
                );
            } catch (Throwable $notifyError) {
                Log::warning('Gagal membuat notifikasi poin loyalty', [
                    'order_id' => $order->id,
                    'error' => class_basename($notifyError),
                ]);
            }

            return $entry;
        } catch (Throwable $exception) {
            // Duplicate key = already granted; anything else is logged, never
            // thrown — the payment is already recorded as paid.
            if (! $this->isDuplicateConstraint($exception)) {
                Log::warning('Gagal mencatat poin loyalty', [
                    'order_id' => $order->id,
                    'error' => class_basename($exception),
                ]);
            }

            return null;
        }
    }

    /**
     * Automatically reverse earned points when a paid order is cancelled or
     * refunded. Idempotent via UNIQUE(customer_id, order_id, type='earn_reversal').
     * Clamps deduction to the customer's current balance so balance never goes
     * negative, and never throws to avoid breaking cancellation/refund flows.
     */
    public function reverseEarnedPoints(Order $order, string $reason = 'pesanan dibatalkan atau di-refund'): ?LoyaltyPointsEntry
    {
        $customer = $order->customer;
        if (! $customer) {
            return null;
        }

        $earned = LoyaltyPointsEntry::query()
            ->where('customer_id', $customer->id)
            ->where('order_id', $order->id)
            ->where('type', LoyaltyPointsEntry::TYPE_EARN)
            ->first();

        if (! $earned || (int) $earned->points <= 0) {
            return null;
        }

        try {
            $entry = DB::transaction(function () use ($customer, $order, $earned, $reason) {
                $existing = LoyaltyPointsEntry::query()
                    ->where('customer_id', $customer->id)
                    ->where('order_id', $order->id)
                    ->where('type', LoyaltyPointsEntry::TYPE_EARN_REVERSAL)
                    ->first();
                if ($existing) {
                    return null;
                }

                $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);
                $currentBalance = max(0, (int) $locked->membership_points);
                $deduct = min((int) $earned->points, $currentBalance);
                $balanceAfter = max(0, $currentBalance - $deduct);

                $row = LoyaltyPointsEntry::create([
                    'customer_id' => $locked->id,
                    'order_id' => $order->id,
                    'type' => LoyaltyPointsEntry::TYPE_EARN_REVERSAL,
                    'points' => -$deduct,
                    'balance_after' => $balanceAfter,
                    'value_cents' => (int) $earned->value_cents,
                    'note' => 'Poin dibatalkan ('.$reason.'): '.$order->order_number,
                ]);

                $locked->update(['membership_points' => $balanceAfter]);

                return $row;
            });

            if ($entry && abs((int) $entry->points) > 0) {
                try {
                    app(CustomerNotificationService::class)->notifyPointsReversed(
                        $customer,
                        $order,
                        abs((int) $entry->points),
                        (int) $entry->balance_after,
                        $reason,
                    );
                } catch (Throwable $notifyError) {
                    Log::warning('Gagal membuat notifikasi pembatalan poin', [
                        'order_id' => $order->id,
                        'error' => class_basename($notifyError),
                    ]);
                }
            }

            return $entry;
        } catch (Throwable $exception) {
            if (! $this->isDuplicateConstraint($exception)) {
                Log::warning('Gagal membatalkan poin loyalty saat cancel/refund', [
                    'order_id' => $order->id,
                    'error' => class_basename($exception),
                ]);
            }

            return null;
        }
    }

    public function earnedPointsForOrder(Order $order): int
    {
        if (! $order->customer_id) {
            return 0;
        }

        return (int) LoyaltyPointsEntry::query()
            ->where('customer_id', $order->customer_id)
            ->where('order_id', $order->id)
            ->where('type', LoyaltyPointsEntry::TYPE_EARN)
            ->value('points');
    }

    public function isEarnedPointsReversedForOrder(Order $order): bool
    {
        if (! $order->customer_id) {
            return false;
        }

        return LoyaltyPointsEntry::query()
            ->where('customer_id', $order->customer_id)
            ->where('order_id', $order->id)
            ->where('type', LoyaltyPointsEntry::TYPE_EARN_REVERSAL)
            ->exists();
    }

    private function isDuplicateConstraint(Throwable $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'Duplicate entry')
            || str_contains($message, 'UNIQUE constraint failed');
    }

    /**
     * Validate that a redemption request is allowed (config caps + balance)
     * WITHOUT writing anything. Called by CheckoutService before the order is
     * created so a rejected request aborts checkout cleanly.
     */
    public function assertRedeemable(Customer $customer, int $requestedPoints, int $subtotalCents): void
    {
        $settings = self::settings();
        if (! $settings->is_enabled) {
            throw new \DomainException('Program poin sedang tidak aktif.');
        }

        $min = max(1, $settings->min_redeem_points);
        if ($requestedPoints < $min) {
            throw new \DomainException('Poin yang dipakai minimal '.$min.' poin.');
        }

        $max = $this->maxRedeemablePoints($customer, $subtotalCents);
        if ($requestedPoints > $max) {
            throw new \DomainException('Poin melebihi batas untuk pesanan ini (maks '.$max.' poin).');
        }

        $cents = $this->discountCentsForPoints($requestedPoints);
        if ($cents <= 0 || $cents > $subtotalCents) {
            throw new \DomainException('Nilai poin tidak valid untuk pesanan ini.');
        }
    }

    /**
     * Spend points at checkout. Validates balance + config caps, then writes
     * the redeem row and decrements the balance under a row lock. Caller must
     * run this inside the checkout transaction; a DomainException aborts the
     * order cleanly.
     *
     * @return array{points: int, cents: int}
     */
    public function redeemForCheckout(Customer $customer, Order $order, int $requestedPoints, int $subtotalCents): array
    {
        $this->assertRedeemable($customer, $requestedPoints, $subtotalCents);

        $cents = $this->discountCentsForPoints($requestedPoints);

        $this->append(
            $customer,
            LoyaltyPointsEntry::TYPE_REDEEM,
            -$requestedPoints,
            $order,
            $cents,
            'Poin dipakai untuk pesanan '.$order->order_number,
        );

        return ['points' => $requestedPoints, 'cents' => $cents];
    }

    /**
     * Refund redeemed points when an unpaid order is cancelled. Idempotent
     * via the redeem_refund UNIQUE constraint; never throws.
     */
    public function refundRedeemedPoints(Order $order): void
    {
        $customer = $order->customer;
        if (! $customer) {
            return;
        }

        $redeemed = LoyaltyPointsEntry::query()
            ->where('customer_id', $customer->id)
            ->where('order_id', $order->id)
            ->where('type', LoyaltyPointsEntry::TYPE_REDEEM)
            ->first();

        if (! $redeemed) {
            return;
        }

        try {
            $this->append(
                $customer,
                LoyaltyPointsEntry::TYPE_REDEEM_REFUND,
                abs((int) $redeemed->points),
                $order,
                0,
                'Poin dikembalikan: pesanan '.$order->order_number.' dibatalkan.',
            );
        } catch (Throwable $exception) {
            if (! str_contains($exception->getMessage(), 'Duplicate entry')) {
                Log::warning('Gagal mengembalikan poin loyalty saat pembatalan', [
                    'order_id' => $order->id,
                    'error' => class_basename($exception),
                ]);
            }
        }
    }

    /**
     * Manual admin adjustment (positive or negative). Saturates at zero so a
     * balance can never go negative.
     */
    public function adjust(Customer $customer, int $points, ?User $actor, ?string $note = null): LoyaltyPointsEntry
    {
        if ($points === 0) {
            throw new \DomainException('Jumlah poin penyesuaian tidak boleh nol.');
        }

        if ($points < 0 && (int) $customer->membership_points + $points < 0) {
            throw new \DomainException('Penyesuaian membuat saldo poin negatif.');
        }

        return $this->append(
            $customer,
            LoyaltyPointsEntry::TYPE_ADJUST,
            $points,
            null,
            0,
            $note ?: 'Penyesuaian poin oleh admin.',
            $actor?->id,
        );
    }

    /**
     * Append one ledger row and update the cached balance, locking the
     * customer row so concurrent movements serialize. balance_after is
     * written on the row for a full audit trail.
     */
    private function append(Customer $customer, string $type, int $points, ?Order $order, int $valueCents, ?string $note = null, ?int $createdBy = null): LoyaltyPointsEntry
    {
        return DB::transaction(function () use ($customer, $type, $points, $order, $valueCents, $note, $createdBy) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            // Re-check the balance under the lock so a concurrent checkout
            // can never overdraw the points balance.
            if ($points < 0 && (int) $locked->membership_points + $points < 0) {
                throw new \DomainException('Saldo poin tidak mencukupi.');
            }

            $balance = max(0, (int) $locked->membership_points + $points);

            $entry = LoyaltyPointsEntry::create([
                'customer_id' => $locked->id,
                'order_id' => $order?->id,
                'type' => $type,
                'points' => $points,
                'balance_after' => $balance,
                'value_cents' => $valueCents,
                'note' => $note,
                'created_by' => $createdBy,
            ]);

            $locked->update(['membership_points' => $balance]);

            return $entry;
        });
    }

    public function recentEntries(Customer $customer, int $limit = 10)
    {
        return LoyaltyPointsEntry::query()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit($limit)
            ->get();
    }
}
