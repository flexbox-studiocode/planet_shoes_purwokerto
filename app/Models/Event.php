<?php

namespace App\Models;

use App\Models\Concerns\HasSortSlots;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Storefront event / community activity.
 *
 * Events were previously hard-coded in the Blade view. They now persist in the
 * database so the admin console can create, publish and archive them.
 */
class Event extends Model
{
    use HasSortSlots;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'branch_id',
        'slug',
        'title_id',
        'title_en',
        'description_id',
        'description_en',
        'location',
        'starts_at',
        'ends_at',
        'banner_path',
        'status',
        'is_published',
        'is_active',
        'sort_order',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Events visible in a branch: branch-owned plus global (branch_id null).
     */
    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $id = $branch instanceof Branch ? $branch->id : $branch;

        $query->where(fn (Builder $q) => $q->where('branch_id', $id)->orWhereNull('branch_id'));
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Events that the storefront is allowed to show.
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('is_published', true)
            ->where('status', self::STATUS_PUBLISHED);
    }

    public function images(): HasMany
    {
        return $this->hasMany(EventImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function sortSlotLabel(): string
    {
        return $this->title_id;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PUBLISHED => 'Terbit',
            self::STATUS_ARCHIVED => 'Arsip',
            default => 'Draft',
        };
    }
}
