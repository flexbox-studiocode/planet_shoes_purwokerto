<?php

namespace App\Jobs;

use App\Models\Backup;
use App\Models\User;
use App\Services\Backup\BackupExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunBackupExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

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
}
