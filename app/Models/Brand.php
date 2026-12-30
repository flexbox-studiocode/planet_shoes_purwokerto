<?php

namespace App\Models;

use App\Models\Concerns\HasSortSlots;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use HasSortSlots;

    protected $fillable = [
        'name',
        'slug',
        'logo_path',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Public URL of the managed logo (CMS upload), or null when the brand has
     * no managed logo — storefront surfaces then fall back to their static
     * artwork/initials.
     */
    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return app(\App\Services\Admin\BrandLogoManager::class)->url($this->logo_path);
    }

    /**
     * Two-letter fallback monogram for surfaces with no logo (e.g. "PS"
     * for "Planet Shoes", "AS" for "Air Pro").
     */
    public function initials(): string
    {
        $name = trim((string) $this->name);

        if ($name === '') {
            return 'PS';
        }

        $words = preg_split('/\s+/', $name) ?: [];

        if (count($words) >= 2) {
            return mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1));
        }

        $clean = preg_replace('/[^A-Za-z0-9]/', '', $name) ?? $name;

        return mb_strtoupper(mb_substr($clean, 0, 2)) ?: 'PS';
    }

    /**
     * Storefront payload: logo URL + fallback initials in one shape, used by
     * the JSON bridge on storefront pages.
     *
     * @return array{name: string, logo_url: ?string, initials: string}
     */
    public function logoPayload(): array
    {
        return [
            'name' => (string) $this->name,
            'logo_url' => $this->logoUrl(),
            'initials' => $this->initials(),
        ];
    }
}
