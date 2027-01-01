<?php

namespace App\Models;

use App\Models\Concerns\HasSortSlots;
use App\Services\Admin\BrandLogoManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use HasSortSlots;

    /**
     * Verified bundled brand logo assets in public/assets/ used as fallback
     * when an admin has not uploaded a custom CMS logo yet.
     *
     * @var array<string, string>
     */
    public const BUNDLED_LOGOS = [
        'Specs' => '8a6900177834dcb3.png',
        'Ortuseight' => 'dc488f30b0663d2f.png',
        'Mills' => 'a9c5ba42a2c5a582.png',
        'Nike' => 'af8daa2917b5934f.png',
        'Adidas' => '710d2ea6c4db68af.png',
        'Puma' => '518416afb5191f1f.png',
        'Gumi' => '9719af1311a4bfce.webp',
        'Ardiles' => '5ee106dad4a0b04a.webp',
        'Avo' => 'bab0e4117491d986.webp',
        'FAT' => '22c87a5b455ec2bf.webp',
        'Asics' => '64078c205a99f71d.webp',
        'Fixch' => 'ff287d9ba6eee7f9.webp',
        'Jonas' => '972a6d1bb5e1b03e.webp',
        'Hundred' => '7e01958d291a87e3.webp',
        'VEGETO' => '3705f514810a6657.webp',
        'Lycan' => '3bbe27516c4ab1a9.webp',
        'Unerd' => '22c149dacbfa6ba4.webp',
        'Tecra' => 'df688e4a8e8efdd9.webp',
        'Nineten' => '2fe406a942f86335.webp',
        'Mizuno' => '682e569e2b43b0b3.webp',
        'Li-Ning' => '5a8f827df958c881.webp',
        'Karge' => '2ec56a55a2dea642.webp',
        'Piero' => '09f941dc324a8018.svg',
        'MOLTEN' => '1a9ea0b193fe465c.png',
        'Yonex' => '9c996ccfc8533712.svg',
        'KANKY' => '0a6b40b3f433181b.webp',
        'Eagle' => 'f5fbd433c0226e51.svg',
        'Recoir' => '6d5e623530d5fef3.webp',
        'SAIFEINU' => '751e4feaf6a21911.webp',
        'Vpan' => 'ef47f738b6627905.webp',
        'Desle' => 'e32165d4c1c75217.webp',
        'Mikasa' => '6dceadd8ca83ffe4.svg',
        'Ayres' => '21c3c7e75ce77426.webp',
        'Diego' => 'f0c71b7a40cc7590.webp',
        'Gavrill' => '14963e48004384fd.webp',
        'PGS' => '0dcff0bdc6b586c9.webp',
        'Pinto' => 'fb7890aa053a59ea.webp',
        'Speed' => '20a43218a8ec2317.webp',
        'TKB' => '009d4d0dffa29610.webp',
        'Volt Alva' => 'f649607e165ae363.webp',
        'WHITAKER' => '23b93008d287030d.webp',
    ];

    /**
     * Bundled assets that are wide retailer banners where the mark lives on the left.
     *
     * @var list<string>
     */
    public const CROPPED_BUNDLED_LOGOS = [
        'Gumi', 'Ardiles', 'Avo', 'FAT', 'Asics', 'Fixch', 'Jonas', 'Hundred',
        'VEGETO', 'Lycan', 'Unerd', 'Tecra', 'Nineten', 'Mizuno', 'Li-Ning', 'Karge',
    ];

    /**
     * Bundled white-fill SVGs that render as dark ink via brightness(0) on light cards.
     *
     * @var list<string>
     */
    public const INVERTED_BUNDLED_LOGOS = ['Eagle', 'Mikasa', 'Piero'];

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

        return app(BrandLogoManager::class)->url($this->logo_path);
    }

    /**
     * Bundled static artwork URL for known brands when no CMS upload is set.
     */
    public function bundledLogoUrl(): ?string
    {
        $file = self::BUNDLED_LOGOS[(string) $this->name] ?? null;

        return $file ? '/assets/'.$file : null;
    }

    public function isBundledLogoCropped(): bool
    {
        return in_array((string) $this->name, self::CROPPED_BUNDLED_LOGOS, true);
    }

    public function isBundledLogoInverted(): bool
    {
        return in_array((string) $this->name, self::INVERTED_BUNDLED_LOGOS, true);
    }

    /**
     * Effective storefront logo URL: CMS upload takes priority over bundled artwork.
     */
    public function displayLogoUrl(): ?string
    {
        return $this->logoUrl() ?? $this->bundledLogoUrl();
    }

    public function hasCustomLogo(): bool
    {
        return $this->logoUrl() !== null;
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
