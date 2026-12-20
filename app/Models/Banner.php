<?php

namespace App\Models;

use App\Models\Concerns\HasSortSlots;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use HasSortSlots;

    protected $fillable = [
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

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
