<?php

namespace App\Models;

use App\Models\Concerns\HasSortSlots;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Banner extends Model
{
    use HasSortSlots;

    protected $fillable = [
        'branch_id',
        'title',
        'subtitle',
        'image_path',
        'link_url',
        'destination_type',
        'destination_id',
        'starts_at',
        'ends_at',
        'is_active',
        'sort_order',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $id = $branch instanceof Branch ? $branch->id : $branch;

        $query->where(fn (Builder $q) => $q->where('branch_id', $id)->orWhereNull('branch_id'));
    }

    public function linkUrl(): string
    {
        return match ($this->destination_type) {
            'home' => '/',
            'catalog' => route('catalog'),
            'category' => $this->destination_id
                ? route('catalog', ['category' => Category::find($this->destination_id)?->slug ?? ''])
                : '#',
            'brand' => $this->destination_id
                ? route('catalog', ['brand' => Brand::find($this->destination_id)?->slug ?? ''])
                : '#',
            'product' => $this->destination_id
                ? route('product', $this->destination_id)
                : '#',
            'branch' => route('branches'),
            'about' => route('about'),
            'contact' => route('contact'),
            'event' => $this->destination_id
                ? route('events.detail', $this->destination_id)
                : '#',
            'external' => $this->link_url ?? '#',
            default => '#',
        };
    }

    public function linkWarning(): ?string
    {
        if (! $this->destination_type || ! $this->destination_id) {
            return null;
        }
        $destination = match ($this->destination_type) {
            'category' => Category::find($this->destination_id),
            'brand' => Brand::find($this->destination_id),
            'product' => Product::find($this->destination_id),
            'event' => Event::find($this->destination_id),
            default => null,
        };
        if (! $destination) {
            return null;
        }
        // Warn if target is archived/not active
        if (method_exists($destination, 'is_active') && ! $destination->is_active) {
            return sprintf('Target %s "%s" sedang diarsipkan, link mungkin rusak.', data_get($destination, 'name') ?? $destination->title_id ?? 'item', $destination->slug ?? '');
        }
        if (method_exists($destination, 'status') && $destination->status === 'archived') {
            return sprintf('Target %s "%s" dalam status arsip.', data_get($destination, 'name') ?? $destination->title_id ?? 'item', $destination->slug ?? '');
        }

        return null;
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
