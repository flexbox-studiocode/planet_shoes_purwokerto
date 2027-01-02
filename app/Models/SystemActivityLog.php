<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemActivityLog extends Model
{
    protected $table = 'system_activity_logs';

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): bool {
            throw new \LogicException('System activity log is append-only.');
        });

        static::deleting(function (): bool {
            throw new \LogicException('System activity log is append-only.');
        });
    }

    protected $fillable = [
        'occurred_at',
        'severity',
        'component',
        'event',
        'message',
        'execution_id',
        'related_type',
        'related_id',
        'duration_ms',
        'result',
        'context',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'duration_ms' => 'integer',
            'context' => 'array',
        ];
    }
}
