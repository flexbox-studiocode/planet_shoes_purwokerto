<?php

namespace App\Services\Backup;

use App\Models\Backup;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintMessage;
use App\Models\CustomerAddress;
use App\Models\EventImage;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentNotification;
use App\Models\PaymentProof;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\ReturnInspection;
use App\Models\ReturnItem;
use App\Models\ReturnPolicy;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\ShipmentApiLog;
use App\Models\ShipmentTrackingHistory;
use App\Models\ShippingWebhookEvent;
use App\Models\StockReservation;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Audit\SystemActivityLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Generates organized, versioned, checksum-verified ZIP backup archives for
 * any combination of the 16 supported Planet Shoes CMS modules.
 */
class BackupExportService
{
    private static ?\WeakReference $listenerDispatcher = null;

    private static ?self $activeInstance = null;

    private bool $measureQueries = false;

    private int $queryCount = 0;

    private float $queryDurationMs = 0.0;

    /** @var list<string> */
    private array $jsonTempFiles = [];

    public function __construct(
        private readonly BackupSummaryService $summary,
        private readonly BackupMediaService $media,
        private readonly AuditLogService $audit,
        private readonly SystemActivityLogService $systemLog,
    ) {
        $this->ensureQueryListener();
    }

    private function ensureQueryListener(): void
    {
        $dispatcher = DB::connection()->getEventDispatcher();
        if ($dispatcher === null || self::$listenerDispatcher?->get() === $dispatcher) {
            return;
        }

        self::$listenerDispatcher = \WeakReference::create($dispatcher);
        DB::listen(static function ($event): void {
            $instance = self::$activeInstance;
            if ($instance !== null && $instance->measureQueries) {
                $instance->queryCount++;
                $instance->queryDurationMs += (float) $event->time;
            }
        });
    }

    /**
     * Create a Backup record and immediately run the export (or let a queue job call runExport()).
     *
     * @param  list<string>  $selectedModules
     * @param  array<string, mixed>  $filters
     */
    public function createExportRecord(
        User $actor,
        array $selectedModules,
        array $filters = [],
        string $dependencyMode = 'include',
        ?array $preview = null,
    ): Backup {
        if (! $actor->canManage('export-backups')) {
            abort(403, 'Anda tidak memiliki izin untuk mengekspor backup.');
        }

        $preview ??= $this->summary->exportPreview($actor, $selectedModules, $filters, $dependencyMode);

        if ($preview['resolved_modules'] === []) {
            throw new RuntimeException('Pilih minimal satu modul yang diizinkan untuk diekspor.');
        }

        if ($dependencyMode === 'strict' && $preview['missing_dependencies'] !== []) {
            $missingNames = array_map(function (array $item): string {
                $depLabel = BackupModuleRegistry::get($item['depends_on'])['label'] ?? $item['depends_on'];
                $modLabel = BackupModuleRegistry::get($item['module'])['label'] ?? $item['module'];

                return "{$modLabel} memerlukan {$depLabel}";
            }, $preview['missing_dependencies']);

            throw new RuntimeException('Dependensi wajib belum terpenuhi: '.implode(', ', $missingNames).'.');
        }

        $uid = Backup::generateUid('PS-BKP');
        $dateSlug = now()->format('Y-m-d');
        $shortId = strtolower(substr($uid, -6));
        $branchSuffix = $preview['branch_id']
            ? '-'.(Branch::query()->whereKey($preview['branch_id'])->value('slug') ?? 'branch')
            : '';
        $filename = "planet-shoes-backup-{$dateSlug}{$branchSuffix}-{$shortId}.zip";

        return Backup::create([
            'backup_uid' => $uid,
            'type' => Backup::TYPE_EXPORT,
            'filename' => $filename,
            'storage_disk' => (string) config('backup.storage_disk', 'local'),
            'storage_path' => null,
            'created_by' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role,
            'branch_id' => $preview['branch_id'],
            'scope_label' => $preview['scope_label'],
            'modules' => $preview['resolved_modules'],
            'filters' => $this->sanitizeFilters($filters, $preview['branch_id']),
            'dependency_mode' => $dependencyMode,
            'status' => Backup::STATUS_PENDING,
            'progress' => 0,
            'current_step' => 'Menunggu eksekusi',
            'format_version' => (string) config('backup.format_version', '1.0'),
            'summary' => $preview,
            'expires_at' => now()->addDays((int) config('backup.archive_expiration_days', 30)),
        ]);
    }

