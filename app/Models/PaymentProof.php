<?php

namespace App\Models;

use App\Support\WhatsAppNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentProof extends Model
{
    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_LABELS = [
        self::STATUS_SUBMITTED => 'Menunggu verifikasi',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
    ];

    /**
     * Only these raster image types may be rendered inline in admin previews.
     * Anything else is treated as a non-previewable file and never sent with
     * an image content type.
     */
    public const PREVIEW_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    protected $fillable = [
        'payment_id',
        'order_id',
        'branch_id',
        'uploaded_by_type',
        'uploaded_by_id',
        'storage_disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'size',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'customer_note',
        'sender_name',
        'sender_provider',
        'payer_whatsapp',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isPreviewable(): bool
    {
        return array_key_exists((string) $this->mime_type, self::PREVIEW_MIMES);
    }

    public function safeExtension(): string
    {
        return self::PREVIEW_MIMES[$this->mime_type]
            ?? preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo((string) $this->storage_path, PATHINFO_EXTENSION)))
            ?: 'bin';
    }

    public function safeMimeType(): string
    {
        return $this->isPreviewable() ? (string) $this->mime_type : 'application/octet-stream';
    }

    /**
     * The private disk that actually holds this proof. Never falls back to the
     * public disk: payment proofs must only ever be streamed through an
     * authorised controller action.
     */
    public function diskName(): string
    {
        $disk = (string) ($this->storage_disk ?: 'local');

        return $disk === '' ? 'local' : $disk;
    }

    /**
     * Click-to-chat link for the payer's WhatsApp number. The message includes
     * the order and payment references so admin context is never ambiguous.
     * Opening the link still requires the admin to send the message manually.
     */
    public function payerWhatsAppUrl(): ?string
    {
        $orderNumber = $this->order?->order_number ?: '-';
        $reference = $this->payment?->provider_reference ?: '-';
        $message = "Halo, ini admin Planet Shoes. Kami menghubungi terkait pesanan {$orderNumber} dengan referensi pembayaran {$reference}. Mohon konfirmasi pembayaran Anda.";

        return WhatsAppNumber::link($this->payer_whatsapp, $message);
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('payment_proofs.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }
}
