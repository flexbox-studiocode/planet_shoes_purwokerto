<?php

namespace App\Models;

use App\Models\Concerns\HasSortSlots;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasSortSlots;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function getParentNameAttribute(): ?string
    {
        return $this->parent?->name;
    }

    /**
     * Root categories only, for the "induk" selector.
     */
    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    /**
     * Every descendant id (children, grandchildren, ...), used to block
     * selecting a category's own subtree as its parent.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $ids = [];
        $frontier = $this->children()->pluck('id')->all();

        while ($frontier !== []) {
            $ids = array_merge($ids, $frontier);
            $frontier = static::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
        }

        return $ids;
    }
}
