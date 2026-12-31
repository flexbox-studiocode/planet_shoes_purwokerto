<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case PaymentUnderReview = 'payment_under_review';
    case PaymentRejected = 'payment_rejected';
    case Paid = 'paid';
    case Processing = 'processing';
    case ReadyToShip = 'ready_to_ship';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Menunggu pembayaran',
            self::PaymentUnderReview => 'Menunggu verifikasi',
            self::PaymentRejected => 'Pembayaran ditolak',
            self::Paid => 'Lunas',
            self::Processing => 'Diproses',
            self::ReadyToShip => 'Siap dikirim',
            self::Shipped => 'Dikirim',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::PaymentUnderReview, self::Paid, self::Processing, self::Cancelled, self::Expired],
            self::PaymentUnderReview => [self::Paid, self::Processing, self::PaymentRejected, self::Cancelled],
            self::PaymentRejected => [self::PaymentUnderReview, self::Paid, self::Processing, self::Cancelled, self::Expired],
            self::Paid => [self::Processing, self::ReadyToShip, self::Cancelled],
            self::Processing => [self::ReadyToShip, self::Cancelled],
            self::ReadyToShip => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Completed],
            self::Completed, self::Cancelled, self::Expired => [],
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::Expired], true);
    }

    public function isAwaitingPayment(): bool
    {
        return in_array($this, [self::PendingPayment, self::PaymentUnderReview, self::PaymentRejected], true);
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }
}
