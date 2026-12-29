<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    protected $fillable = [
        'branch_id',
        'applies_to_all_branches',
        'code',
        'name',
        'type',
        'value',
        'minimum_purchase',
        'starts_at',
        'ends_at',
        'usage_limit',
        'used_count',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'minimum_purchase' => 'decimal:2', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'applies_to_all_branches' => 'boolean'];
    }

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

        $query->where(fn (Builder $q) => $q->where('branch_id', $id)->orWhere('applies_to_all_branches', true)->orWhereNull('branch_id'));
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class);
    }

    public function scopeActive(Builder $query): void
    {
        $now = now();
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }

    public function isExhausted(): bool
    {
        return $this->usage_limit !== null && $this->used_count >= $this->usage_limit;
    }

    /**
     * Atomically consume one quota slot. The conditional UPDATE makes the check
     * and increment a single statement, so two simultaneous checkouts can never
     * both pass a stale "still available" read and over-consume the quota.
     *
     * Returns false when the quota is already exhausted (or the promotion is
     * unlimited-but-… never the case: unlimited always succeeds).
     */
    public function consumeQuota(): bool
    {
        if ($this->usage_limit === null) {
            $this->increment('used_count');

            return true;
        }

        $updated = static::query()
            ->whereKey($this->getKey())
            ->whereNotNull('usage_limit')
            ->whereColumn('used_count', '<', 'usage_limit')
            ->increment('used_count');

        if ($updated === 0) {
            return false;
        }

        $this->refresh();

        return true;
    }
}
