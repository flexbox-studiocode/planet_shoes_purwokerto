<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = [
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
        ];
    }
}
