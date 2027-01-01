<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;

/**
 * Single source of truth for status badge colours across the CMS and storefront.
 *
 * Colour policy (documented in the milestone spec):
 *   - Menunggu pembayaran (pending payment)  -> yellow / accent
 *   - Dibayar (paid)                         -> green / success
 *   - Diproses (processing)                  -> blue
 *   - Siap dikirim (ready to ship)           -> blue
 *   - Dikirim (shipped)                      -> blue
 *   - Selesai (completed)                    -> green / success
 *   - Dibatalkan (cancelled)                 -> red / danger
 *   - Kedaluwarsa (expired)                  -> grey / muted
 *   - Gagal (failed)                         -> red / danger
 *   - Refund                                 -> distinct purple / refund
 *
 * The presentation tokens are class *names* that both the admin CSS
 * (`admin-badge.<token>`) and the storefront CSS (`section-one-badge-<token>`)
 * understand. Views must call these helpers instead of branching on raw
 * status strings, so a colour can never drift between screens.
 */
final class StatusPresentation
{
    /** Semantic tone for an order status. */
    public static function orderTone(OrderStatus|string|null $status): string
    {
        $value = $status instanceof OrderStatus ? $status->value : (string) $status;

        return match ($value) {
            OrderStatus::PendingPayment->value => 'yellow',
            OrderStatus::PaymentUnderReview->value => 'blue',
            OrderStatus::PaymentRejected->value => 'red',
            OrderStatus::Paid->value => 'green',
            OrderStatus::Processing->value => 'blue',
            OrderStatus::ReadyToShip->value => 'blue',
            OrderStatus::Shipped->value => 'blue',
            OrderStatus::Completed->value => 'green',
            OrderStatus::Cancelled->value => 'red',
            OrderStatus::Expired->value => 'grey',
            default => 'grey',
        };
    }

    /** Semantic tone for a payment status. */
    public static function paymentTone(PaymentStatus|string|null $status): string
    {
        $value = $status instanceof PaymentStatus ? $status->value : (string) $status;

        return match ($value) {
            PaymentStatus::Pending->value => 'yellow',
            PaymentStatus::UnderReview->value => 'blue',
            PaymentStatus::Rejected->value => 'red',
            PaymentStatus::Paid->value => 'green',
            PaymentStatus::Failed->value => 'red',
            PaymentStatus::Expired->value => 'grey',
            PaymentStatus::Cancelled->value => 'red',
            PaymentStatus::Refunded->value => 'purple',
            default => 'grey',
        };
    }

    /**
     * Admin badge class, e.g. `admin-badge admin-badge-green`.
     * Keeps the legacy `admin-badge.<tone>` convention working.
     */
    public static function adminOrderBadge(OrderStatus|string|null $status): string
    {
        return 'admin-badge '.self::orderTone($status);
    }

    public static function adminPaymentBadge(PaymentStatus|string|null $status): string
    {
        return 'admin-badge '.self::paymentTone($status);
    }

    /**
     * Semantic tone for a shipment status group:
     * waiting orange, processing blue, shipping purple, success green,
     * failed red, cancelled grey.
     */
    public static function shipmentTone(string $group): string
    {
        return match ($group) {
            'waiting' => 'orange',
            'processing' => 'blue',
            'shipping' => 'purple',
            'success' => 'green',
            'failed' => 'red',
            'cancelled' => 'grey',
            default => 'grey',
        };
    }

    public static function adminShipmentBadge(string $group): string
    {
        return 'admin-badge '.self::shipmentTone($group);
    }

    /**
     * Complaint status tones:
     * open red, in_progress blue, waiting_customer orange, resolved green,
     * closed grey.
     */
    public static function complaintStatusTone(?string $status): string
    {
        return match ($status) {
            'open' => 'red',
            'in_progress' => 'blue',
            'waiting_customer' => 'orange',
            'resolved' => 'green',
            'closed' => 'grey',
            default => 'grey',
        };
    }

    public static function complaintPriorityTone(?string $priority): string
    {
        return match ($priority) {
            'low' => 'grey',
            'normal' => 'blue',
            'high' => 'orange',
            'urgent' => 'red',
            default => 'grey',
        };
    }

    public static function adminComplaintStatusBadge(?string $status): string
    {
        return 'admin-badge '.self::complaintStatusTone($status);
    }

    public static function adminComplaintPriorityBadge(?string $priority): string
    {
        return 'admin-badge '.self::complaintPriorityTone($priority);
    }

    /**
     * Storefront badge class, e.g. `section-one-badge section-one-badge-green`.
     */
    public static function storefrontOrderBadge(OrderStatus|string|null $status): string
    {
        return 'section-one-badge '.self::storefrontTone(self::orderTone($status));
    }

    public static function storefrontPaymentBadge(PaymentStatus|string|null $status): string
    {
        return 'section-one-badge '.self::storefrontTone(self::paymentTone($status));
    }

    /**
     * Map a semantic tone to the storefront CSS modifier class.
     */
    private static function storefrontTone(string $tone): string
    {
        return match ($tone) {
            'green' => 'section-one-badge-success',
            'red' => 'section-one-badge-danger',
            'yellow' => 'section-one-badge-accent',
            'blue' => 'section-one-badge-info',
            'purple' => 'section-one-badge-refund',
            default => 'section-one-badge-muted',
        };
    }
}
