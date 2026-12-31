<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    public const TYPE_QRIS = 'qris';

    public const TYPE_BANK_TRANSFER = 'bank_transfer';

    public const CODE_QRIS = 'manual_qris';

    public const CODE_BCA = 'manual_bca';

    public const CODE_BNI = 'manual_bni';

    public const CODE_BRI_1 = 'manual_bri_1';

    public const CODE_BRI_2 = 'manual_bri_2';

    public const DEFAULT_QRIS_ASSET = 'assets/qris-planet-shoes-official.jpg';

    protected $fillable = [
        'code',
        'type',
        'name',
        'bank_name',
        'account_number',
        'account_holder',
        'merchant_name',
        'nmid',
        'terminal_code',
        'qris_image_path',
        'qris_image_disk',
        'instructions',
        'is_active',
        'requires_proof',
        'sort_order',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'requires_proof' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isQris(): bool
    {
        return $this->type === self::TYPE_QRIS;
    }

    public function isBankTransfer(): bool
    {
        return $this->type === self::TYPE_BANK_TRANSFER;
    }

    /**
     * Public or authorized URL for displaying the QRIS image.
     */
    public function qrisUrl(): ?string
    {
        if (! $this->isQris() || ! $this->qris_image_path) {
            return null;
        }

        if ($this->qris_image_disk === 'local') {
            return route('payment-methods.qris-image', ['code' => $this->code]);
        }

        return asset(ltrim($this->qris_image_path, '/'));
    }

    /**
     * Immutable snapshot stored on payments.method_snapshot so later CMS edits
     * never alter historical order payment details.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type,
            'name' => $this->name,
            'bank_name' => $this->bank_name,
            'account_number' => $this->account_number,
            'account_holder' => $this->account_holder,
            'merchant_name' => $this->merchant_name,
            'nmid' => $this->nmid,
            'terminal_code' => $this->terminal_code,
            'qris_image_path' => $this->qris_image_path,
            'qris_image_disk' => $this->qris_image_disk,
            'qris_url' => $this->qrisUrl(),
            'instructions' => $this->instructions,
            'snapshot_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Human-readable payment instructions with the exact order total.
     */
    public function renderInstructions(string $formattedAmount): string
    {
        if ($this->isQris()) {
            $lines = [
                'Scan QRIS resmi '.($this->merchant_name ?: 'PLANET SHOES'),
                $this->nmid ? 'NMID: '.$this->nmid : null,
                $this->terminal_code ? 'Kode Terminal: '.$this->terminal_code : null,
                'Nominal pembayaran: '.$formattedAmount,
                '',
                $this->instructions ?: 'QRIS statis tidak memuat nominal otomatis. Pastikan Anda memasukkan nominal tepat sesuai total transaksi, lalu unggah bukti pembayaran.',
            ];

            return implode("\n", array_filter($lines, fn ($line) => $line !== null));
        }

        $lines = [
            'Transfer tepat '.$formattedAmount.' ke:',
            ($this->bank_name ?: $this->name),
            'No. rekening: '.$this->account_number,
            'a.n. '.$this->account_holder,
            '',
            $this->instructions ?: 'Unggah bukti transfer setelah melakukan pembayaran. Pesanan diproses setelah admin memverifikasi bukti.',
        ];

        return implode("\n", array_filter($lines, fn ($line) => $line !== null));
    }
}
