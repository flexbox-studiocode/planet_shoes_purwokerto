<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A physical Planet Shoes store. Branch is the tenant boundary: catalog,
 * stock, carts, promotions, events, orders, payments and shipments all hang
 * off a branch. Brands and categories remain global.
 */
class Branch extends Model
{
    public const PURWOKERTO = 'purwokerto';

    public const PURBALINGGA = 'purbalingga';

    protected $fillable = [
        'code',
        'name',
        'slug',
        'address',
        'phone',
        'whatsapp',
        'google_maps_url',
        'opening_hours',
        'latitude',
        'longitude',
        'instant_delivery_enabled',
        'instant_delivery_radius_km',
        'instant_open_time',
        'instant_close_time',
        'instant_cutoff_time',
        'instant_eta_text',
        'instant_config_version',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'instant_delivery_enabled' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'instant_delivery_radius_km' => 'integer',
            'instant_config_version' => 'integer',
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

    public function scopePurwokerto(Builder $query): void
    {
        $query->where('slug', self::PURWOKERTO);
    }

    public function scopePurbalingga(Builder $query): void
    {
        $query->where('slug', self::PURBALINGGA);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Short branch code used in order numbers (PUR / PBG).
     */
    public function code(): string
    {
        return strtoupper((string) ($this->code ?: substr($this->slug, 0, 3)));
    }

    /**
     * Branch coordinates as an ordered lat/lng pair, or null when unset.
     *
     * @return array{latitude: float, longitude: float}|null
     */
    public function coordinates(): ?array
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return [
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
        ];
    }

    /**
     * Origin footprint consumed by shipping integrations. Always prefers the
     * branch master data over any env fallback.
     *
     * @return array{name: string, phone: string, address: string, postal_code: string, latitude: ?float, longitude: ?float}
     */
    public function shippingOrigin(): array
    {
        $fallback = (array) config('shipping.origin', []);

        return [
            'name' => $this->name ?: ($fallback['name'] ?? 'Planet Shoes'),
            'phone' => (string) ($this->phone ?: ($fallback['phone'] ?? '')),
            'address' => (string) ($this->address ?: ($fallback['address'] ?? '')),
            'postal_code' => $this->postalCode() ?: (string) ($fallback['postal_code'] ?? ''),
            // Never silently fall back to legacy global coordinates: a branch's
            // own DB coordinates are the sole authoritative origin.
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
        ];
    }

    /**
     * Extract the postal code that follows the region name in the branch
     * address, e.g. "... Jawa Tengah 53114".
     */
    public function postalCode(): ?string
    {
        if (preg_match('/\b(\d{5})\b/', (string) $this->address, $matches)) {
            return $matches[1];
        }

        return null;
    }

    public function whatsAppUrl(?string $message = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->whatsapp) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits.($message ? '?text='.rawurlencode($message) : '');
    }
}