    /**
     * Execute an export job and persist the final ZIP archive to private storage.
     */
    public function runExport(Backup $backup, User $actor): Backup
    {
        $startedAt = microtime(true);
        $this->ensureQueryListener();
        $this->queryCount = 0;
        $this->queryDurationMs = 0.0;
        $this->measureQueries = true;
        self::$activeInstance = $this;
        $this->jsonTempFiles = [];
        $this->media->resetExportInspectionCache();
        $diskName = $backup->storage_disk ?: 'local';
        $storageDir = trim((string) config('backup.storage_directory', 'backups'), '/');
        $relativeArchivePath = $storageDir.'/'.$backup->filename;
        $tmpFile = null;

        try {
            $backup->update([
                'status' => Backup::STATUS_PROCESSING,
                'progress' => 5,
                'current_step' => 'Menyiapkan arsip backup',
                'started_at' => now(),
                'processed_records' => 0,
                'processed_files' => 0,
                'temp_archive_size' => 0,
                'processing_duration_ms' => null,
            ]);

            $branchId = $this->summary->effectiveBranchId($actor, $backup->branch_id ? (int) $backup->branch_id : null);
            $modules = BackupModuleRegistry::orderModules($backup->modules ?? []);
            $filters = $backup->filters ?? [];

            $tmpDir = storage_path('app/private/backups/tmp');
            if (! is_dir($tmpDir)) {
                mkdir($tmpDir, 0750, true);
            }
            $tmpFile = $tmpDir.'/'.$backup->backup_uid.'-'.bin2hex(random_bytes(4)).'.zip';

            $zip = new ZipArchive;
            $opened = $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            if ($opened !== true) {
                throw new RuntimeException('Gagal membuat arsip ZIP sementara.');
            }
            $fileChecksums = [];
            $mediaEntries = [];
            $seenMedia = [];
            $moduleRecordCounts = [];
            $moduleBreakdowns = [];
            $processedRecords = 0;
            $processedFiles = 0;
            $processedMediaBytes = 0;
            $progressBatch = max(1, (int) config('backup.progress_media_batch', 50));
            $expectedRecords = max(0, (int) ($backup->summary['total_records'] ?? 0));
            $expectedFiles = max(0, (int) ($backup->summary['total_files'] ?? 0));
            $onMediaAdded = function (int $bytes) use (
                &$processedRecords,
                &$processedFiles,
                &$processedMediaBytes,
                $progressBatch,
                $expectedRecords,
                $expectedFiles,
                $backup,
                $tmpFile,
            ): void {
                $processedFiles++;
                $processedMediaBytes += $bytes;
                if ($processedFiles % $progressBatch !== 0) {
                    return;
                }

                $ratio = ($expectedRecords + $expectedFiles) > 0
                    ? (($processedRecords + $processedFiles) / ($expectedRecords + $expectedFiles))
                    : 0.1;
                $backup->update([
                    'progress' => min(94, max(5, (int) round(10 + 80 * $ratio))),
                    'processed_files' => $processedFiles,
                    'temp_archive_size' => is_file($tmpFile) ? (int) filesize($tmpFile) : 0,
                    'current_step' => 'Mengemas media ('.number_format($processedFiles, 0, ',', '.').' file, '.Backup::formatBytes($processedMediaBytes).' sumber)',
                ]);
            };
            $this->media->setProgressCallback($onMediaAdded);
            $branchLookup = Branch::query()->get()->keyBy('id');
            $branchSlugs = $branchLookup->mapWithKeys(fn (Branch $b) => [$b->id => $b->slug])->all();

            // Always export branch reference metadata (non-sensitive) for cross-env mapping.
            $branchesPayload = $branchLookup
                ->when($branchId !== null, fn ($c) => $c->where('id', $branchId))
                ->map(fn (Branch $b) => [
                    'slug' => $b->slug,
                    'code' => $b->code,
                    'name' => $b->name,
                    'address' => $b->address,
                    'phone' => $b->phone,
                    'whatsapp' => $b->whatsapp,
                    'opening_hours' => $b->opening_hours,
                    'is_active' => (bool) $b->is_active,
                ])
                ->values()
                ->all();
            $this->addJson($zip, 'backup/references/branches.json', $branchesPayload, $fileChecksums);

            $totalSteps = max(1, count($modules));
            $step = 0;
            $moduleExportStarted = microtime(true);

            foreach ($modules as $moduleKey) {
                if (! $this->summary->canExportModule($actor, $moduleKey, $branchId)) {
                    throw new RuntimeException('Akses ditolak untuk modul: '.$moduleKey);
                }

                $step++;
                $backup->update([
                    'progress' => min(90, (int) round(10 + (($step - 1) / $totalSteps) * 75)),
                    'current_step' => 'Mengekspor '.(BackupModuleRegistry::get($moduleKey)['label'] ?? $moduleKey),
                ]);

                $exportResult = $this->exportModule(
                    $zip,
                    $moduleKey,
                    $branchId,
                    $filters,
                    $branchSlugs,
                    $actor,
                    $fileChecksums,
                    $mediaEntries,
                    $seenMedia,
                );

                $moduleRecordCounts[$moduleKey] = $exportResult['counts'];
                $moduleBreakdowns[$moduleKey] = $exportResult['total'];
                $processedRecords += $exportResult['total'];
                $backup->update([
                    'processed_records' => $processedRecords,
                    'processed_files' => $processedFiles,
                    'temp_archive_size' => is_file($tmpFile) ? (int) filesize($tmpFile) : 0,
                    'progress' => min(94, (int) round(10 + (80 * $step / $totalSteps))),
                    'current_step' => 'Selesai '.(BackupModuleRegistry::get($moduleKey)['label'] ?? $moduleKey),
                ]);
            }
            $moduleExportMs = (int) round((microtime(true) - $moduleExportStarted) * 1000);

            // Write media manifest inside archive.
            $this->addJson($zip, 'backup/media-manifest.json', $mediaEntries, $fileChecksums);

            // Build metadata.json (no secrets, no credentials).
            $metadata = [
                'backup_id' => $backup->backup_uid,
                'app_name' => config('app.name', 'Planet Shoes'),
                'app_source' => config('backup.app_source', 'planet-shoes'),
                'format_version' => (string) config('backup.format_version', '1.0'),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'created_at' => now()->toIso8601String(),
                'timezone' => config('app.timezone', 'Asia/Jakarta'),
                'actor_name' => $actor->name,
                'actor_role' => $actor->role,
                'scope_label' => $backup->scope_label,
                'branch_slug' => $branchId ? ($branchSlugs[$branchId] ?? null) : null,
                'filters' => $filters,
                'dependency_mode' => $backup->dependency_mode,
            ];
            $this->addJson($zip, 'backup/metadata.json', $metadata, $fileChecksums);

            // Build manifest.json (self-describing, versioned, checksum-verified).
            $manifest = [
                'backup_id' => $backup->backup_uid,
                'format_version' => (string) config('backup.format_version', '1.0'),
                'schema_version' => $this->latestMigrationVersion(),
                'app_source' => (string) config('backup.app_source', 'planet-shoes'),
                'created_at' => now()->toIso8601String(),
                'timezone' => config('app.timezone', 'Asia/Jakarta'),
                'branch_slug' => $branchId ? ($branchSlugs[$branchId] ?? null) : null,
                'scope_label' => $backup->scope_label,
                'modules' => $modules,
                'dependencies' => array_map(
                    fn (string $m) => [
                        'module' => $m,
                        'required' => BackupModuleRegistry::get($m)['required_dependencies'] ?? [],
                        'optional' => BackupModuleRegistry::get($m)['optional_dependencies'] ?? [],
                    ],
                    $modules,
                ),
                'record_counts' => $moduleRecordCounts,
                'module_totals' => $moduleBreakdowns,
                'total_records' => array_sum($moduleBreakdowns),
                'total_media_files' => count($mediaEntries),
                'total_files' => count($fileChecksums) + count($mediaEntries) + 1,
                'file_checksums' => $fileChecksums,
                'media_files' => $mediaEntries,
                'security' => [
                    'excludes_credentials' => true,
                    'excludes_passwords' => true,
                    'private_media_separated' => true,
                    'doit_gateway_preserved_disabled' => true,
                ],
            ];
            $manifestChecksumSink = [];
            $this->addJson($zip, 'backup/manifest.json', $manifest, $manifestChecksumSink);

            $zipFinalizeStarted = microtime(true);
            if (! $zip->close()) {
                throw new RuntimeException('Gagal menutup arsip ZIP backup.');
            }
            $this->cleanupJsonTempFiles();
            $zipFinalizeMs = (int) round((microtime(true) - $zipFinalizeStarted) * 1000);

            $archiveSize = (int) filesize($tmpFile);
            $backup->update(['temp_archive_size' => $archiveSize, 'current_step' => 'Memverifikasi checksum SHA-256 arsip']);
            $checksumStarted = microtime(true);
            $archiveChecksum = hash_file('sha256', $tmpFile);
            if ($archiveChecksum === false) {
                throw new RuntimeException('Gagal menghitung checksum arsip.');
            }
            $checksumMs = (int) round((microtime(true) - $checksumStarted) * 1000);

            // Persist safely to private storage disk.
            $stream = fopen($tmpFile, 'rb');
            if ($stream === false) {
                throw new RuntimeException('Gagal membaca arsip sementara untuk penyimpanan.');
            }
            $storageCopyStarted = microtime(true);
            $written = Storage::disk($diskName)->put($relativeArchivePath, $stream);
            fclose($stream);
            $storageCopyMs = (int) round((microtime(true) - $storageCopyStarted) * 1000);

            if (! $written) {
                throw new RuntimeException('Gagal menyimpan arsip backup ke private storage.');
            }

            @unlink($tmpFile);
            $tmpFile = null;

            $backup->update([
                'storage_path' => $relativeArchivePath,
                'status' => Backup::STATUS_COMPLETED,
                'progress' => 100,
                'current_step' => 'Backup selesai',
                'total_records' => array_sum($moduleBreakdowns),
                'total_files' => count($mediaEntries),
                'archive_size' => $archiveSize,
                'checksum_sha256' => $archiveChecksum,
                'completed_at' => now(),
                'processed_records' => array_sum($moduleBreakdowns),
                'processed_files' => count($mediaEntries),
                'temp_archive_size' => $archiveSize,
                'processing_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'report' => [
                    'status' => 'completed',
                    'modules' => $modules,
                    'record_counts' => $moduleRecordCounts,
                    'module_totals' => $moduleBreakdowns,
                    'media_count' => count($mediaEntries),
                    'archive_size' => $archiveSize,
                    'archive_checksum_sha256' => $archiveChecksum,
                    'performance' => [
                        'module_export_ms' => $moduleExportMs,
                        'zip_finalize_ms' => $zipFinalizeMs,
                        'archive_checksum_ms' => $checksumMs,
                        'media_checksum_ms' => $this->media->checksumMetrics()['duration_ms'],
                        'media_checksum_bytes' => $this->media->checksumMetrics()['bytes'],
                        'storage_copy_ms' => $storageCopyMs,
                        'total_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                        'database_query_count' => $this->queryCount,
                        'database_query_ms' => (int) round($this->queryDurationMs),
                        'peak_memory_bytes' => memory_get_peak_usage(true),
                        'media_source_bytes' => $processedMediaBytes,
                    ],
                ],
            ]);
            $this->measureQueries = false;
            self::$activeInstance = null;
            $this->media->resetExportInspectionCache();

            $this->audit->record(
                action: 'backup.exported',
                auditable: $backup,
                actor: $actor,
                branchId: $branchId,
                metadata: [
                    'backup_uid' => $backup->backup_uid,
                    'modules' => $modules,
                    'total_records' => $backup->total_records,
                    'total_files' => $backup->total_files,
                    'archive_size' => $archiveSize,
                ],
            );
            $this->systemLog->record(
                severity: 'info',
                component: 'backup.export',
                event: 'backup.export_completed',
                message: 'Ekspor backup selesai dan checksum arsip terverifikasi.',
                result: 'success',
                executionId: $backup->backup_uid,
                related: $backup,
                durationMs: $backup->processing_duration_ms,
                context: $backup->report['performance'] ?? [],
            );

            return $backup->fresh();
        } catch (Throwable $e) {
            $this->measureQueries = false;
            self::$activeInstance = null;
            $this->media->resetExportInspectionCache();
            $this->cleanupJsonTempFiles();
            if ($tmpFile !== null && is_file($tmpFile)) {
                @unlink($tmpFile);
            }

            $safeMessage = $this->sanitizeErrorMessage($e);

            $backup->update([
                'status' => Backup::STATUS_FAILED,
                'current_step' => 'Backup gagal',
                'error_message' => $safeMessage,
                'report' => [
                    'status' => 'failed',
                    'error' => $safeMessage,
                ],
            ]);

            $this->audit->record(
                action: 'backup.export_failed',
                auditable: $backup,
                actor: $actor,
                branchId: $backup->branch_id,
                metadata: [
                    'backup_uid' => $backup->backup_uid,
                    'error' => $safeMessage,
                ],
            );
            $this->systemLog->record(
                severity: 'error',
                component: 'backup.export',
                event: 'backup.export_failed',
                message: $safeMessage,
                result: 'failed',
                executionId: $backup->backup_uid,
                related: $backup,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                context: ['exception_class' => $e::class],
            );

            throw new RuntimeException($safeMessage, 0, $e);
        }
    }

    /**
     * Export one module into the ZIP archive.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $branchSlugs
     * @param  array<string, string>  $fileChecksums
     * @param  list<array<string, mixed>>  $mediaEntries
     * @param  array<string, bool>  $seenMedia
     * @return array{counts: array<string, int>, total: int}
     */
    private function exportModule(
        ZipArchive $zip,
        string $module,
        ?int $branchId,
        array $filters,
        array $branchSlugs,
        User $actor,
        array &$fileChecksums,
        array &$mediaEntries,
        array &$seenMedia,
    ): array {
        $counts = [];
        $total = 0;

        switch ($module) {
            case 'categories':
                $rows = $this->summary->categoryQuery($filters)->orderBy('id')->get();
                $slugMap = Category::query()->pluck('slug', 'id')->all();
                $data = $rows->map(function (Category $c) use ($slugMap, $zip, &$mediaEntries, &$seenMedia): array {
                    if ($c->image_path) {
                        $m = $this->media->addToArchive($zip, 'categories', 'categories', 'public', $c->image_path, 'public', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => $c->slug,
                        'slug' => $c->slug,
                        'parent_slug' => $c->parent_id ? ($slugMap[$c->parent_id] ?? null) : null,
                        'name' => $c->name,
                        'description' => $c->description,
                        'image_path' => $c->image_path,
                        'is_active' => (bool) $c->is_active,
                        'sort_order' => (int) $c->sort_order,
                        'sort_slot' => $c->sort_slot,
                        'created_at' => $c->created_at?->toIso8601String(),
                        'updated_at' => $c->updated_at?->toIso8601String(),
                    ];
                })->values()->all();
                $this->addJson($zip, 'backup/categories/categories.json', $data, $fileChecksums);
                $counts['categories'] = count($data);
                $total = count($data);
                break;

            case 'brands':
                $rows = $this->summary->brandQuery($filters)->orderBy('id')->get();
                $data = $rows->map(function (Brand $b) use ($zip, &$mediaEntries, &$seenMedia): array {
                    if ($b->logo_path) {
                        $m = $this->media->addToArchive($zip, 'brands', 'brands', 'public', $b->logo_path, 'public', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => $b->slug,
                        'slug' => $b->slug,
                        'name' => $b->name,
                        'logo_path' => $b->logo_path,
                        'is_active' => (bool) $b->is_active,
                        'sort_order' => (int) $b->sort_order,
                        'sort_slot' => $b->sort_slot,
                        'created_at' => $b->created_at?->toIso8601String(),
                        'updated_at' => $b->updated_at?->toIso8601String(),
                    ];
                })->values()->all();
                $this->addJson($zip, 'backup/brands/brands.json', $data, $fileChecksums);
                $counts['brands'] = count($data);
                $total = count($data);
                break;

            case 'products':
                $products = $this->summary->productQuery($branchId, $filters)
                    ->with(['category:id,slug', 'brand:id,slug', 'branch:id,slug'])
                    ->orderBy('id')
                    ->get();
                $productIds = $products->pluck('id');
                $productKeyById = [];
                $productsData = $products->map(function (Product $p) use (&$productKeyById, $branchSlugs): array {
                    $bSlug = $p->branch?->slug ?? ($branchSlugs[$p->branch_id] ?? null);
                    $key = ($bSlug ?: 'global').':'.$p->slug;
                    $productKeyById[$p->id] = $key;

                    return [
                        'external_key' => $key,
                        'branch_slug' => $bSlug,
                        'category_slug' => $p->category?->slug,
                        'brand_slug' => $p->brand?->slug,
                        'name' => $p->name,
                        'slug' => $p->slug,
                        'description' => $p->description,
                        'status' => $p->status instanceof \BackedEnum ? $p->status->value : (string) $p->status,
                        'is_featured' => (bool) $p->is_featured,
                        'meta_title' => $p->meta_title,
                        'meta_description' => $p->meta_description,
                        'sort_order' => (int) $p->sort_order,
                        'sort_slot' => $p->sort_slot,
                        'created_at' => $p->created_at?->toIso8601String(),
                        'updated_at' => $p->updated_at?->toIso8601String(),
                    ];
                })->values()->all();

                $variants = ProductVariant::query()->whereIn('product_id', $productIds)->orderBy('id')->get();
                $variantsData = $variants->map(function (ProductVariant $v) use ($productKeyById, $branchSlugs): array {
                    $bSlug = $branchSlugs[$v->branch_id] ?? null;

                    return [
                        'external_key' => ($bSlug ?: 'global').':'.$v->sku,
                        'product_key' => $productKeyById[$v->product_id] ?? null,
                        'branch_slug' => $bSlug,
                        'sku' => $v->sku,
                        'size' => $v->size,
                        'color' => $v->color,
                        'weight_grams' => $v->weight_grams,
                        'price' => (string) $v->price,
                        'compare_at_price' => $v->compare_at_price !== null ? (string) $v->compare_at_price : null,
                        'is_active' => (bool) $v->is_active,
                        'sort_order' => (int) $v->sort_order,
                        'created_at' => $v->created_at?->toIso8601String(),
                        'updated_at' => $v->updated_at?->toIso8601String(),
                    ];
                })->values()->all();

                $images = ProductImage::query()->whereIn('product_id', $productIds)->orderBy('id')->get();
                $imagesData = $images->map(function (ProductImage $img) use ($productKeyById, $zip, &$mediaEntries, &$seenMedia): array {
                    if ($img->path) {
                        $m = $this->media->addToArchive($zip, 'products', 'products', 'public', $img->path, 'public', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => ($productKeyById[$img->product_id] ?? '').'|'.$img->path.'|'.$img->sort_order,
                        'product_key' => $productKeyById[$img->product_id] ?? null,
                        'path' => $img->path,
                        'alt' => $img->alt,
                        'color' => $img->color,
                        'is_primary' => (bool) $img->is_primary,
                        'is_active' => (bool) ($img->is_active ?? true),
                        'sort_order' => (int) $img->sort_order,
                        'created_at' => $img->created_at?->toIso8601String(),
                    ];
                })->values()->all();

                $this->addJson($zip, 'backup/products/products.json', $productsData, $fileChecksums);
                $this->addJson($zip, 'backup/products/variants.json', $variantsData, $fileChecksums);
                $this->addJson($zip, 'backup/products/product-images.json', $imagesData, $fileChecksums);
                $counts = ['products' => count($productsData), 'variants' => count($variantsData), 'images' => count($imagesData)];
                $total = count($productsData);
                break;

            case 'stock':
                $inventories = $this->summary->inventoryQuery($branchId, $filters)
                    ->with(['variant:id,sku,size,color,branch_id'])
                    ->orderBy('id')
                    ->get();
                $variantIds = $inventories->pluck('product_variant_id')->unique()->values();
                $invData = $inventories->map(function ($inv) use ($branchSlugs): array {
                    $bSlug = $branchSlugs[$inv->branch_id] ?? null;
                    $sku = $inv->variant?->sku;

                    return [
                        'external_key' => ($bSlug ?: 'global').':'.($sku ?: $inv->product_variant_id),
                        'branch_slug' => $bSlug,
                        'variant_sku' => $sku,
                        'variant_size' => $inv->variant?->size,
                        'variant_color' => $inv->variant?->color,
                        'quantity_on_hand' => (int) $inv->quantity_on_hand,
                        'quantity_reserved' => (int) ($inv->quantity_reserved ?? 0),
                        'quantity_available' => max(0, (int) $inv->quantity_on_hand - (int) ($inv->quantity_reserved ?? 0)),
                        'updated_at' => $inv->updated_at?->toIso8601String(),
                    ];
                })->values()->all();

                $movements = InventoryMovement::query()
                    ->whereIn('product_variant_id', $variantIds)
                    ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                    ->with(['variant:id,sku'])
                    ->orderBy('id')
                    ->get();
                $movData = $movements->map(function (InventoryMovement $m) use ($branchSlugs): array {
                    $bSlug = $branchSlugs[$m->branch_id] ?? null;
                    $sku = $m->variant?->sku ?? '';
                    $created = $m->created_at?->toIso8601String() ?? '';
                    $type = $m->movement_type instanceof \BackedEnum ? $m->movement_type->value : (string) $m->movement_type;

                    return [
                        'external_key' => sha1(implode('|', [$bSlug, $sku, $type, $m->quantity_delta, $m->quantity_before, $m->quantity_after, $m->reference_type, $m->reference_id, $m->reason, $created])),
                        'branch_slug' => $bSlug,
                        'variant_sku' => $sku,
                        'movement_type' => $type,
                        'quantity_delta' => (int) $m->quantity_delta,
                        'quantity_before' => (int) $m->quantity_before,
                        'quantity_after' => (int) $m->quantity_after,
                        'reference_type' => $m->reference_type,
                        'reference_id' => $m->reference_id,
                        'reason' => $m->reason,
                        'created_at' => $created,
                    ];
                })->values()->all();

                $resData = [];
                if (Schema::hasTable('stock_reservations')) {
                    $reservations = StockReservation::query()
                        ->whereIn('product_variant_id', $variantIds)
                        ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                        ->with(['variant:id,sku', 'order:id,order_number'])
                        ->orderBy('id')
                        ->get();
                    $resData = $reservations->map(fn (StockReservation $r) => [
                        'external_key' => sha1(implode('|', [$r->order?->order_number, $r->variant?->sku, $r->quantity, $r->status, $r->created_at?->toIso8601String()])),
                        'branch_slug' => $branchSlugs[$r->branch_id] ?? null,
                        'order_number' => $r->order?->order_number,
                        'variant_sku' => $r->variant?->sku,
                        'quantity' => (int) $r->quantity,
                        'status' => $r->status,
                        'source' => $r->source,
                        'expires_at' => $r->expires_at?->toIso8601String(),
                        'committed_at' => $r->committed_at?->toIso8601String(),
                        'released_at' => $r->released_at?->toIso8601String(),
                        'release_reason' => $r->release_reason,
                        'created_at' => $r->created_at?->toIso8601String(),
                    ])->values()->all();
                }

                $this->addJson($zip, 'backup/stock/inventories.json', $invData, $fileChecksums);
                $this->addJson($zip, 'backup/stock/inventory-movements.json', $movData, $fileChecksums);
                $this->addJson($zip, 'backup/stock/stock-reservations.json', $resData, $fileChecksums);
                $counts = ['inventories' => count($invData), 'movements' => count($movData), 'reservations' => count($resData)];
                $total = count($invData);
                break;

            case 'customers':
                $customers = $this->summary->customerQuery($branchId, $filters)->withTrashed()->orderBy('id')->get();
                $customerIds = $customers->pluck('id');
                $emailById = $customers->pluck('email', 'id')->all();

                $customersData = $customers->map(fn ($c) => [
                    'external_key' => strtolower(trim((string) $c->email)),
                    'name' => $c->name,
                    'email' => $c->email,
                    'phone' => $c->phone,
                    'birth_date' => $c->birth_date?->format('Y-m-d'),
                    'email_verified_at' => $c->email_verified_at?->toIso8601String(),
                    'membership_status' => $c->membership_status,
                    'membership_starts_at' => $c->membership_starts_at?->toIso8601String(),
                    'membership_ends_at' => $c->membership_ends_at?->toIso8601String(),
                    'membership_points' => (int) ($c->membership_points ?? 0),
                    'is_active' => (bool) $c->is_active,
                    'policy_version' => $c->policy_version,
                    'policy_accepted_at' => $c->policy_accepted_at?->toIso8601String(),
                    'created_at' => $c->created_at?->toIso8601String(),
                    'updated_at' => $c->updated_at?->toIso8601String(),
                    // Explicitly excluded: password, remember_token, OTP hashes!
                ])->values()->all();

                $addresses = CustomerAddress::query()->whereIn('customer_id', $customerIds)->orderBy('id')->get();
                $addrData = $addresses->map(fn (CustomerAddress $a) => [
                    'external_key' => sha1(implode('|', [$emailById[$a->customer_id] ?? '', $a->label, $a->recipient_phone, $a->address])),
                    'customer_email' => $emailById[$a->customer_id] ?? null,
                    'label' => $a->label,
                    'recipient_name' => $a->recipient_name,
                    'recipient_phone' => $a->recipient_phone,
                    'province_id' => $a->province_id,
                    'regency_id' => $a->regency_id,
                    'district_id' => $a->district_id,
                    'village_id' => $a->village_id,
                    'latitude' => $a->latitude,
                    'longitude' => $a->longitude,
                    'location_source' => $a->location_source,
                    'location_accuracy_meters' => $a->location_accuracy_meters,
                    'location_confirmed_at' => $a->location_confirmed_at?->toIso8601String(),
                    'postal_code' => $a->postal_code,
                    'address' => $a->address,
                    'notes' => $a->notes,
                    'is_primary' => (bool) $a->is_primary,
                    'created_at' => $a->created_at?->toIso8601String(),
                ])->values()->all();

                $this->addJson($zip, 'backup/customers/customers.json', $customersData, $fileChecksums);
                $this->addJson($zip, 'backup/customers/customer-addresses.json', $addrData, $fileChecksums);
                $counts = ['customers' => count($customersData), 'addresses' => count($addrData)];
                $total = count($customersData);
                break;

            case 'orders':
                $orders = $this->summary->orderQuery($branchId, $filters)
                    ->with(['customer:id,email', 'branch:id,slug,code'])
                    ->orderBy('id')
                    ->get();
                $orderIds = $orders->pluck('id');
                $orderNumById = $orders->pluck('order_number', 'id')->all();

                $ordersData = $orders->map(fn (Order $o) => [
                    'external_key' => $o->order_number,
                    'order_number' => $o->order_number,
                    'branch_slug' => $o->branch?->slug ?? ($branchSlugs[$o->branch_id] ?? null),
                    'branch_code' => $o->branch_code,
                    'customer_email' => $o->customer?->email,
                    'recipient_name' => $o->recipient_name,
                    'recipient_phone' => $o->recipient_phone,
                    'address' => $o->address,
                    'province' => $o->province,
                    'city' => $o->city,
                    'district' => $o->district,
                    'village' => $o->village,
                    'postal_code' => $o->postal_code,
                    'notes' => $o->notes,
                    'subtotal' => (string) $o->subtotal,
                    'discount_total' => (string) $o->discount_total,
                    'shipping_cost' => (string) $o->shipping_cost,
                    'grand_total' => (string) $o->grand_total,
                    'order_status' => $o->order_status instanceof \BackedEnum ? $o->order_status->value : (string) $o->order_status,
                    'payment_status' => $o->payment_status instanceof \BackedEnum ? $o->payment_status->value : (string) $o->payment_status,
                    'promotion_code' => $o->promotion_code,
                    'shipping_provider' => $o->shipping_provider,
                    'shipping_service' => $o->shipping_service,
                    'shipping_rate_snapshot' => $o->shipping_rate_snapshot,
                    'placed_at' => $o->placed_at?->toIso8601String(),
                    'payment_deadline_at' => $o->payment_deadline_at?->toIso8601String(),
                    'expired_at' => $o->expired_at?->toIso8601String(),
                    'stock_committed_at' => $o->stock_committed_at?->toIso8601String(),
                    'policy_version' => $o->policy_version,
                    'policy_accepted_at' => $o->policy_accepted_at?->toIso8601String(),
                    'created_at' => $o->created_at?->toIso8601String(),
                    'updated_at' => $o->updated_at?->toIso8601String(),
                    // Explicitly exclude access_token (re-generated securely on restore if creating new)
                ])->values()->all();

                $items = OrderItem::query()->whereIn('order_id', $orderIds)->orderBy('id')->get();
                $itemsData = $items->map(fn (OrderItem $item) => [
                    'external_key' => sha1(implode('|', [$orderNumById[$item->order_id] ?? '', $item->sku, $item->product_name, $item->variant_size, $item->variant_color, $item->quantity])),
                    'order_number' => $orderNumById[$item->order_id] ?? null,
                    'sku' => $item->sku,
                    'product_name' => $item->product_name,
                    'variant_size' => $item->variant_size,
                    'variant_color' => $item->variant_color,
                    'unit_price' => (string) $item->unit_price,
                    'quantity' => (int) $item->quantity,
                    'line_total' => (string) $item->line_total,
                    'created_at' => $item->created_at?->toIso8601String(),
                ])->values()->all();

                $histories = OrderStatusHistory::query()->whereIn('order_id', $orderIds)->orderBy('id')->get();
                $histData = $histories->map(fn (OrderStatusHistory $h) => [
                    'external_key' => sha1(implode('|', [$orderNumById[$h->order_id] ?? '', $h->from_status, $h->to_status, $h->created_at?->toIso8601String()])),
                    'order_number' => $orderNumById[$h->order_id] ?? null,
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'note' => $h->note,
                    'created_at' => $h->created_at?->toIso8601String(),
                ])->values()->all();

                $this->addJson($zip, 'backup/orders/orders.json', $ordersData, $fileChecksums);
                $this->addJson($zip, 'backup/orders/order-items.json', $itemsData, $fileChecksums);
                $this->addJson($zip, 'backup/orders/order-history.json', $histData, $fileChecksums);
                $counts = ['orders' => count($ordersData), 'order_items' => count($itemsData), 'order_histories' => count($histData)];
                $total = count($ordersData);
                break;

            case 'payments':
                $canIncludeProofs = $actor->canManage('view-payments');
                $methods = Schema::hasTable('payment_methods')
                    ? PaymentMethod::query()->orderBy('sort_order')->get()
                    : collect();
                $methodsData = $methods->map(function (PaymentMethod $pm) use ($canIncludeProofs, $zip, &$mediaEntries, &$seenMedia): array {
                    if ($canIncludeProofs && $pm->qris_image_path && $pm->qris_image_disk === 'local') {
                        $m = $this->media->addToArchive($zip, 'payments', 'payments', 'local', $pm->qris_image_path, 'private', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => $pm->code,
                        'code' => $pm->code,
                        'type' => $pm->type,
                        'name' => $pm->name,
                        'bank_name' => $pm->bank_name,
                        'account_number' => $pm->account_number,
                        'account_holder' => $pm->account_holder,
                        'merchant_name' => $pm->merchant_name,
                        'nmid' => $pm->nmid,
                        'terminal_code' => $pm->terminal_code,
                        'qris_image_path' => $pm->qris_image_path,
                        'qris_image_disk' => $pm->qris_image_disk,
                        'instructions' => $pm->instructions,
                        'is_active' => (bool) $pm->is_active,
                        'requires_proof' => (bool) $pm->requires_proof,
                        'sort_order' => (int) $pm->sort_order,
                    ];
                })->values()->all();

                $payments = $this->summary->paymentQuery($branchId, $filters)
                    ->with(['order:id,order_number', 'paymentMethod:id,code', 'approver:id,email', 'reconciler:id,email'])
                    ->orderBy('id')
                    ->get();
                $paymentIds = $payments->pluck('id');
                $payRefById = [];
                $paymentsData = $payments->map(function (Payment $p) use (&$payRefById, $branchSlugs, $canIncludeProofs, $zip, &$mediaEntries, &$seenMedia): array {
                    $ref = $p->provider_reference ?: (($p->order?->order_number ?? 'ord').'-'.$p->method.'-'.$p->id);
                    $payRefById[$p->id] = $ref;
                    if ($canIncludeProofs && $p->proof_path) {
                        $m = $this->media->addToArchive($zip, 'payments', 'payments', 'local', $p->proof_path, 'private', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => $ref,
                        'branch_slug' => $branchSlugs[$p->branch_id] ?? null,
                        'order_number' => $p->order?->order_number,
                        'payment_method_code' => $p->paymentMethod?->code,
                        'provider' => $p->provider,
                        'method' => $p->method,
                        'provider_reference' => $p->provider_reference,
                        'amount' => (string) $p->amount,
                        'currency' => $p->currency,
                        'status' => $p->status instanceof \BackedEnum ? $p->status->value : (string) $p->status,
                        'instructions' => $p->instructions,
                        'method_snapshot' => $p->method_snapshot,
                        'metadata' => $this->audit->redact(is_array($p->metadata) ? $p->metadata : []),
                        'proof_path' => $p->proof_path,
                        'paid_at' => $p->paid_at?->toIso8601String(),
                        'expires_at' => $p->expires_at?->toIso8601String(),
                        'approved_by_email' => $p->approver?->email,
                        'approved_at' => $p->approved_at?->toIso8601String(),
                        'rejected_at' => $p->rejected_at?->toIso8601String(),
                        'rejection_reason' => $p->rejection_reason,
                        'late_payment_flag' => (bool) $p->late_payment_flag,
                        'reconciled_by_email' => $p->reconciler?->email,
                        'reconciled_at' => $p->reconciled_at?->toIso8601String(),
                        'reconciliation_note' => $p->reconciliation_note,
                        'created_at' => $p->created_at?->toIso8601String(),
                        'updated_at' => $p->updated_at?->toIso8601String(),
                    ];
                })->values()->all();

                $proofsData = [];
                if (Schema::hasTable('payment_proofs')) {
                    $proofs = PaymentProof::query()
                        ->whereIn('payment_id', $paymentIds)
                        ->with(['order:id,order_number', 'reviewer:id,email'])
                        ->orderBy('id')
                        ->get();
                    $proofsData = $proofs->map(function (PaymentProof $pf) use ($payRefById, $branchSlugs, $canIncludeProofs, $zip, &$mediaEntries, &$seenMedia): array {
                        if ($canIncludeProofs && $pf->storage_path) {
                            $m = $this->media->addToArchive($zip, 'payments', 'payments', 'local', $pf->storage_path, 'private', $seenMedia);
                            if ($m) {
                                $mediaEntries[] = $m;
                            }
                        }

                        return [
                            'external_key' => sha1(($payRefById[$pf->payment_id] ?? '').'|'.$pf->storage_path),
                            'payment_ref' => $payRefById[$pf->payment_id] ?? null,
                            'order_number' => $pf->order?->order_number,
                            'branch_slug' => $branchSlugs[$pf->branch_id] ?? null,
                            'uploaded_by_type' => $pf->uploaded_by_type,
                            'storage_disk' => 'local',
                            'storage_path' => $pf->storage_path,
                            'original_filename' => $pf->original_filename,
                            'mime_type' => $pf->mime_type,
                            'size' => (int) $pf->size,
                            'status' => $pf->status,
                            'reviewed_by_email' => $pf->reviewer?->email,
                            'reviewed_at' => $pf->reviewed_at?->toIso8601String(),
                            'rejection_reason' => $pf->rejection_reason,
                            'customer_note' => $pf->customer_note,
                            'sender_name' => $pf->sender_name ?? null,
                            'sender_provider' => $pf->sender_provider ?? null,
                            'payer_whatsapp' => $pf->payer_whatsapp ?? null,
                            'created_at' => $pf->created_at?->toIso8601String(),
                        ];
                    })->values()->all();
                }

                $notifs = PaymentNotification::query()->whereIn('payment_id', $paymentIds)->orderBy('id')->get();
                $notifsData = $notifs->map(fn (PaymentNotification $n) => [
                    'external_key' => $n->provider_event_id ?: sha1(($payRefById[$n->payment_id] ?? '').'|'.$n->event_type.'|'.$n->created_at?->toIso8601String()),
                    'payment_ref' => $payRefById[$n->payment_id] ?? null,
                    'provider_event_id' => $n->provider_event_id,
                    'provider_reference' => $n->provider_reference,
                    'event_type' => $n->event_type,
                    'payload_redacted' => is_array($n->payload_redacted) ? $this->audit->redact($n->payload_redacted) : $n->payload_redacted,
                    'signature_valid' => (bool) $n->signature_valid,
                    'processing_status' => $n->processing_status,
                    'processed_at' => $n->processed_at?->toIso8601String(),
                    'created_at' => $n->created_at?->toIso8601String(),
                ])->values()->all();

                $this->addJson($zip, 'backup/payments/payment-methods.json', $methodsData, $fileChecksums);
                $this->addJson($zip, 'backup/payments/payments.json', $paymentsData, $fileChecksums);
                $this->addJson($zip, 'backup/payments/payment-proofs.json', $proofsData, $fileChecksums);
                $this->addJson($zip, 'backup/payments/payment-history.json', $notifsData, $fileChecksums);
                $counts = ['payment_methods' => count($methodsData), 'payments' => count($paymentsData), 'payment_proofs' => count($proofsData), 'payment_notifications' => count($notifsData)];
                $total = count($paymentsData);
                break;

            case 'shipments':
                $shipments = $this->summary->regularShipmentQuery($branchId, $filters)
                    ->with(['order:id,order_number'])
                    ->orderBy('id')
                    ->get();
                $data = $shipments->map(fn (Shipment $s) => $this->serializeShipment($s, $branchSlugs))->values()->all();
                $this->addJson($zip, 'backup/shipments/shipments.json', $data, $fileChecksums);
                $counts = ['shipments' => count($data)];
                $total = count($data);
                break;

            case 'instant_delivery':
                $settings = Branch::query()
                    ->where('slug', Branch::PURWOKERTO)
                    ->when($branchId !== null, fn ($q) => $q->whereKey($branchId))
                    ->get()
                    ->map(fn (Branch $b) => [
                        'branch_slug' => $b->slug,
                        'instant_delivery_enabled' => (bool) $b->instant_delivery_enabled,
                        'instant_delivery_radius_km' => $b->instant_delivery_radius_km,
                        'instant_open_time' => $b->instant_open_time,
                        'instant_close_time' => $b->instant_close_time,
                        'instant_cutoff_time' => $b->instant_cutoff_time,
                        'instant_eta_text' => $b->instant_eta_text,
                        'instant_config_version' => $b->instant_config_version,
                        'latitude' => $b->latitude,
                        'longitude' => $b->longitude,
                    ])->values()->all();

                $shipments = $this->summary->instantShipmentQuery($branchId, $filters)
                    ->with(['order:id,order_number', 'trackingHistories'])
                    ->orderBy('id')
                    ->get();
                $instantShipData = [];
                $instantHistoryData = [];
                foreach ($shipments as $s) {
                    if ($s->handover_proof_path) {
                        $m = $this->media->addToArchive($zip, 'instant_delivery', 'instant-delivery', 'local', $s->handover_proof_path, 'private', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }
                    $serialized = $this->serializeShipment($s, $branchSlugs);
                    $instantShipData[] = $serialized;
                    foreach ($s->trackingHistories as $h) {
                        $instantHistoryData[] = [
                            'external_key' => sha1($serialized['external_key'].'|'.$h->status.'|'.$h->occurred_at?->toIso8601String().'|'.$h->note),
                            'shipment_key' => $serialized['external_key'],
                            'order_number' => $s->order?->order_number,
                            'actor_name' => $h->actor_name,
                            'status' => $h->status,
                            'note' => $h->note,
                            'service_type' => $h->service_type,
                            'location' => $h->location,
                            'occurred_at' => $h->occurred_at?->toIso8601String(),
                            'raw' => is_array($h->raw) ? $this->audit->redact($h->raw) : $h->raw,
                        ];
                    }
                }

                $this->addJson($zip, 'backup/instant-delivery/settings.json', $settings, $fileChecksums);
                $this->addJson($zip, 'backup/instant-delivery/shipments.json', $instantShipData, $fileChecksums);
                $this->addJson($zip, 'backup/instant-delivery/tracking-history.json', $instantHistoryData, $fileChecksums);
                $counts = ['settings' => count($settings), 'shipments' => count($instantShipData), 'tracking_histories' => count($instantHistoryData)];
                $total = count($instantShipData);
                break;

            case 'shipment_history':
                $histories = $this->summary->shipmentHistoryQuery($branchId, $filters)
                    ->with(['shipment.order:id,order_number'])
                    ->orderBy('id')
                    ->get();
                $histData = $histories->map(function (ShipmentTrackingHistory $h): array {
                    $orderNum = $h->shipment?->order?->order_number;
                    $shipKey = ($orderNum ?: 'ord').':'.($h->shipment?->provider ?: 'default');

                    return [
                        'external_key' => sha1($shipKey.'|'.$h->status.'|'.$h->occurred_at?->toIso8601String().'|'.$h->note),
                        'shipment_key' => $shipKey,
                        'order_number' => $orderNum,
                        'provider' => $h->shipment?->provider,
                        'actor_name' => $h->actor_name,
                        'status' => $h->status,
                        'note' => $h->note,
                        'service_type' => $h->service_type,
                        'location' => $h->location,
                        'occurred_at' => $h->occurred_at?->toIso8601String(),
                        'raw' => is_array($h->raw) ? $this->audit->redact($h->raw) : $h->raw,
                    ];
                })->values()->all();

                $apiLogsData = [];
                if (Schema::hasTable('shipment_api_logs')) {
                    $logs = ShipmentApiLog::query()
                        ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                        ->with(['order:id,order_number'])
                        ->orderBy('id')
                        ->get();
                    $apiLogsData = $logs->map(fn (ShipmentApiLog $l) => [
                        'external_key' => sha1(($l->order?->order_number ?? '').'|'.$l->provider.'|'.$l->action.'|'.$l->created_at?->toIso8601String()),
                        'order_number' => $l->order?->order_number,
                        'branch_slug' => $branchSlugs[$l->branch_id] ?? null,
                        'provider' => $l->provider,
                        'action' => $l->action,
                        'method' => $l->method,
                        'endpoint' => $l->endpoint,
                        'http_status' => $l->http_status,
                        'is_success' => (bool) $l->is_success,
                        'duration_ms' => $l->duration_ms,
                        'request_payload' => is_array($l->request_payload) ? $this->audit->redact($l->request_payload) : $l->request_payload,
                        'response_payload' => is_array($l->response_payload) ? $this->audit->redact($l->response_payload) : $l->response_payload,
                        'error_message' => $l->error_message,
                        'created_at' => $l->created_at?->toIso8601String(),
                    ])->values()->all();
                }

                $webhooksData = [];
                if (Schema::hasTable('shipping_webhook_events')) {
                    $events = ShippingWebhookEvent::query()->orderBy('id')->get();
                    $webhooksData = $events->map(fn (ShippingWebhookEvent $e) => [
                        'external_key' => $e->delivery_id ?: sha1($e->provider.'|'.$e->event_type.'|'.$e->created_at?->toIso8601String()),
                        'provider' => $e->provider,
                        'delivery_id' => $e->delivery_id,
                        'event_type' => $e->event_type,
                        'biteship_order_id' => $e->biteship_order_id,
                        'status' => $e->status,
                        'payload' => is_array($e->payload) ? $this->audit->redact($e->payload) : $e->payload,
                        'signature_valid' => (bool) $e->signature_valid,
                        'processing_status' => $e->processing_status,
                        'processed_at' => $e->processed_at?->toIso8601String(),
                        'created_at' => $e->created_at?->toIso8601String(),
                    ])->values()->all();
                }

                $this->addJson($zip, 'backup/shipments/shipment-history.json', $histData, $fileChecksums);
                $this->addJson($zip, 'backup/shipments/shipment-api-logs.json', $apiLogsData, $fileChecksums);
                $this->addJson($zip, 'backup/shipments/shipping-webhooks.json', $webhooksData, $fileChecksums);
                $counts = ['tracking_histories' => count($histData), 'api_logs' => count($apiLogsData), 'webhooks' => count($webhooksData)];
                $total = count($histData);
                break;

            case 'memberships':
                $apps = [];
                if (Schema::hasTable('membership_applications')) {
                    $rows = $this->summary->membershipApplicationQuery($filters)
                        ->with(['customer:id,email', 'reviewer:id,email'])
                        ->orderBy('id')
                        ->get();
                    $apps = $rows->map(function ($a) use ($zip, &$mediaEntries, &$seenMedia): array {
                        if ($a->payment_proof_path) {
                            $m = $this->media->addToArchive($zip, 'memberships', 'memberships', 'local', $a->payment_proof_path, 'private', $seenMedia);
                            if ($m) {
                                $mediaEntries[] = $m;
                            }
                        }

                        return [
                            'external_key' => $a->application_number,
                            'application_number' => $a->application_number,
                            'customer_email' => $a->customer?->email,
                            'applicant_name' => $a->applicant_name,
                            'applicant_email' => $a->applicant_email,
                            'applicant_phone' => $a->applicant_phone,
                            'full_name' => $a->full_name,
                            'gender' => $a->gender,
                            'birth_date' => $a->birth_date?->format('Y-m-d'),
                            'identity_number' => $a->identity_number,
                            'address' => $a->address,
                            'province' => $a->province,
                            'regency' => $a->regency,
                            'district' => $a->district,
                            'postal_code' => $a->postal_code,
                            'registration_fee' => (int) $a->registration_fee,
                            'payment_proof_path' => $a->payment_proof_path,
                            'payment_proof_original_name' => $a->payment_proof_original_name,
                            'payment_proof_mime' => $a->payment_proof_mime,
                            'payment_proof_size' => $a->payment_proof_size,
                            'note' => $a->note,
                            'terms_accepted' => (bool) $a->terms_accepted,
                            'terms_version' => $a->terms_version,
                            'status' => $a->status,
                            'submitted_at' => $a->submitted_at?->toIso8601String(),
                            'decided_at' => $a->decided_at?->toIso8601String(),
                            'reviewed_by_email' => $a->reviewer?->email,
                            'rejection_reason' => $a->rejection_reason,
                            'admin_note' => $a->admin_note,
                            'membership_starts_at' => $a->membership_starts_at?->toIso8601String(),
                            'membership_ends_at' => $a->membership_ends_at?->toIso8601String(),
                        ];
                    })->values()->all();
                }

                $histories = Schema::hasTable('membership_histories')
                    ? DB::table('membership_histories')
                        ->leftJoin('customers', 'customers.id', '=', 'membership_histories.customer_id')
                        ->leftJoin('membership_applications', 'membership_applications.id', '=', 'membership_histories.membership_application_id')
                        ->select('membership_histories.*', 'customers.email as customer_email', 'membership_applications.application_number')
                        ->orderBy('membership_histories.id')
                        ->get()
                        ->map(fn ($r) => [
                            'external_key' => sha1(($r->customer_email ?? '').'|'.$r->action.'|'.$r->to_status.'|'.$r->created_at),
                            'customer_email' => $r->customer_email,
                            'application_number' => $r->application_number,
                            'action' => $r->action,
                            'from_status' => $r->from_status,
                            'to_status' => $r->to_status,
                            'previous_starts_at' => $r->previous_starts_at,
                            'previous_ends_at' => $r->previous_ends_at,
                            'new_starts_at' => $r->new_starts_at,
                            'new_ends_at' => $r->new_ends_at,
                            'note' => $r->note,
                            'created_at' => $r->created_at,
                        ])->values()->all()
                    : [];

                $loyalty = Schema::hasTable('loyalty_points_entries')
                    ? DB::table('loyalty_points_entries')
                        ->leftJoin('customers', 'customers.id', '=', 'loyalty_points_entries.customer_id')
                        ->leftJoin('orders', 'orders.id', '=', 'loyalty_points_entries.order_id')
                        ->select('loyalty_points_entries.*', 'customers.email as customer_email', 'orders.order_number')
                        ->orderBy('loyalty_points_entries.id')
                        ->get()
                        ->map(fn ($r) => [
                            'external_key' => sha1(($r->customer_email ?? '').'|'.$r->order_number.'|'.$r->type.'|'.$r->points.'|'.$r->created_at),
                            'customer_email' => $r->customer_email,
                            'order_number' => $r->order_number,
                            'type' => $r->type,
                            'points' => (int) $r->points,
                            'balance_after' => (int) $r->balance_after,
                            'value_cents' => (int) $r->value_cents,
                            'note' => $r->note,
                            'created_at' => $r->created_at,
                        ])->values()->all()
                    : [];

                $loyaltySettings = Schema::hasTable('loyalty_settings')
                    ? DB::table('loyalty_settings')->get()->map(fn ($r) => (array) $r)->values()->all()
                    : [];

                $programs = Schema::hasTable('member_benefit_programs')
                    ? DB::table('member_benefit_programs')->get()->map(fn ($r) => (array) $r)->values()->all()
                    : [];

                $claims = Schema::hasTable('member_benefit_claims')
                    ? DB::table('member_benefit_claims')
                        ->leftJoin('member_benefit_programs', 'member_benefit_programs.id', '=', 'member_benefit_claims.member_benefit_program_id')
                        ->leftJoin('customers', 'customers.id', '=', 'member_benefit_claims.customer_id')
                        ->leftJoin('orders', 'orders.id', '=', 'member_benefit_claims.order_id')
                        ->select('member_benefit_claims.*', 'member_benefit_programs.name as program_name', 'customers.email as customer_email', 'orders.order_number')
                        ->get()->map(fn ($r) => (array) $r)->values()->all()
                    : [];

                $this->addJson($zip, 'backup/memberships/applications.json', $apps, $fileChecksums);
                $this->addJson($zip, 'backup/memberships/members.json', $histories, $fileChecksums);
                $this->addJson($zip, 'backup/memberships/loyalty-history.json', $loyalty, $fileChecksums);
                $this->addJson($zip, 'backup/memberships/loyalty-settings.json', $loyaltySettings, $fileChecksums);
                $this->addJson($zip, 'backup/memberships/benefit-programs.json', $programs, $fileChecksums);
                $this->addJson($zip, 'backup/memberships/benefit-claims.json', $claims, $fileChecksums);
                $counts = [
                    'applications' => count($apps),
                    'histories' => count($histories),
                    'loyalty_entries' => count($loyalty),
                    'loyalty_settings' => count($loyaltySettings),
                    'benefit_programs' => count($programs),
                    'benefit_claims' => count($claims),
                ];
                $total = count($apps) + count($histories);
                break;

            case 'events':
                $events = $this->summary->eventQuery($branchId, $filters)->orderBy('id')->get();
                $eventIds = $events->pluck('id');
                $slugById = $events->pluck('slug', 'id')->all();

                $eventsData = $events->map(function ($e) use ($branchSlugs, $zip, &$mediaEntries, &$seenMedia): array {
                    if ($e->banner_path) {
                        $m = $this->media->addToArchive($zip, 'events', 'events', 'public', $e->banner_path, 'public', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => $e->slug,
                        'branch_slug' => $branchSlugs[$e->branch_id] ?? null,
                        'slug' => $e->slug,
                        'title_id' => $e->title_id,
                        'title_en' => $e->title_en,
                        'description_id' => $e->description_id,
                        'description_en' => $e->description_en,
                        'location' => $e->location,
                        'starts_at' => $e->starts_at?->toIso8601String(),
                        'ends_at' => $e->ends_at?->toIso8601String(),
                        'banner_path' => $e->banner_path,
                        'status' => $e->status,
                        'is_published' => (bool) $e->is_published,
                        'is_active' => (bool) $e->is_active,
                        'sort_order' => (int) $e->sort_order,
                        'sort_slot' => $e->sort_slot,
                    ];
                })->values()->all();

                $eventImages = EventImage::query()->whereIn('event_id', $eventIds)->orderBy('id')->get();
                $imgData = $eventImages->map(function (EventImage $img) use ($slugById, $zip, &$mediaEntries, &$seenMedia): array {
                    if ($img->path) {
                        $m = $this->media->addToArchive($zip, 'events', 'events', 'public', $img->path, 'public', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => ($slugById[$img->event_id] ?? '').'|'.$img->path,
                        'event_slug' => $slugById[$img->event_id] ?? null,
                        'path' => $img->path,
                        'alt' => $img->alt,
                        'sort_order' => (int) $img->sort_order,
                    ];
                })->values()->all();

                $slugHistories = Schema::hasTable('event_slug_histories')
                    ? DB::table('event_slug_histories')->whereIn('event_id', $eventIds)->get()
                        ->map(fn ($r) => [
                            'event_slug' => $slugById[$r->event_id] ?? null,
                            'old_slug' => $r->old_slug ?? $r->slug ?? null,
                        ])->values()->all()
                    : [];

                $this->addJson($zip, 'backup/events/events.json', $eventsData, $fileChecksums);
                $this->addJson($zip, 'backup/events/event-images.json', $imgData, $fileChecksums);
                $this->addJson($zip, 'backup/events/slug-histories.json', $slugHistories, $fileChecksums);
                $counts = ['events' => count($eventsData), 'event_images' => count($imgData)];
                $total = count($eventsData);
                break;

            case 'complaints':
                $complaints = $this->summary->complaintQuery($branchId, $filters)
                    ->with(['customer:id,email', 'order:id,order_number', 'assignee:id,email'])
                    ->orderBy('id')
                    ->get();
                $compIds = $complaints->pluck('id');
                $ticketById = $complaints->pluck('ticket_number', 'id')->all();

                $compData = $complaints->map(fn ($c) => [
                    'external_key' => $c->ticket_number,
                    'ticket_number' => $c->ticket_number,
                    'branch_slug' => $branchSlugs[$c->branch_id] ?? null,
                    'customer_email' => $c->customer?->email,
                    'order_number' => $c->order?->order_number,
                    'category' => $c->category,
                    'subject' => $c->subject,
                    'message' => $c->message,
                    'whatsapp_consultation_notes' => $c->whatsapp_consultation_notes,
                    'last_whatsapp_contact_at' => $c->last_whatsapp_contact_at?->toIso8601String(),
                    'status' => $c->status,
                    'priority' => $c->priority,
                    'assigned_to_email' => $c->assignee?->email,
                    'closed_at' => $c->closed_at?->toIso8601String(),
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->values()->all();

                $messages = ComplaintMessage::query()->whereIn('complaint_id', $compIds)->orderBy('id')->get();
                $msgData = $messages->map(fn (ComplaintMessage $m) => [
                    'external_key' => sha1(($ticketById[$m->complaint_id] ?? '').'|'.$m->sender_type.'|'.$m->created_at?->toIso8601String().'|'.$m->message),
                    'ticket_number' => $ticketById[$m->complaint_id] ?? null,
                    'sender_type' => $m->sender_type,
                    'message' => $m->message,
                    'is_internal_note' => (bool) $m->is_internal_note,
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->values()->all();

                $attachments = ComplaintAttachment::query()->whereIn('complaint_id', $compIds)->orderBy('id')->get();
                $attData = $attachments->map(function (ComplaintAttachment $a) use ($ticketById, $zip, &$mediaEntries, &$seenMedia): array {
                    if ($a->stored_path) {
                        $m = $this->media->addToArchive($zip, 'complaints', 'complaints', 'local', $a->stored_path, 'private', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => sha1(($ticketById[$a->complaint_id] ?? '').'|'.$a->stored_path),
                        'ticket_number' => $ticketById[$a->complaint_id] ?? null,
                        'uploaded_by_type' => $a->uploaded_by_type,
                        'original_filename' => $a->original_filename,
                        'stored_path' => $a->stored_path,
                        'mime_type' => $a->mime_type,
                        'size' => (int) $a->size,
                        'created_at' => $a->created_at?->toIso8601String(),
                    ];
                })->values()->all();

                $this->addJson($zip, 'backup/complaints/complaints.json', $compData, $fileChecksums);
                $this->addJson($zip, 'backup/complaints/messages.json', $msgData, $fileChecksums);
                $this->addJson($zip, 'backup/complaints/attachments.json', $attData, $fileChecksums);
                $counts = ['complaints' => count($compData), 'messages' => count($msgData), 'attachments' => count($attData)];
                $total = count($compData);
                break;

            case 'returns':
                $policiesData = [];
                $requestsData = [];
                $itemsData = [];
                $inspectionsData = [];
                if (Schema::hasTable('return_policies')) {
                    $policies = ReturnPolicy::query()
                        ->when($branchId !== null, fn ($q) => $q->where(fn ($i) => $i->where('branch_id', $branchId)->orWhereNull('branch_id')))
                        ->with(['category:id,slug'])
                        ->get();
                    $policiesData = $policies->map(fn (ReturnPolicy $p) => [
                        'external_key' => sha1($p->name.'|'.$p->scope.'|'.($branchSlugs[$p->branch_id] ?? '').'|'.($p->category?->slug ?? '')),
                        'name' => $p->name,
                        'scope' => $p->scope,
                        'branch_slug' => $branchSlugs[$p->branch_id] ?? null,
                        'category_slug' => $p->category?->slug,
                        'allow_return' => (bool) $p->allow_return,
                        'allow_exchange' => (bool) $p->allow_exchange,
                        'return_window_days' => (int) $p->return_window_days,
                        'require_original_packaging' => (bool) $p->require_original_packaging,
                        'require_purchase_proof' => (bool) $p->require_purchase_proof,
                        'require_damage_evidence' => (bool) $p->require_damage_evidence,
                        'condition_notes' => $p->condition_notes,
                        'legal_floor_note' => $p->legal_floor_note,
                        'is_active' => (bool) $p->is_active,
                    ])->values()->all();
                }

                if (Schema::hasTable('return_requests')) {
                    $reqs = $this->summary->returnRequestQuery($branchId, $filters)
                        ->with(['order:id,order_number', 'customer:id,email', 'complaint:id,ticket_number', 'reviewer:id,email'])
                        ->orderBy('id')
                        ->get();
                    $reqIds = $reqs->pluck('id');
                    $reqNumById = $reqs->pluck('request_number', 'id')->all();
                    $requestsData = $reqs->map(fn ($r) => [
                        'external_key' => $r->request_number,
                        'request_number' => $r->request_number,
                        'branch_slug' => $branchSlugs[$r->branch_id] ?? null,
                        'order_number' => $r->order?->order_number,
                        'customer_email' => $r->customer?->email,
                        'complaint_ticket' => $r->complaint?->ticket_number,
                        'type' => $r->type,
                        'status' => $r->status,
                        'reason_category' => $r->reason_category,
                        'reason_detail' => $r->reason_detail,
                        'packaging_condition' => $r->packaging_condition,
                        'return_instructions' => $r->return_instructions,
                        'return_tracking_number' => $r->return_tracking_number,
                        'rejection_reason' => $r->rejection_reason,
                        'price_difference' => (string) $r->price_difference,
                        'exchange_courier' => $r->exchange_courier,
                        'exchange_tracking_number' => $r->exchange_tracking_number,
                        'exchange_shipped_at' => $r->exchange_shipped_at?->toIso8601String(),
                        'manual_refund_amount' => $r->manual_refund_amount !== null ? (string) $r->manual_refund_amount : null,
                        'manual_refund_reference' => $r->manual_refund_reference,
                        'manual_refund_at' => $r->manual_refund_at?->toIso8601String(),
                        'manual_refund_note' => $r->manual_refund_note,
                        'reviewed_by_email' => $r->reviewer?->email,
                        'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                        'received_at' => $r->received_at?->toIso8601String(),
                        'completed_at' => $r->completed_at?->toIso8601String(),
                        'created_at' => $r->created_at?->toIso8601String(),
                    ])->values()->all();

                    $items = ReturnItem::query()->whereIn('return_request_id', $reqIds)->with(['orderItem:id,sku', 'replacementVariant:id,sku'])->get();
                    $itemsData = $items->map(fn (ReturnItem $i) => [
                        'external_key' => sha1(($reqNumById[$i->return_request_id] ?? '').'|'.($i->orderItem?->sku ?? '').'|'.$i->quantity),
                        'request_number' => $reqNumById[$i->return_request_id] ?? null,
                        'order_item_sku' => $i->orderItem?->sku,
                        'quantity' => (int) $i->quantity,
                        'replacement_variant_sku' => $i->replacementVariant?->sku,
                        'original_unit_price' => (string) $i->original_unit_price,
                        'replacement_unit_price' => $i->replacement_unit_price !== null ? (string) $i->replacement_unit_price : null,
                        'price_difference' => (string) $i->price_difference,
                        'is_resellable' => (bool) $i->is_resellable,
                        'restocked_at' => $i->restocked_at?->toIso8601String(),
                    ])->values()->all();

                    $inspections = ReturnInspection::query()->whereIn('return_request_id', $reqIds)->with(['inspector:id,email'])->get();
                    $inspectionsData = $inspections->map(fn (ReturnInspection $in) => [
                        'external_key' => sha1(($reqNumById[$in->return_request_id] ?? '').'|'.$in->decision.'|'.$in->inspected_at?->toIso8601String()),
                        'request_number' => $reqNumById[$in->return_request_id] ?? null,
                        'inspector_email' => $in->inspector?->email,
                        'item_condition' => $in->item_condition,
                        'packaging_condition' => $in->packaging_condition,
                        'is_resellable' => (bool) $in->is_resellable,
                        'restock_approved' => (bool) $in->restock_approved,
                        'decision' => $in->decision,
                        'notes' => $in->notes,
                        'inspected_at' => $in->inspected_at?->toIso8601String(),
                    ])->values()->all();
                }

                $this->addJson($zip, 'backup/returns/policies.json', $policiesData, $fileChecksums);
                $this->addJson($zip, 'backup/returns/returns.json', $requestsData, $fileChecksums);
                $this->addJson($zip, 'backup/returns/exchanges.json', $itemsData, $fileChecksums);
                $this->addJson($zip, 'backup/returns/inspections.json', $inspectionsData, $fileChecksums);
                $counts = ['policies' => count($policiesData), 'returns' => count($requestsData), 'items' => count($itemsData), 'inspections' => count($inspectionsData)];
                $total = count($requestsData);
                break;

            case 'promotions':
                $promos = $this->summary->promotionQuery($branchId, $filters)->orderBy('id')->get();
                $promoIds = $promos->pluck('id');
                $codeById = [];
                $promosData = $promos->map(function (Promotion $p) use ($branchSlugs, &$codeById): array {
                    $bSlug = $branchSlugs[$p->branch_id] ?? null;
                    $codeById[$p->id] = $p->code;

                    return [
                        'external_key' => ($bSlug ?: 'global').':'.$p->code,
                        'branch_slug' => $bSlug,
                        'applies_to_all_branches' => (bool) ($p->applies_to_all_branches ?? false),
                        'code' => $p->code,
                        'name' => $p->name,
                        'type' => $p->type,
                        'value' => (string) $p->value,
                        'minimum_purchase' => (string) $p->minimum_purchase,
                        'starts_at' => $p->starts_at?->toIso8601String(),
                        'ends_at' => $p->ends_at?->toIso8601String(),
                        'usage_limit' => $p->usage_limit,
                        'used_count' => (int) $p->used_count,
                        'is_active' => (bool) $p->is_active,
                    ];
                })->values()->all();

                $usages = PromotionUsage::query()->whereIn('promotion_id', $promoIds)->with(['order:id,order_number'])->get();
                $usagesData = $usages->map(fn (PromotionUsage $u) => [
                    'external_key' => sha1(($codeById[$u->promotion_id] ?? '').'|'.($u->order?->order_number ?? '')),
                    'promotion_code' => $codeById[$u->promotion_id] ?? null,
                    'order_number' => $u->order?->order_number,
                    'amount' => (string) $u->amount,
                    'created_at' => $u->created_at?->toIso8601String(),
                ])->values()->all();

                $this->addJson($zip, 'backup/promotions/promotions.json', $promosData, $fileChecksums);
                $this->addJson($zip, 'backup/promotions/vouchers.json', $usagesData, $fileChecksums);
                $counts = ['promotions' => count($promosData), 'usages' => count($usagesData)];
                $total = count($promosData);
                break;

            case 'website_content':
                $banners = $this->summary->bannerQuery($branchId, $filters)->orderBy('id')->get();
                $bannersData = $banners->map(function ($b) use ($branchSlugs, $zip, &$mediaEntries, &$seenMedia): array {
                    if ($b->image_path) {
                        $m = $this->media->addToArchive($zip, 'website_content', 'website-content', 'public', $b->image_path, 'public', $seenMedia);
                        if ($m) {
                            $mediaEntries[] = $m;
                        }
                    }

                    return [
                        'external_key' => sha1(($branchSlugs[$b->branch_id] ?? 'global').'|'.$b->title.'|'.$b->image_path.'|'.$b->sort_order),
                        'branch_slug' => $branchSlugs[$b->branch_id] ?? null,
                        'title' => $b->title,
                        'subtitle' => $b->subtitle,
                        'image_path' => $b->image_path,
                        'link_url' => $b->link_url,
                        'destination_type' => $b->destination_type,
                        'starts_at' => $b->starts_at?->toIso8601String(),
                        'ends_at' => $b->ends_at?->toIso8601String(),
                        'is_active' => (bool) $b->is_active,
                        'sort_order' => (int) $b->sort_order,
                        'sort_slot' => $b->sort_slot,
                    ];
                })->values()->all();

                $certsData = [];
                if (Schema::hasTable('certificates')) {
                    $certs = Certificate::query()->orderBy('sort_order')->get();
                    $certsData = $certs->map(function (Certificate $c) use ($zip, &$mediaEntries, &$seenMedia): array {
                        if ($c->image_path && ! str_starts_with($c->image_path, '/') && ! str_starts_with($c->image_path, 'http')) {
                            $m = $this->media->addToArchive($zip, 'website_content', 'website-content', 'public', $c->image_path, 'public', $seenMedia);
                            if ($m) {
                                $mediaEntries[] = $m;
                            }
                        }

                        return [
                            'external_key' => $c->slug,
                            'slug' => $c->slug,
                            'name' => $c->name,
                            'issuer' => $c->issuer,
                            'year' => $c->year,
                            'type' => $c->type,
                            'description' => $c->description,
                            'image_path' => $c->image_path,
                            'sort_order' => (int) $c->sort_order,
                            'is_active' => (bool) $c->is_active,
                        ];
                    })->values()->all();
                }

                $settingsData = [];
                if (Schema::hasTable('store_settings')) {
                    $settingsData = StoreSetting::query()->get()
                        ->reject(fn (StoreSetting $s) => BackupModuleRegistry::isSensitiveSettingKey($s->key))
                        ->map(fn (StoreSetting $s) => [
                            'external_key' => $s->key,
                            'key' => $s->key,
                            'value' => $s->value,
                            'group' => $s->group,
                            'description' => $s->description,
                        ])->values()->all();
                }

                $reviews = Review::query()
                    ->when($branchId !== null, fn ($q) => $q->whereHas('product', fn ($pq) => $pq->where('branch_id', $branchId)))
                    ->with(['product:id,slug,branch_id', 'order:id,order_number', 'customer:id,email'])
                    ->orderBy('id')
                    ->get();
                $reviewsData = $reviews->map(function (Review $r) use ($branchSlugs): array {
                    $pBranch = $r->product ? ($branchSlugs[$r->product->branch_id] ?? 'global') : null;
                    $pKey = $r->product ? ($pBranch.':'.$r->product->slug) : null;

                    return [
                        'external_key' => sha1(($pKey ?? '').'|'.($r->order?->order_number ?? '').'|'.$r->author_name.'|'.$r->rating.'|'.$r->created_at?->toIso8601String()),
                        'product_key' => $pKey,
                        'order_number' => $r->order?->order_number,
                        'customer_email' => $r->customer?->email,
                        'author_name' => $r->author_name,
                        'rating' => (int) $r->rating,
                        'comment' => $r->comment,
                        'is_approved' => (bool) $r->is_approved,
                        'created_at' => $r->created_at?->toIso8601String(),
                    ];
                })->values()->all();

                $this->addJson($zip, 'backup/website-content/banners.json', $bannersData, $fileChecksums);
                $this->addJson($zip, 'backup/website-content/pages.json', ['certificates' => $certsData, 'store_settings' => $settingsData], $fileChecksums);
                $this->addJson($zip, 'backup/website-content/reviews.json', $reviewsData, $fileChecksums);
                $counts = ['banners' => count($bannersData), 'certificates' => count($certsData), 'store_settings' => count($settingsData), 'reviews' => count($reviewsData)];
                $total = count($bannersData) + count($certsData);
                break;
        }

        return ['counts' => $counts, 'total' => $total];
    }

    /**
     * @param  array<int, string>  $branchSlugs
     * @return array<string, mixed>
     */
    private function serializeShipment(Shipment $s, array $branchSlugs): array
    {
        $orderNum = $s->order?->order_number;

        return [
            'external_key' => ($orderNum ?: 'ord').':'.($s->provider ?: 'default'),
            'order_number' => $orderNum,
            'branch_slug' => $branchSlugs[$s->branch_id] ?? null,
            'origin_snapshot' => $s->origin_snapshot,
            'destination_snapshot' => $s->destination_snapshot,
            'provider' => $s->provider,
            'service' => $s->service,
            'tracking_number' => $s->tracking_number,
            'shipped_at' => $s->shipped_at?->toIso8601String(),
            'notes' => $s->notes,
            'biteship_order_id' => $s->biteship_order_id,
            'tracking_id' => $s->tracking_id,
            'waybill_id' => $s->waybill_id,
            'courier_code' => $s->courier_code,
            'courier_service_code' => $s->courier_service_code,
            'courier_service_name' => $s->courier_service_name,
            'courier_name' => $s->courier_name,
            'shipping_status' => $s->shipping_status,
            'shipping_fee' => $s->shipping_fee !== null ? (string) $s->shipping_fee : null,
            'actual_shipping_cost' => $s->actual_shipping_cost !== null ? (string) $s->actual_shipping_cost : null,
            'api_environment' => $s->api_environment,
            'metadata' => is_array($s->metadata) ? $this->audit->redact($s->metadata) : $s->metadata,
            'tracking_link' => $s->tracking_link,
            'driver_name' => $s->driver_name,
            'driver_phone' => $s->driver_phone,
            'driver_plate_number' => $s->driver_plate_number,
            'driver_photo_url' => $s->driver_photo_url,
            'assigned_courier_name' => $s->assigned_courier_name,
            'assigned_courier_phone' => $s->assigned_courier_phone,
            'handover_proof_path' => $s->handover_proof_path,
            'handover_proof_mime' => $s->handover_proof_mime,
            'handover_proof_original_name' => $s->handover_proof_original_name,
            'handover_at' => $s->handover_at?->toIso8601String(),
            'estimated_delivery_at' => $s->estimated_delivery_at?->toIso8601String(),
            'delivered_at' => $s->delivered_at?->toIso8601String(),
            'tracking_synced_at' => $s->tracking_synced_at?->toIso8601String(),
            'creation_status' => $s->creation_status,
            'creation_attempts' => (int) $s->creation_attempts,
            'creation_error' => $s->creation_error,
            'last_attempt_at' => $s->last_attempt_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $fileChecksums
     */
    private function addJson(ZipArchive $zip, string $entryPath, mixed $payload, array &$fileChecksums): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'planet-backup-json-');
        if ($tmpPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk '.$entryPath);
        }

        $this->jsonTempFiles[] = $tmpPath;
        $stream = fopen($tmpPath, 'wb');
        if ($stream === false) {
            throw new RuntimeException('Gagal menulis file sementara untuk '.$entryPath);
        }

        $hash = hash_init('sha256');
        $write = static function (string $contents) use ($stream, $hash, $entryPath): void {
            $length = strlen($contents);
            $written = 0;
            while ($written < $length) {
                $chunk = substr($contents, $written, 1024 * 1024);
                $result = fwrite($stream, $chunk);
                if ($result === false || $result === 0) {
                    throw new RuntimeException('Gagal menulis JSON sementara untuk '.$entryPath);
                }
                hash_update($hash, substr($chunk, 0, $result));
                $written += $result;
            }
        };
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

        try {
            if (is_array($payload) && array_is_list($payload)) {
                $write('[');
                foreach ($payload as $index => $value) {
                    if ($index > 0) {
                        $write(',');
                    }
                    $encoded = json_encode($value, $flags);
                    if ($encoded === false) {
                        throw new RuntimeException('Gagal mengodekan JSON untuk '.$entryPath);
                    }
                    $write($encoded);
                }
                $write(']');
            } elseif (is_array($payload)) {
                $write('{');
                $first = true;
                foreach ($payload as $key => $value) {
                    $encodedKey = json_encode((string) $key, $flags);
                    $encodedValue = json_encode($value, $flags);
                    if ($encodedKey === false || $encodedValue === false) {
                        throw new RuntimeException('Gagal mengodekan JSON untuk '.$entryPath);
                    }
                    if (! $first) {
                        $write(',');
                    }
                    $write($encodedKey.':'.$encodedValue);
                    $first = false;
                }
                $write('}');
            } else {
                $encoded = json_encode($payload, $flags);
                if ($encoded === false) {
                    throw new RuntimeException('Gagal mengodekan JSON untuk '.$entryPath);
                }
                $write($encoded);
            }
        } finally {
            fclose($stream);
        }

        if (! $zip->addFile($tmpPath, $entryPath)) {
            throw new RuntimeException('Gagal menambahkan JSON ke arsip: '.$entryPath);
        }
        if (! $zip->setCompressionName($entryPath, ZipArchive::CM_DEFLATE, 1)) {
            throw new RuntimeException('Gagal mengatur kompresi JSON: '.$entryPath);
        }
        $fileChecksums[$entryPath] = hash_final($hash);
    }

    private function cleanupJsonTempFiles(): void
    {
        foreach ($this->jsonTempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->jsonTempFiles = [];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function sanitizeFilters(array $filters, ?int $effectiveBranchId): array
    {
        $clean = [
            'mode' => ($filters['mode'] ?? 'all') === 'filtered' ? 'filtered' : 'all',
            'branch_id' => $effectiveBranchId,
        ];

        if ($clean['mode'] === 'filtered') {
            foreach (['date_from', 'date_to', 'status', 'category_id', 'brand_id'] as $key) {
                if (isset($filters[$key]) && $filters[$key] !== '' && $filters[$key] !== null) {
                    $clean[$key] = is_numeric($filters[$key]) && in_array($key, ['category_id', 'brand_id'], true)
                        ? (int) $filters[$key]
                        : (string) $filters[$key];
                }
            }
        }

        return $clean;
    }

    private function latestMigrationVersion(): string
    {
        try {
            return (string) (DB::table('migrations')->orderByDesc('id')->value('migration') ?? 'unknown');
        } catch (Throwable) {
            return 'unknown';
        }
    }

    private function sanitizeErrorMessage(Throwable $e): string
    {
        if ($e instanceof RuntimeException) {
            return mb_substr($e->getMessage(), 0, 500);
        }

        return 'Terjadi kesalahan sistem saat membuat arsip backup. Silakan periksa log server.';
    }
}
