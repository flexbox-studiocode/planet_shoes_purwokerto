<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunBackupExportJob;
use App\Jobs\RunBackupImportJob;
use App\Models\Backup;
use App\Models\BackupImportStaging;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Backup\BackupArchiveValidator;
use App\Services\Backup\BackupExportService;
use App\Services\Backup\BackupImportService;
use App\Services\Backup\BackupModuleRegistry;
use App\Services\Backup\BackupSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function __construct(
        private readonly BackupSummaryService $summary,
        private readonly BackupExportService $exporter,
        private readonly BackupArchiveValidator $validator,
        private readonly BackupImportService $importer,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Main Backup & Restore console with 4 sections:
     * Dashboard, Ekspor Data, Impor Data, Riwayat Backup.
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user('web');
        $effectiveBranchId = $this->summary->effectiveBranchId($user);
        $activeTab = in_array($request->query('tab'), ['dashboard', 'export', 'import', 'history'], true)
            ? (string) $request->query('tab')
            : 'dashboard';

        // Dashboard statistics strictly calculated from DB within actor's scope.
        $statsBase = Backup::query()->forBranch($effectiveBranchId);
        $totalBackups = (clone $statsBase)->count();
        $successBackups = (clone $statsBase)->where('status', Backup::STATUS_COMPLETED)->count();
        $failedBackups = (clone $statsBase)->where('status', Backup::STATUS_FAILED)->count();
        $totalExportedItems = (int) (clone $statsBase)
            ->where('type', Backup::TYPE_EXPORT)
            ->where('status', Backup::STATUS_COMPLETED)
            ->sum('total_records');
        $totalArchiveBytes = (int) (clone $statsBase)
            ->where('type', Backup::TYPE_EXPORT)
            ->where('status', Backup::STATUS_COMPLETED)
            ->whereNull('deleted_archive_at')
            ->sum('archive_size');
        $lastBackup = (clone $statsBase)->latest('id')->first();

        // Module list with real counts per actor permission & branch scope.
        // Needed on both Dashboard (summary grid) and Export tab (JS tab switching).
        $modules = in_array($activeTab, ['dashboard', 'export'], true)
            ? $this->summary->moduleCounts($user, $effectiveBranchId)
            : [];
        $groups = BackupModuleRegistry::groups();
        $groupedModules = collect($modules)->groupBy('group');

        // Filter options for export form.
        $branches = $user->isSuperAdmin()
            ? Branch::query()->ordered()->get(['id', 'name', 'slug', 'code'])
            : Branch::query()->whereKey($effectiveBranchId)->get(['id', 'name', 'slug', 'code']);
        $categories = Category::query()->orderBy('name')->get(['id', 'name']);
        $brands = Brand::query()->orderBy('name')->get(['id', 'name']);

        // History query with filters.
        $historyQuery = Backup::query()
            ->with(['branch:id,name,code', 'creator:id,name'])
            ->forBranch($effectiveBranchId)
            ->latest('id');

        if ($request->filled('status')) {
            $historyQuery->where('status', (string) $request->string('status'));
        }
        if ($request->filled('type')) {
            $historyQuery->where('type', (string) $request->string('type'));
        }
        if ($request->filled('actor')) {
            $actorTerm = '%'.trim((string) $request->string('actor')).'%';
            $historyQuery->where('actor_name', 'like', $actorTerm);
        }
        if ($request->filled('module')) {
            $mod = (string) $request->string('module');
            $historyQuery->whereJsonContains('modules', $mod);
        }
        if ($request->filled('date_from')) {
            $historyQuery->whereDate('created_at', '>=', (string) $request->string('date_from'));
        }
        if ($request->filled('date_to')) {
            $historyQuery->whereDate('created_at', '<=', (string) $request->string('date_to'));
        }

        $backups = $historyQuery->paginate(15)->appends(array_merge($request->except('page'), ['tab' => 'history']));

        // Pending validated stagings for this actor.
        $stagings = BackupImportStaging::query()
            ->where('status', BackupImportStaging::STATUS_VALIDATED)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.backups.index', [
            'activeTab' => $activeTab,
            'stats' => [
                'total' => $totalBackups,
                'success' => $successBackups,
                'failed' => $failedBackups,
                'total_items' => $totalExportedItems,
                'total_size' => Backup::formatBytes($totalArchiveBytes),
                'total_size_bytes' => $totalArchiveBytes,
                'last_backup' => $lastBackup,
            ],
            'modules' => $modules,
            'groups' => $groups,
            'groupedModules' => $groupedModules,
            'branches' => $branches,
            'categories' => $categories,
            'brands' => $brands,
            'backups' => $backups,
            'stagings' => $stagings,
            'maxUploadBytes' => (int) config('backup.max_upload_bytes', 100 * 1024 * 1024),
            'maxUploadHuman' => Backup::formatBytes((int) config('backup.max_upload_bytes', 100 * 1024 * 1024)),
            'allModulesForFilter' => BackupModuleRegistry::allowedForUser($user),
        ]);
    }

    /**
     * AJAX preview endpoint computing exact record/media breakdown before export.
     */
    public function previewExport(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        $validated = $request->validate([
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['string', 'max:64'],
            'dependency_mode' => ['nullable', 'in:include,existing,strict'],
            'filter_mode' => ['nullable', 'in:all,filtered'],
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'string', 'max:64'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
        ]);

        $filters = $this->extractFilters($validated, $user);
        $preview = $this->summary->exportPreview(
            $user,
            $validated['modules'],
            $filters,
            (string) ($validated['dependency_mode'] ?? 'include'),
        );

        return response()->json($preview);
    }

    /**
     * Execute export of selected modules into an organized ZIP archive.
     */
    public function export(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        $validated = $request->validate([
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['string', 'max:64'],
            'dependency_mode' => ['nullable', 'in:include,existing,strict'],
            'filter_mode' => ['nullable', 'in:all,filtered'],
            'branch_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'string', 'max:64'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
        ]);

        $filters = $this->extractFilters($validated, $user);
        $dependencyMode = (string) ($validated['dependency_mode'] ?? 'include');

        try {
            $preview = $this->summary->exportPreview($user, $validated['modules'], $filters, $dependencyMode);
            $queueAvailable = config('backup.use_queue', true) && config('queue.default') !== 'sync';
            $syncThreshold = (int) config('backup.sync_max_estimated_bytes', 50 * 1024 * 1024);
            if (! $queueAvailable && (int) $preview['estimated_archive_bytes'] > $syncThreshold) {
                throw new RuntimeException('Backup ini terlalu besar untuk diproses langsung. Aktifkan database/Redis queue dan worker backup terlebih dahulu.');
            }

            $backup = $this->exporter->createExportRecord($user, $validated['modules'], $filters, $dependencyMode, $preview);

            if ($queueAvailable) {
                RunBackupExportJob::dispatch($backup->id, $user->id)->onQueue((string) config('backup.queue_name', 'backups'));

                return redirect()
                    ->route('admin.backups.show', $backup)
                    ->with('success', "Backup {$backup->backup_uid} telah dijadwalkan dan sedang diproses.");
            }

            $completed = $this->exporter->runExport($backup, $user);

            return redirect()
                ->route('admin.backups.show', $completed)
                ->with('success', "Backup {$completed->backup_uid} berhasil dibuat ({$completed->total_records} record, {$completed->total_files} file media, {$completed->formattedSize()}).");
        } catch (RuntimeException $e) {
            return redirect()
                ->route('admin.backups.index', ['tab' => 'export'])
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Step 1 of import: upload ZIP, validate integrity/checksums/security, create staging preview.
     */
    public function uploadImport(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');
        $maxKb = max(1, (int) ceil(((int) config('backup.max_upload_bytes', 100 * 1024 * 1024)) / 1024));

        $request->validate([
            'archive' => ['required', 'file', 'mimes:zip', 'max:'.$maxKb],
        ], [
            'archive.required' => 'Pilih file arsip ZIP backup Planet Shoes.',
            'archive.mimes' => 'Format file harus ZIP (.zip).',
            'archive.max' => 'Ukuran file melebihi batas maksimum.',
        ]);

        try {
            $staging = $this->validator->stageUploadedArchive($request->file('archive'), $user);

            return redirect()
                ->route('admin.backups.imports.preview', $staging)
                ->with('success', 'Arsip berhasil divalidasi. Silakan tinjau preview modul dan konflik sebelum mengimpor.');
        } catch (RuntimeException $e) {
            return redirect()
                ->route('admin.backups.index', ['tab' => 'import'])
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Step 2 of import: show validated preview before admin confirms execution.
     */
    public function previewImport(Request $request, BackupImportStaging $staging): View
    {
        /** @var User $user */
        $user = $request->user('web');

        if (! $user->isSuperAdmin() && (int) $staging->branch_id !== (int) $user->branch_id) {
            abort(403, 'Anda tidak memiliki akses ke arsip staging cabang lain.');
        }

        return view('admin.backups.import-preview', [
            'staging' => $staging,
            'preview' => $staging->preview ?? [],
            'manifest' => $staging->manifest ?? [],
            'metadata' => $staging->metadata ?? [],
            'isImportable' => $staging->isImportable(),
        ]);
    }

    /**
     * Step 3 of import: confirm and execute transactional import from staging.
     */
    public function runImport(Request $request, BackupImportStaging $staging): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        $validated = $request->validate([
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['string', 'max:64'],
            'conflict_policy' => ['required', 'in:skip,update,create_new'],
            'dependency_mode' => ['nullable', 'in:include,existing,strict'],
            'confirm_import' => ['accepted'],
        ], [
            'confirm_import.accepted' => 'Centang konfirmasi sebelum menjalankan proses impor.',
        ]);

        try {
            if (config('backup.use_queue', true) && config('queue.default') !== 'sync') {
                RunBackupImportJob::dispatch(
                    $staging->id,
                    $user->id,
                    $validated['modules'],
                    (string) $validated['conflict_policy'],
                    (string) ($validated['dependency_mode'] ?? 'existing'),
                )->onQueue((string) config('backup.queue_name', 'backups'));

                return redirect()
                    ->route('admin.backups.index', ['tab' => 'history'])
                    ->with('success', 'Proses impor telah dijadwalkan di background.');
            }

            $backup = $this->importer->runImport(
                $staging,
                $user,
                $validated['modules'],
                (string) $validated['conflict_policy'],
                (string) ($validated['dependency_mode'] ?? 'existing'),
            );

            $flashType = $backup->status === Backup::STATUS_COMPLETED ? 'success' : 'error';
            $message = $backup->status === Backup::STATUS_COMPLETED
                ? "Impor {$backup->backup_uid} berhasil diselesaikan."
                : "Impor {$backup->backup_uid} gagal pada sebagian modul. Periksa laporan di bawah.";

            return redirect()
                ->route('admin.backups.show', $backup)
                ->with($flashType, $message);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('admin.backups.imports.preview', $staging)
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Cancel a pending staged import.
     */
    public function cancelImport(Request $request, BackupImportStaging $staging): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');
        $this->importer->cancelStaging($staging, $user);

        return redirect()
            ->route('admin.backups.index', ['tab' => 'import'])
            ->with('success', "Impor {$staging->staging_uid} telah dibatalkan dan file staging dihapus.");
    }

    /**
     * Detailed report page for a single export/import backup record.
     */
    public function show(Request $request, Backup $backup): View
    {
        /** @var User $user */
        $user = $request->user('web');
        $this->authorizeBackupRecord($user, $backup);

        $signedDownloadUrl = null;
        if ($backup->hasDownloadableArchive() && $user->canManage('download-backups')) {
            $signedDownloadUrl = URL::temporarySignedRoute(
                'admin.backups.download-signed',
                now()->addMinutes(15),
                ['backup' => $backup->id],
            );
        }

        return view('admin.backups.show', [
            'backup' => $backup->load(['branch', 'creator', 'archiveDeleter']),
            'signedDownloadUrl' => $signedDownloadUrl,
        ]);
    }

    /**
     * Progress polling endpoint for active backup/restore jobs.
     */
    public function status(Request $request, Backup $backup): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('web');
        $this->authorizeBackupRecord($user, $backup);

        return response()->json([
            'id' => $backup->id,
            'backup_uid' => $backup->backup_uid,
            'status' => $backup->status,
            'status_label' => $backup->statusLabel(),
            'progress' => (int) $backup->progress,
            'current_step' => $backup->current_step,
            'total_records' => (int) $backup->total_records,
            'estimated_total_records' => (int) ($backup->summary['total_records'] ?? 0),
            'processed_records' => (int) $backup->processed_records,
            'total_files' => (int) ($backup->summary['total_files'] ?? $backup->total_files),
            'processed_files' => (int) $backup->processed_files,
            'archive_size' => (int) $backup->archive_size,
            'temp_archive_size' => (int) $backup->temp_archive_size,
            'temp_archive_size_human' => Backup::formatBytes((int) $backup->temp_archive_size),
            'started_at' => $backup->started_at?->toIso8601String(),
            'completed_at' => $backup->completed_at?->toIso8601String(),
            'processing_duration_ms' => (int) $backup->processing_duration_ms,
            'archive_size_human' => $backup->formattedSize(),
            'error_message' => $backup->error_message,
        ]);
    }

    /**
     * Authorized private archive download.
     */
    public function download(Request $request, Backup $backup): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user('web');
        $this->authorizeBackupRecord($user, $backup);

        abort_unless($backup->hasDownloadableArchive(), 404, 'Arsip backup tidak tersedia, sudah dihapus, atau telah kedaluwarsa.');

        $diskName = $backup->storage_disk ?: 'local';
        $path = (string) $backup->storage_path;
        $safeFilename = basename(preg_replace('/[^a-zA-Z0-9._-]/', '-', (string) $backup->filename) ?: 'planet-shoes-backup.zip');

        $this->audit->record(
            action: 'backup.downloaded',
            auditable: $backup,
            actor: $user,
            branchId: $backup->branch_id,
            metadata: ['backup_uid' => $backup->backup_uid, 'filename' => $safeFilename],
        );

        return Storage::disk($diskName)->download($path, $safeFilename, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Delete only the ZIP file from private storage while preserving the immutable audit record.
     */
    public function destroy(Request $request, Backup $backup): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        if (! $user->canManage('delete-backups')) {
            abort(403, 'Hanya Super Admin yang dapat menghapus arsip backup.');
        }

        if (! $backup->canDeleteArchive()) {
            return redirect()
                ->route('admin.backups.show', $backup)
                ->with('error', 'Arsip tidak dapat dihapus karena sudah terhapus atau masih dalam masa retensi.');
        }

        $disk = Storage::disk($backup->storage_disk ?: 'local');
        if ($backup->storage_path && $disk->exists($backup->storage_path)) {
            $disk->delete($backup->storage_path);
        }

        $backup->update([
            'storage_path' => null,
            'deleted_archive_at' => now(),
            'deleted_archive_by' => $user->id,
        ]);

        $this->audit->record(
            action: 'backup.archive_deleted',
            auditable: $backup,
            actor: $user,
            branchId: $backup->branch_id,
            metadata: ['backup_uid' => $backup->backup_uid, 'filename' => $backup->filename],
        );

        return redirect()
            ->route('admin.backups.index', ['tab' => 'history'])
            ->with('success', "File arsip {$backup->backup_uid} berhasil dihapus. Riwayat audit tetap dipertahankan.");
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');
        abort_unless($user->canManage('delete-backups'), 403);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $deleted = 0;
        $failed = 0;
        $freedBytes = 0;

        foreach (Backup::query()->whereIn('id', $validated['ids'])->get() as $backup) {
            if (! $backup->canDeleteArchive()) {
                $failed++;

                continue;
            }

            $disk = Storage::disk($backup->storage_disk ?: 'local');
            $bytes = $backup->archive_size;

            if ($backup->storage_path && $disk->exists($backup->storage_path) && ! $disk->delete($backup->storage_path)) {
                $failed++;

                continue;
            }

            $backup->update([
                'storage_path' => null,
                'deleted_archive_at' => now(),
                'deleted_archive_by' => $user->id,
            ]);
            $deleted++;
            $freedBytes += (int) $bytes;

            $this->audit->record(
                action: 'backup.archive_deleted',
                auditable: $backup,
                actor: $user,
                branchId: $backup->branch_id,
                metadata: ['backup_uid' => $backup->backup_uid, 'filename' => $backup->filename, 'bulk' => true],
            );
        }

        $message = "{$deleted} arsip dihapus".($freedBytes > 0 ? ', '.Backup::formatBytes((int) $freedBytes).' dibebaskan' : '.');
        if ($failed > 0) {
            $message .= " {$failed} arsip dilewati karena sedang diproses, belum memenuhi retensi, atau tidak dapat dihapus.";
        }

        return redirect()
            ->route('admin.backups.index', ['tab' => 'history'])
            ->with($failed > 0 ? 'error' : 'success', $message);
    }

    private function authorizeBackupRecord(User $user, Backup $backup): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if ($backup->branch_id === null || (int) $backup->branch_id !== (int) $user->branch_id) {
            abort(403, 'Anda tidak memiliki akses ke arsip backup cabang ini.');
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function extractFilters(array $validated, User $user): array
    {
        $branchId = $user->isSuperAdmin()
            ? (isset($validated['branch_id']) && $validated['branch_id'] !== '' ? (int) $validated['branch_id'] : null)
            : $user->branch_id;

        $mode = ($validated['filter_mode'] ?? 'all') === 'filtered' ? 'filtered' : 'all';

        $filters = [
            'mode' => $mode,
            'branch_id' => $branchId,
        ];

        if ($mode === 'filtered') {
            foreach (['date_from', 'date_to', 'status', 'category_id', 'brand_id'] as $key) {
                if (isset($validated[$key]) && $validated[$key] !== '' && $validated[$key] !== null) {
                    $filters[$key] = $validated[$key];
                }
            }
        }

        return $filters;
    }
}
