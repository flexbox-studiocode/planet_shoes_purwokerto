<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class BackupImportStaging extends Model
{
    public const STATUS_VALIDATED = 'validated';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'staging_uid',
        'uploaded_by',
        'branch_id',
        'original_filename',
        'storage_disk',
        'storage_path',
        'archive_size',
        'checksum_sha256',
        'manifest',
        'metadata',
        'preview',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'manifest' => 'array',
            'metadata' => 'array',
            'preview' => 'array',
            'archive_size' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isImportable(): bool
    {
        return $this->status === self::STATUS_VALIDATED
            && ! $this->isExpired()
            && filled($this->storage_path)
            && Storage::disk($this->storage_disk ?: 'local')->exists((string) $this->storage_path);
    }

    public function deleteStagedFile(): void
    {
        if (filled($this->storage_path)) {
            $disk = Storage::disk($this->storage_disk ?: 'local');
            if ($disk->exists((string) $this->storage_path)) {
                $disk->delete((string) $this->storage_path);
            }
        }
    }

    public static function generateUid(): string
    {
        $date = now()->format('Ymd');

        for ($i = 0; $i < 10; $i++) {
            $candidate = 'PS-IMP-'.$date.'-'.strtoupper(bin2hex(random_bytes(3)));
            if (! static::query()->where('staging_uid', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'PS-IMP-'.$date.'-'.strtoupper(bin2hex(random_bytes(5)));
    }
}
