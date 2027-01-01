<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Rejected = 'rejected';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu pembayaran',
            self::UnderReview => 'Menunggu verifikasi',
            self::Rejected => 'Ditolak',
            self::Paid => 'Lunas',
            self::Failed => 'Gagal',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
            self::Refunded => 'Dikembalikan',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Paid, self::Expired, self::Cancelled, self::Refunded], true);
    }

    public function isActiveAttempt(): bool
    {
        return in_array($this, [self::Pending, self::UnderReview], true);
    }
}
