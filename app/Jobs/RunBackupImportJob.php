<?php

namespace App\Jobs;

use App\Models\BackupImportStaging;
use App\Models\User;
use App\Services\Backup\BackupImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunBackupImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 3600;

    public array $backoff = [30, 120];

    /**
     * @param  list<string>  $selectedModules
     */
    public function __construct(
        public readonly int $stagingId,
        public readonly int $actorId,
        public readonly array $selectedModules,
        public readonly string $conflictPolicy,
        public readonly string $dependencyMode,
    ) {}

    public function handle(BackupImportService $importer): void
    {
        $staging = BackupImportStaging::query()->find($this->stagingId);
        $actor = User::query()->find($this->actorId);

        if (! $staging || ! $actor) {
            return;
        }

        $importer->runImport(
            $staging,
            $actor,
            $this->selectedModules,
            $this->conflictPolicy,
            $this->dependencyMode,
        );
    }
}
