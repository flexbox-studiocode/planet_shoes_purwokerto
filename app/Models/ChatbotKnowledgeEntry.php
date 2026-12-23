<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatbotKnowledgeEntry extends Model
{
    public const CATEGORIES = [
        'umum' => 'Umum',
        'produk' => 'Produk & Brand',
        'ukuran' => 'Panduan Ukuran',
        'pengiriman' => 'Pengiriman',
        'pembayaran' => 'Pembayaran',
        'cabang' => 'Cabang & Jam Buka',
        'promo' => 'Promo & Voucher',
        'retur' => 'Retur & Garansi',
    ];

    protected $fillable = [
        'title',
        'category',
        'content',
        'keywords',
        'priority',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }
}
