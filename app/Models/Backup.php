<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Backup extends Model
{
    public const TYPE_EXPORT = 'export';

    public const TYPE_IMPORT = 'import';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Menunggu',
        self::STATUS_PROCESSING => 'Diproses',
        self::STATUS_COMPLETED => 'Berhasil',
        self::STATUS_FAILED => 'Gagal',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'backup_uid',
        'type',
        'filename',
        'storage_disk',
        'storage_path',
        'created_by',
        'actor_name',
        'actor_role',
        'branch_id',
        'scope_label',
        'modules',
        'filters',
        'dependency_mode',
        'conflict_policy',
        'status',
        'progress',
        'current_step',
        'format_version',
        'total_records',
        'processed_records',
        'total_files',
        'processed_files',
        'archive_size',
        'temp_archive_size',
        'processing_duration_ms',
        'checksum_sha256',
        'summary',
        'report',
        'error_message',
        'expires_at',
        'completed_at',
        'started_at',
        'deleted_archive_at',
        'deleted_archive_by',
    ];

    protected function casts(): array
    {
        return [
            'modules' => 'array',
            'filters' => 'array',
            'summary' => 'array',
            'report' => 'array',
            'progress' => 'integer',
            'total_records' => 'integer',
            'processed_records' => 'integer',
            'total_files' => 'integer',
            'processed_files' => 'integer',
            'archive_size' => 'integer',
            'temp_archive_size' => 'integer',
            'processing_duration_ms' => 'integer',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'started_at' => 'datetime',
            'deleted_archive_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function archiveDeleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_archive_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $id = $branch instanceof Branch ? $branch->id : $branch;
        $query->where('backups.branch_id', $id);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    public function typeLabel(): string
    {
        return $this->type === self::TYPE_IMPORT ? 'Impor' : 'Ekspor';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function hasDownloadableArchive(): bool
    {
        if ($this->type !== self::TYPE_EXPORT) {
            return false;
        }

        if ($this->status !== self::STATUS_COMPLETED) {
            return false;
        }

        if ($this->deleted_archive_at !== null || blank($this->storage_path)) {
            return false;
        }

        if ($this->isExpired()) {
            return false;
        }

        return Storage::disk($this->storage_disk ?: 'local')->exists((string) $this->storage_path);
    }

    public function canDeleteArchive(): bool
    {
        if ($this->deleted_archive_at !== null || blank($this->storage_path)) {
            return false;
        }

        $minDays = (int) config('backup.min_retention_days_before_delete', 0);
        if ($minDays > 0 && $this->created_at && $this->created_at->diffInDays(now()) < $minDays) {
            return false;
        }

        return true;
    }

    public function formattedSize(): string
    {
        return self::formatBytes((int) $this->archive_size);
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $power);

        return number_format($value, $power === 0 ? 0 : 2, ',', '.').' '.$units[$power];
    }

    public static function generateUid(string $prefix = 'PS-BKP'): string
    {
        $date = now()->format('Ymd');

        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix.'-'.$date.'-'.strtoupper(bin2hex(random_bytes(3)));
            if (! static::query()->where('backup_uid', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $prefix.'-'.$date.'-'.strtoupper(bin2hex(random_bytes(5)));
    }
}
