<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupEntityMap extends Model
{
    protected $fillable = [
        'source_backup_uid',
        'module',
        'table_name',
        'external_key',
        'local_id',
        'branch_id',
    ];

    protected function casts(): array
    {
        return [
            'local_id' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
