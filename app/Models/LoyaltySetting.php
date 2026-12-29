<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Singleton loyalty configuration row, editable from the admin CMS.
 * Defaults: Rp10.000 belanja → 100 poin; 100 poin → Rp1.000 diskon.
 */
class LoyaltySetting extends Model
{
    protected $table = 'loyalty_settings';

    protected $fillable = [
        'is_enabled',
        'earn_points_per_10000',
        'redeem_rupiah_per_100_points',
        'min_redeem_points',
        'max_redeem_percent',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'earn_points_per_10000' => 'integer',
            'redeem_rupiah_per_100_points' => 'integer',
            'min_redeem_points' => 'integer',
            'max_redeem_percent' => 'integer',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The singleton row, creating it if missing. */
    public static function settings(): self
    {
        return static::query()->firstOrCreate(
            [],
            ['is_enabled' => true, 'earn_points_per_10000' => 100, 'redeem_rupiah_per_100_points' => 1000, 'min_redeem_points' => 100, 'max_redeem_percent' => 25],
        );
    }
}
