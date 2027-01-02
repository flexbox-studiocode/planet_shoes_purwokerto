<?php

namespace App\Jobs;

use App\Models\Backup;
use App\Models\User;
use App\Services\Audit\SystemActivityLogService;
use App\Services\Backup\BackupExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunBackupExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public int $tries = 2;

    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $backupId,
        public readonly int $actorId,
    ) {}

    public function handle(BackupExportService $exporter): void
    {
        $backup = Backup::query()->find($this->backupId);
        $actor = User::query()->find($this->actorId);

        if (! $backup || ! $actor) {
            return;
        }

        $exporter->runExport($backup, $actor);
    }

    public function failed(\Throwable $exception): void
    {
        $backup = Backup::query()->find($this->backupId);
        if (! $backup || in_array($backup->status, [Backup::STATUS_COMPLETED, Backup::STATUS_CANCELLED], true)) {
            return;
        }

        $message = 'Pekerjaan ekspor gagal setelah percobaan ulang. Periksa log teknis untuk detail.';
        $backup->update([
            'status' => Backup::STATUS_FAILED,
            'current_step' => 'Ekspor gagal di queue worker',
            'error_message' => $message,
        ]);

        app(SystemActivityLogService::class)->record(
            severity: 'error',
            component: 'backup.queue',
            event: 'backup.export_job_failed',
            message: $message,
            result: 'failed',
            executionId: $backup->backup_uid,
            related: $backup,
            context: ['exception_class' => $exception::class],
        );
    }
}
