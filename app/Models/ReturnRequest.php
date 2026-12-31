<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReturnRequest extends Model
{
    public const TYPE_RETURN = 'return';

    public const TYPE_EXCHANGE = 'exchange';

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_INSPECTED = 'inspected';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_REQUESTED => 'Diajukan',
        self::STATUS_UNDER_REVIEW => 'Sedang diperiksa',
        self::STATUS_APPROVED => 'Disetujui (kirim barang)',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_RECEIVED => 'Barang diterima cabang',
        self::STATUS_INSPECTED => 'Selesai inspeksi fisik',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    public const REASON_CATEGORIES = [
        'damaged' => 'Barang rusak / cacat',
        'wrong_item' => 'Barang tidak sesuai pesanan',
        'size_exchange' => 'Tukar ukuran',
        'color_exchange' => 'Tukar warna / varian',
        'defect' => 'Cacat produksi',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'request_number',
        'branch_id',
        'customer_id',
        'order_id',
        'complaint_id',
        'return_policy_id',
        'type',
        'status',
        'reason_category',
        'reason_detail',
        'packaging_condition',
        'return_instructions',
        'return_tracking_number',
        'rejection_reason',
        'price_difference',
        'exchange_courier',
        'exchange_tracking_number',
        'exchange_shipped_at',
        'manual_refund_amount',
        'manual_refund_reference',
        'manual_refund_at',
        'manual_refund_note',
        'reviewed_by',
        'reviewed_at',
        'received_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'price_difference' => 'decimal:2',
            'manual_refund_amount' => 'decimal:2',
            'exchange_shipped_at' => 'datetime',
            'manual_refund_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ReturnPolicy::class, 'return_policy_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    public function inspection(): HasOne
    {
        return $this->hasOne(ReturnInspection::class)->latestOfMany();
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(ReturnInspection::class)->latest('id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isExchange(): bool
    {
        return $this->type === self::TYPE_EXCHANGE;
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('return_requests.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }

    public static function generateNumber(): string
    {
        $prefix = 'PS-RET-'.now()->format('Ymd').'-';

        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
            if (! static::query()->where('request_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $prefix.strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
    }
}
