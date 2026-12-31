<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnPolicy extends Model
{
    public const SCOPE_CENTRAL = 'central';

    public const SCOPE_CATEGORY = 'category';

    public const SCOPE_BRANCH = 'branch';

    protected $fillable = [
        'name',
        'scope',
        'category_id',
        'branch_id',
        'allow_return',
        'allow_exchange',
        'return_window_days',
        'require_original_packaging',
        'require_purchase_proof',
        'require_damage_evidence',
        'condition_notes',
        'legal_floor_note',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'allow_return' => 'boolean',
            'allow_exchange' => 'boolean',
            'return_window_days' => 'integer',
            'require_original_packaging' => 'boolean',
            'require_purchase_proof' => 'boolean',
            'require_damage_evidence' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Resolve effective policy following the mandatory priority order:
     *   1. Legal & consumer rights floor (never diminished by branch rules)
     *   2. Central Planet Shoes policy
     *   3. Category rule
     *   4. Branch setting (additive/operational; cannot override statutory rights)
     *   5. Physical inspection outcome
     */
    public static function resolveEffective(?int $categoryId = null, ?int $branchId = null): ?self
    {
        $central = static::query()->active()->where('scope', self::SCOPE_CENTRAL)->latest('id')->first();
        $category = $categoryId
            ? static::query()->active()->where('scope', self::SCOPE_CATEGORY)->where('category_id', $categoryId)->latest('id')->first()
            : null;
        $branch = $branchId
            ? static::query()->active()->where('scope', self::SCOPE_BRANCH)->where('branch_id', $branchId)->latest('id')->first()
            : null;

        return $category ?? $branch ?? $central;
    }
}
