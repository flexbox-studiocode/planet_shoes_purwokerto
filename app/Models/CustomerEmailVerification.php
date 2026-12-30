<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerEmailVerification extends Model
{
    public const EXPIRES_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Status pengiriman OTP terakhir. Jujur ke pelanggan. */
    public const DELIVERY_QUEUED = 'queued';

    public const DELIVERY_HANDED_TO_PROVIDER = 'handed_to_provider';

    public const DELIVERY_DELIVERED = 'delivered';

    public const DELIVERY_FAILED = 'failed';

    protected $fillable = [
        'customer_id',
        'code_hash',
        'expires_at',
        'attempts',
        'consumed_at',
        'last_sent_at',
        'delivery_status',
        'delivery_reported_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'delivery_reported_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    public function isExhausted(): bool
    {
        return $this->attempts >= self::MAX_ATTEMPTS;
    }

    /**
     * Apakah email OTP terakhir diketahui gagal dikirim? Dipakai halaman
     * verifikasi untuk memberi pesan jujur "kirim ulang".
     */
    public function lastDeliveryFailed(): bool
    {
        return $this->delivery_status === self::DELIVERY_FAILED;
    }

    /**
     * Apakah provider (Brevo) sudah menerima pengiriman OTP terakhir.
     */
    public function lastDeliveryAccepted(): bool
    {
        return in_array($this->delivery_status, [
            self::DELIVERY_HANDED_TO_PROVIDER,
            self::DELIVERY_DELIVERED,
        ], true);
    }
}
