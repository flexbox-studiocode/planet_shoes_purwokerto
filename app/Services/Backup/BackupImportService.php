<?php

namespace App\Services\Backup;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Backup;
use App\Models\BackupEntityMap;
use App\Models\BackupImportStaging;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintMessage;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\MembershipApplication;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentProof;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\ShipmentTrackingHistory;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Transactional, idempotent, conflict-safe import engine for Planet Shoes CMS.
 *
 * Key guarantees:
 * - Each module imports inside its own DB::transaction() so failures stay isolated
 *   and never leave a half-imported module.
 * - Uses stable natural keys + BackupEntityMap (never blindly trusts auto-increment IDs).
 * - Supports 3 conflict policies: skip, update, create_new.
 * - Zero side effects: no emails sent, no webhooks triggered, DOIT.id stays disabled.
 * - Stock movements and financial ledgers are strictly deduplicated.
 * - Private media always restores to private 'local' disk with checksum verification.
 */
class BackupImportService
{
    public const POLICY_SKIP = 'skip';

    public const POLICY_UPDATE = 'update';

    public const POLICY_CREATE_NEW = 'create_new';

    public function __construct(
        private readonly BackupMediaService $media,
        private readonly BackupSummaryService $summary,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Execute import from a validated BackupImportStaging record.
     *
     * @param  list<string>  $selectedModules
     */
    public function runImport(
        BackupImportStaging $staging,
        User $actor,
        array $selectedModules,
        string $conflictPolicy = self::POLICY_SKIP,
        string $dependencyMode = 'existing',
    ): Backup {
        if (! $actor->canManage('import-backups') || ! $actor->canManage('restore-backups')) {
            abort(403, 'Anda tidak memiliki izin untuk menjalankan impor/restore backup.');
        }

        if (! $staging->isImportable()) {
            throw new RuntimeException('Arsip staging tidak valid, sudah digunakan, atau telah kedaluwarsa.');
        }

        if (! $actor->isSuperAdmin() && (int) $staging->branch_id !== (int) $actor->branch_id) {
            abort(403, 'Anda tidak memiliki akses ke arsip staging cabang lain.');
        }

        if (! in_array($conflictPolicy, [self::POLICY_SKIP, self::POLICY_UPDATE, self::POLICY_CREATE_NEW], true)) {
            $conflictPolicy = self::POLICY_SKIP;
        }

        $manifest = $staging->manifest ?? [];
        $availableInArchive = is_array($manifest['modules'] ?? null) ? $manifest['modules'] : [];
        $allowedForUser = BackupModuleRegistry::allowedForUser($actor);
        $effectiveBranchId = $this->summary->effectiveBranchId($actor);

        $filtered = array_values(array_filter(
            $selectedModules,
            fn (string $m) => in_array($m, $availableInArchive, true)
                && isset($allowedForUser[$m])
                && $this->summary->canExportModule($actor, $m, $effectiveBranchId),
        ));

        if ($filtered === []) {
            throw new RuntimeException('Pilih minimal satu modul yang tersedia dan diizinkan untuk diimpor.');
        }

        $depResolution = BackupModuleRegistry::resolveDependencies(
            $filtered,
            $dependencyMode,
            array_intersect_key($allowedForUser, array_flip($availableInArchive)),
        );

        if ($dependencyMode === 'strict' && $depResolution['missing'] !== []) {
            $missingNames = array_map(fn ($i) => ($i['module'].' → '.$i['depends_on']), $depResolution['missing']);
            throw new RuntimeException('Dependensi wajib belum terpenuhi untuk impor: '.implode(', ', $missingNames));
        }

        $orderedModules = BackupModuleRegistry::orderModules($depResolution['modules']);
        $uid = Backup::generateUid('PS-RST');

        $backup = Backup::create([
            'backup_uid' => $uid,
            'type' => Backup::TYPE_IMPORT,
            'filename' => $staging->original_filename,
            'storage_disk' => $staging->storage_disk,
            'storage_path' => null,
            'created_by' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role,
            'branch_id' => $effectiveBranchId,
            'scope_label' => $effectiveBranchId
                ? (Branch::query()->whereKey($effectiveBranchId)->value('name') ?? 'Cabang Terbatas')
                : 'Semua Cabang',
            'modules' => $orderedModules,
            'dependency_mode' => $dependencyMode,
            'conflict_policy' => $conflictPolicy,
            'status' => Backup::STATUS_PROCESSING,
            'progress' => 5,
            'current_step' => 'Memulai proses impor',
            'format_version' => (string) ($manifest['format_version'] ?? '1.0'),
            'checksum_sha256' => $staging->checksum_sha256,
            'summary' => $staging->preview,
        ]);

        $staging->update(['status' => BackupImportStaging::STATUS_PROCESSING]);

        $disk = Storage::disk($staging->storage_disk ?: 'local');
        $zipFullPath = $disk->path($staging->storage_path);
        $zip = new ZipArchive;
        if ($zip->open($zipFullPath, ZipArchive::RDONLY) !== true) {
            $staging->update(['status' => BackupImportStaging::STATUS_FAILED]);
            $backup->update([
                'status' => Backup::STATUS_FAILED,
                'error_message' => 'Arsip staging tidak dapat dibuka.',
                'current_step' => 'Impor gagal',
            ]);
            throw new RuntimeException('Arsip staging tidak dapat dibuka.');
        }

        $moduleReports = [];
        $succeededModules = [];
        $failedModules = [];
        $totalInserted = 0;
        $totalUpdated = 0;
        $totalSkipped = 0;
        $totalCreatedNew = 0;
        $totalMediaRestored = 0;
        $haltedBecauseOfFailure = false;
        $sourceBackupUid = (string) ($manifest['backup_id'] ?? $uid);

        try {
            $step = 0;
            $totalSteps = max(1, count($orderedModules));

            // Index media entries by (module, disk, relative_path) for safe lookup.
            $mediaIndex = [];
            foreach (($manifest['media_files'] ?? []) as $m) {
                if (! is_array($m)) {
                    continue;
                }
                $key = ($m['module'] ?? '').'|'.($m['relative_path'] ?? '');
                $mediaIndex[$key] = $m;
            }

            // Ensure branch lookup map is always fresh (create missing only for Super Admin).
            $branchesBySlug = Branch::query()->pluck('id', 'slug')->all();
            if ($actor->isSuperAdmin()) {
                $refBranches = $this->readJson($zip, 'backup/references/branches.json');
                foreach ($refBranches as $rb) {
                    if (! is_array($rb) || empty($rb['slug'])) {
                        continue;
                    }
                    if (! isset($branchesBySlug[$rb['slug']])) {
                        $b = Branch::create([
                            'slug' => $rb['slug'],
                            'code' => $rb['code'] ?? strtoupper(substr($rb['slug'], 0, 3)),
                            'name' => $rb['name'] ?? ucfirst($rb['slug']),
                            'address' => $rb['address'] ?? null,
                            'phone' => $rb['phone'] ?? null,
                            'whatsapp' => $rb['whatsapp'] ?? null,
                            'opening_hours' => $rb['opening_hours'] ?? null,
                            'is_active' => (bool) ($rb['is_active'] ?? true),
                        ]);
                        $branchesBySlug[$b->slug] = $b->id;
                    }
                }
            }

            foreach ($orderedModules as $moduleKey) {
                $step++;
                $label = BackupModuleRegistry::get($moduleKey)['label'] ?? $moduleKey;

                $backup->update([
                    'progress' => min(92, (int) round(10 + (($step - 1) / $totalSteps) * 80)),
                    'current_step' => "Mengimpor {$label}",
                ]);

                try {
                    $result = DB::transaction(function () use (
                        $zip,
                        $moduleKey,
                        $conflictPolicy,
                        $effectiveBranchId,
                        $branchesBySlug,
                        $sourceBackupUid,
                        $actor,
                        $mediaIndex,
                    ): array {
                        return $this->importModule(
                            $zip,
                            $moduleKey,
                            $conflictPolicy,
                            $effectiveBranchId,
                            $branchesBySlug,
                            $sourceBackupUid,
                            $actor,
                            $mediaIndex,
                        );
                    });

                    $moduleReports[$moduleKey] = array_merge(['status' => 'completed', 'label' => $label], $result);
                    $succeededModules[] = $moduleKey;
                    $totalInserted += $result['inserted'];
                    $totalUpdated += $result['updated'];
                    $totalSkipped += $result['skipped'];
                    $totalCreatedNew += $result['created_new'];
                    $totalMediaRestored += $result['media_restored'];
                } catch (Throwable $e) {
                    $safeErr = $e instanceof RuntimeException
                        ? mb_substr($e->getMessage(), 0, 400)
                        : 'Gagal mengimpor modul '.$label.' ('.$e->getCode().'). transaksi modul di-rollback.';

                    $moduleReports[$moduleKey] = [
                        'status' => 'failed',
                        'label' => $label,
                        'inserted' => 0,
                        'updated' => 0,
                        'skipped' => 0,
                        'created_new' => 0,
                        'media_restored' => 0,
                        'warnings' => [],
                        'error' => $safeErr,
                    ];
                    $failedModules[] = $moduleKey;
                    $haltedBecauseOfFailure = true;
                    break;
                }
            }
        } finally {
            $zip->close();
        }

        $finalStatus = $failedModules === [] ? Backup::STATUS_COMPLETED : Backup::STATUS_FAILED;
        $totalProcessed = $totalInserted + $totalUpdated + $totalCreatedNew + $totalSkipped;

        $report = [
            'status' => $finalStatus,
            'conflict_policy' => $conflictPolicy,
            'dependency_mode' => $dependencyMode,
            'succeeded_modules' => $succeededModules,
            'failed_modules' => $failedModules,
            'halted_on_failure' => $haltedBecauseOfFailure,
            'totals' => [
                'inserted' => $totalInserted,
                'updated' => $totalUpdated,
                'created_new' => $totalCreatedNew,
                'skipped' => $totalSkipped,
                'media_restored' => $totalMediaRestored,
            ],
            'modules' => $moduleReports,
        ];

        $backup->update([
            'status' => $finalStatus,
            'progress' => 100,
            'current_step' => $finalStatus === Backup::STATUS_COMPLETED ? 'Impor selesai' : 'Impor gagal sebagian/seluruhnya',
            'total_records' => $totalProcessed,
            'total_files' => $totalMediaRestored,
            'completed_at' => now(),
            'error_message' => $failedModules !== [] ? 'Modul gagal: '.implode(', ', $failedModules).'. Seluruh perubahan pada modul yang gagal telah di-rollback.' : null,
            'report' => $report,
        ]);

        $staging->update([
            'status' => $finalStatus === Backup::STATUS_COMPLETED
                ? BackupImportStaging::STATUS_COMPLETED
                : BackupImportStaging::STATUS_FAILED,
        ]);

        // Clean up staged archive once completed to conserve private storage.
        if ($finalStatus === Backup::STATUS_COMPLETED) {
            $staging->deleteStagedFile();
        }

        $this->audit->record(
            action: $finalStatus === Backup::STATUS_COMPLETED ? 'backup.imported' : 'backup.import_failed',
            auditable: $backup,
            actor: $actor,
            branchId: $effectiveBranchId,
            metadata: [
                'backup_uid' => $backup->backup_uid,
                'staging_uid' => $staging->staging_uid,
                'conflict_policy' => $conflictPolicy,
                'succeeded_modules' => $succeededModules,
                'failed_modules' => $failedModules,
                'totals' => $report['totals'],
            ],
        );

        return $backup->fresh();
    }

    /**
     * Cancel a validated staging import without changing the database.
     */
    public function cancelStaging(BackupImportStaging $staging, User $actor): void
    {
        if (! $actor->isSuperAdmin() && (int) $staging->branch_id !== (int) $actor->branch_id) {
            abort(403, 'Anda tidak memiliki akses untuk membatalkan impor ini.');
        }

        $staging->deleteStagedFile();
        $staging->update(['status' => BackupImportStaging::STATUS_CANCELLED]);

        Backup::create([
            'backup_uid' => Backup::generateUid('PS-RST'),
            'type' => Backup::TYPE_IMPORT,
            'filename' => $staging->original_filename,
            'storage_disk' => $staging->storage_disk,
            'created_by' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role,
            'branch_id' => $staging->branch_id,
            'scope_label' => $staging->branch_id ? (Branch::query()->whereKey($staging->branch_id)->value('name') ?? 'Cabang') : 'Semua Cabang',
            'modules' => $staging->manifest['modules'] ?? [],
            'status' => Backup::STATUS_CANCELLED,
            'progress' => 0,
            'current_step' => 'Dibatalkan oleh admin',
            'checksum_sha256' => $staging->checksum_sha256,
            'report' => ['status' => 'cancelled', 'staging_uid' => $staging->staging_uid],
        ]);

        $this->audit->record('backup.import_cancelled', $staging, $actor, $staging->branch_id, metadata: ['staging_uid' => $staging->staging_uid]);
    }

    /**
     * @param  array<string, int>  $branchesBySlug
     * @param  array<string, array<string, mixed>>  $mediaIndex
     * @return array{inserted: int, updated: int, skipped: int, created_new: int, media_restored: int, warnings: list<string>}
     */
    private function importModule(
        ZipArchive $zip,
        string $module,
        string $policy,
        ?int $effectiveBranchId,
        array $branchesBySlug,
        string $sourceBackupUid,
        User $actor,
        array $mediaIndex,
    ): array {
        $stats = [
            'inserted' => 0,
            'updated' => 0,
            'skipped' => 0,
            'created_new' => 0,
            'media_restored' => 0,
            'warnings' => [],
        ];

        $resolveBranch = function (?string $slug) use ($effectiveBranchId, $branchesBySlug): ?int {
            if ($effectiveBranchId !== null) {
                return $effectiveBranchId;
            }
            if ($slug && isset($branchesBySlug[$slug])) {
                return (int) $branchesBySlug[$slug];
            }

            return null;
        };

        $shouldSkipBranchRow = function (?string $slug) use ($effectiveBranchId, $branchesBySlug): bool {
            if ($effectiveBranchId === null || $slug === null || $slug === '') {
                return false;
            }
            $rowBranchId = $branchesBySlug[$slug] ?? null;

            return $rowBranchId !== null && (int) $rowBranchId !== $effectiveBranchId;
        };

        $restoreMediaIfExists = function (string $mod, ?string $relativePath, bool $overwrite) use ($zip, $mediaIndex, &$stats): void {
            if (! $relativePath) {
                return;
            }
            $entry = $mediaIndex[$mod.'|'.$relativePath] ?? null;
            if ($entry && $this->media->restoreFromArchive($zip, $entry, $overwrite)) {
                $stats['media_restored']++;
            }
        };

        switch ($module) {
            case 'categories':
                $rows = $this->readJson($zip, 'backup/categories/categories.json');
                // First pass: create/update categories without parent_id.
                $parentLinks = [];
                foreach ($rows as $row) {
                    if (! is_array($row) || empty($row['slug'])) {
                        continue;
                    }
                    $slug = (string) $row['slug'];
                    $existing = Category::query()->where('slug', $slug)->first();
                    if ($existing) {
                        if ($policy === self::POLICY_SKIP) {
                            $stats['skipped']++;
                            $parentLinks[$existing->id] = $row['parent_slug'] ?? null;

                            continue;
                        }
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'name' => $row['name'] ?? $existing->name,
                                'description' => $row['description'] ?? $existing->description,
                                'image_path' => $row['image_path'] ?? $existing->image_path,
                                'is_active' => (bool) ($row['is_active'] ?? $existing->is_active),
                                'sort_order' => (int) ($row['sort_order'] ?? $existing->sort_order),
                            ]);
                            $restoreMediaIfExists('categories', $row['image_path'] ?? null, true);
                            $parentLinks[$existing->id] = $row['parent_slug'] ?? null;
                            $stats['updated']++;

                            continue;
                        }
                        // create_new
                        $slug = $this->uniqueSlug(Category::class, $slug);
                        $created = Category::create([
                            'slug' => $slug,
                            'name' => $row['name'] ?? $slug,
                            'description' => $row['description'] ?? null,
                            'image_path' => $row['image_path'] ?? null,
                            'is_active' => (bool) ($row['is_active'] ?? true),
                            'sort_order' => (int) ($row['sort_order'] ?? 0),
                        ]);
                        $restoreMediaIfExists('categories', $row['image_path'] ?? null, false);
                        $this->recordMap($sourceBackupUid, 'categories', 'categories', (string) ($row['external_key'] ?? $row['slug']), $created->id, null);
                        $stats['created_new']++;

                        continue;
                    }

                    $created = Category::create([
                        'slug' => $slug,
                        'name' => $row['name'] ?? $slug,
                        'description' => $row['description'] ?? null,
                        'image_path' => $row['image_path'] ?? null,
                        'is_active' => (bool) ($row['is_active'] ?? true),
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                    ]);
                    $restoreMediaIfExists('categories', $row['image_path'] ?? null, false);
                    $this->recordMap($sourceBackupUid, 'categories', 'categories', $slug, $created->id, null);
                    $parentLinks[$created->id] = $row['parent_slug'] ?? null;
                    $stats['inserted']++;
                }
                // Second pass: resolve parent hierarchy.
                $catIdBySlug = Category::query()->pluck('id', 'slug')->all();
                foreach ($parentLinks as $catId => $parentSlug) {
                    if ($parentSlug && isset($catIdBySlug[$parentSlug]) && (int) $catIdBySlug[$parentSlug] !== (int) $catId) {
                        Category::query()->whereKey($catId)->update(['parent_id' => $catIdBySlug[$parentSlug]]);
                    }
                }
                break;

            case 'brands':
                foreach ($this->readJson($zip, 'backup/brands/brands.json') as $row) {
                    if (! is_array($row) || empty($row['slug'])) {
                        continue;
                    }
                    $slug = (string) $row['slug'];
                    $existing = Brand::query()->where('slug', $slug)->first();
                    if ($existing) {
                        if ($policy === self::POLICY_SKIP) {
                            $stats['skipped']++;

                            continue;
                        }
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'name' => $row['name'] ?? $existing->name,
                                'logo_path' => $row['logo_path'] ?? $existing->logo_path,
                                'is_active' => (bool) ($row['is_active'] ?? $existing->is_active),
                                'sort_order' => (int) ($row['sort_order'] ?? $existing->sort_order),
                            ]);
                            $restoreMediaIfExists('brands', $row['logo_path'] ?? null, true);
                            $stats['updated']++;

                            continue;
                        }
                        $slug = $this->uniqueSlug(Brand::class, $slug);
                        $created = Brand::create([
                            'slug' => $slug,
                            'name' => $row['name'] ?? $slug,
                            'logo_path' => $row['logo_path'] ?? null,
                            'is_active' => (bool) ($row['is_active'] ?? true),
                            'sort_order' => (int) ($row['sort_order'] ?? 0),
                        ]);
                        $restoreMediaIfExists('brands', $row['logo_path'] ?? null, false);
                        $this->recordMap($sourceBackupUid, 'brands', 'brands', (string) ($row['external_key'] ?? $row['slug']), $created->id, null);
                        $stats['created_new']++;

                        continue;
                    }
                    $created = Brand::create([
                        'slug' => $slug,
                        'name' => $row['name'] ?? $slug,
                        'logo_path' => $row['logo_path'] ?? null,
                        'is_active' => (bool) ($row['is_active'] ?? true),
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                    ]);
                    $restoreMediaIfExists('brands', $row['logo_path'] ?? null, false);
                    $this->recordMap($sourceBackupUid, 'brands', 'brands', $slug, $created->id, null);
                    $stats['inserted']++;
                }
                break;

            case 'products':
                $catBySlug = Category::query()->pluck('id', 'slug')->all();
                $brandBySlug = Brand::query()->pluck('id', 'slug')->all();
                $productIdByKey = [];

                foreach ($this->readJson($zip, 'backup/products/products.json') as $row) {
                    if (! is_array($row) || empty($row['slug']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $bId = $resolveBranch($row['branch_slug'] ?? null);
                    $catId = ! empty($row['category_slug']) ? ($catBySlug[$row['category_slug']] ?? null) : null;
                    if (! $catId) {
                        $stats['warnings'][] = "Produk {$row['slug']} dilewati: kategori '{$row['category_slug']}' tidak ditemukan.";
                        $stats['skipped']++;

                        continue;
                    }
                    $brandId = ! empty($row['brand_slug']) ? ($brandBySlug[$row['brand_slug']] ?? null) : null;
                    $slug = (string) $row['slug'];
                    $extKey = (string) ($row['external_key'] ?? $slug);
                    $existing = Product::withTrashed()
                        ->when($bId !== null, fn ($q) => $q->where('branch_id', $bId))
                        ->where('slug', $slug)
                        ->first();

                    if ($existing) {
                        if ($policy === self::POLICY_SKIP) {
                            $productIdByKey[$extKey] = $existing->id;
                            $stats['skipped']++;

                            continue;
                        }
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'category_id' => $catId,
                                'brand_id' => $brandId,
                                'name' => $row['name'] ?? $existing->name,
                                'description' => $row['description'] ?? $existing->description,
                                'status' => ProductStatus::tryFrom((string) ($row['status'] ?? '')) ?? $existing->status,
                                'is_featured' => (bool) ($row['is_featured'] ?? $existing->is_featured),
                                'meta_title' => $row['meta_title'] ?? $existing->meta_title,
                                'meta_description' => $row['meta_description'] ?? $existing->meta_description,
                                'sort_order' => (int) ($row['sort_order'] ?? $existing->sort_order),
                            ]);
                            $productIdByKey[$extKey] = $existing->id;
                            $stats['updated']++;

                            continue;
                        }
                        $slug = $this->uniqueBranchSlug(Product::class, $slug, $bId);
                        $created = Product::create([
                            'branch_id' => $bId,
                            'category_id' => $catId,
                            'brand_id' => $brandId,
                            'name' => $row['name'] ?? $slug,
                            'slug' => $slug,
                            'description' => $row['description'] ?? null,
                            'status' => ProductStatus::tryFrom((string) ($row['status'] ?? '')) ?? ProductStatus::Draft,
                            'is_featured' => (bool) ($row['is_featured'] ?? false),
                            'meta_title' => $row['meta_title'] ?? null,
                            'meta_description' => $row['meta_description'] ?? null,
                            'sort_order' => (int) ($row['sort_order'] ?? 0),
                        ]);
                        $productIdByKey[$extKey] = $created->id;
                        $this->recordMap($sourceBackupUid, 'products', 'products', $extKey, $created->id, $bId);
                        $stats['created_new']++;

                        continue;
                    }

                    $created = Product::create([
                        'branch_id' => $bId,
                        'category_id' => $catId,
                        'brand_id' => $brandId,
                        'name' => $row['name'] ?? $slug,
                        'slug' => $slug,
                        'description' => $row['description'] ?? null,
                        'status' => ProductStatus::tryFrom((string) ($row['status'] ?? '')) ?? ProductStatus::Draft,
                        'is_featured' => (bool) ($row['is_featured'] ?? false),
                        'meta_title' => $row['meta_title'] ?? null,
                        'meta_description' => $row['meta_description'] ?? null,
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                    ]);
                    $productIdByKey[$extKey] = $created->id;
                    $this->recordMap($sourceBackupUid, 'products', 'products', $extKey, $created->id, $bId);
                    $stats['inserted']++;
                }

                // Import variants.
                foreach ($this->readJson($zip, 'backup/products/variants.json') as $vRow) {
                    if (! is_array($vRow) || empty($vRow['sku']) || $shouldSkipBranchRow($vRow['branch_slug'] ?? null)) {
                        continue;
                    }
                    $bId = $resolveBranch($vRow['branch_slug'] ?? null);
                    $pId = $productIdByKey[$vRow['product_key'] ?? ''] ?? null;
                    if (! $pId) {
                        continue;
                    }
                    $sku = (string) $vRow['sku'];
                    $existingV = ProductVariant::query()
                        ->when($bId !== null, fn ($q) => $q->where('branch_id', $bId))
                        ->where('sku', $sku)
                        ->first();
                    if ($existingV) {
                        if ($policy === self::POLICY_UPDATE) {
                            $existingV->update([
                                'size' => $vRow['size'] ?? $existingV->size,
                                'color' => $vRow['color'] ?? $existingV->color,
                                'weight_grams' => $vRow['weight_grams'] ?? $existingV->weight_grams,
                                'price' => $vRow['price'] ?? $existingV->price,
                                'compare_at_price' => $vRow['compare_at_price'] ?? $existingV->compare_at_price,
                                'is_active' => (bool) ($vRow['is_active'] ?? $existingV->is_active),
                                'sort_order' => (int) ($vRow['sort_order'] ?? $existingV->sort_order),
                            ]);
                        } elseif ($policy === self::POLICY_CREATE_NEW) {
                            $newSku = $this->uniqueBranchSku($sku, $bId);
                            ProductVariant::create([
                                'branch_id' => $bId,
                                'product_id' => $pId,
                                'sku' => $newSku,
                                'size' => $vRow['size'] ?? 'ALL',
                                'color' => $vRow['color'] ?? null,
                                'weight_grams' => $vRow['weight_grams'] ?? 500,
                                'price' => $vRow['price'] ?? 0,
                                'compare_at_price' => $vRow['compare_at_price'] ?? null,
                                'is_active' => (bool) ($vRow['is_active'] ?? true),
                                'sort_order' => (int) ($vRow['sort_order'] ?? 0),
                            ]);
                        }

                        continue;
                    }
                    ProductVariant::create([
                        'branch_id' => $bId,
                        'product_id' => $pId,
                        'sku' => $sku,
                        'size' => $vRow['size'] ?? 'ALL',
                        'color' => $vRow['color'] ?? null,
                        'weight_grams' => $vRow['weight_grams'] ?? 500,
                        'price' => $vRow['price'] ?? 0,
                        'compare_at_price' => $vRow['compare_at_price'] ?? null,
                        'is_active' => (bool) ($vRow['is_active'] ?? true),
                        'sort_order' => (int) ($vRow['sort_order'] ?? 0),
                    ]);
                }

                // Import product images & restore public media binaries.
                foreach ($this->readJson($zip, 'backup/products/product-images.json') as $iRow) {
                    if (! is_array($iRow) || empty($iRow['path'])) {
                        continue;
                    }
                    $pId = $productIdByKey[$iRow['product_key'] ?? ''] ?? null;
                    if (! $pId) {
                        continue;
                    }
                    $existsImg = ProductImage::query()->where('product_id', $pId)->where('path', $iRow['path'])->exists();
                    if (! $existsImg) {
                        ProductImage::create([
                            'product_id' => $pId,
                            'path' => $iRow['path'],
                            'alt' => $iRow['alt'] ?? null,
                            'color' => $iRow['color'] ?? null,
                            'is_primary' => (bool) ($iRow['is_primary'] ?? false),
                            'is_active' => (bool) ($iRow['is_active'] ?? true),
                            'sort_order' => (int) ($iRow['sort_order'] ?? 0),
                        ]);
                    }
                    $restoreMediaIfExists('products', $iRow['path'], $policy === self::POLICY_UPDATE);
                }
                break;

            case 'stock':
                foreach ($this->readJson($zip, 'backup/stock/inventories.json') as $row) {
                    if (! is_array($row) || empty($row['variant_sku']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $bId = $resolveBranch($row['branch_slug'] ?? null);
                    $variant = ProductVariant::query()
                        ->when($bId !== null, fn ($q) => $q->where('branch_id', $bId))
                        ->where('sku', $row['variant_sku'])
                        ->first();
                    if (! $variant) {
                        $stats['warnings'][] = "Stok untuk SKU {$row['variant_sku']} dilewati: varian tidak ditemukan.";
                        $stats['skipped']++;

                        continue;
                    }
                    $existing = Inventory::query()->where('product_variant_id', $variant->id)->first();
                    if ($existing) {
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'branch_id' => $bId,
                                'quantity_on_hand' => max(0, (int) ($row['quantity_on_hand'] ?? 0)),
                                'quantity_reserved' => max(0, (int) ($row['quantity_reserved'] ?? 0)),
                            ]);
                            $stats['updated']++;
                        } else {
                            // Never double stock on skip or create_new!
                            $stats['skipped']++;
                        }

                        continue;
                    }
                    Inventory::create([
                        'branch_id' => $bId,
                        'product_variant_id' => $variant->id,
                        'quantity_on_hand' => max(0, (int) ($row['quantity_on_hand'] ?? 0)),
                        'quantity_reserved' => max(0, (int) ($row['quantity_reserved'] ?? 0)),
                    ]);
                    $stats['inserted']++;
                }

                // Strictly deduplicated inventory movements via BackupEntityMap!
                foreach ($this->readJson($zip, 'backup/stock/inventory-movements.json') as $mRow) {
                    if (! is_array($mRow) || empty($mRow['external_key']) || empty($mRow['variant_sku']) || $shouldSkipBranchRow($mRow['branch_slug'] ?? null)) {
                        continue;
                    }
                    $bId = $resolveBranch($mRow['branch_slug'] ?? null);
                    if ($this->hasMap('inventory_movements', (string) $mRow['external_key'], $bId)) {
                        continue;
                    }
                    $variant = ProductVariant::query()
                        ->when($bId !== null, fn ($q) => $q->where('branch_id', $bId))
                        ->where('sku', $mRow['variant_sku'])
                        ->first();
                    if (! $variant) {
                        continue;
                    }
                    $mov = InventoryMovement::create([
                        'branch_id' => $bId,
                        'product_variant_id' => $variant->id,
                        'movement_type' => $mRow['movement_type'] ?? 'adjustment',
                        'quantity_delta' => (int) ($mRow['quantity_delta'] ?? 0),
                        'quantity_before' => max(0, (int) ($mRow['quantity_before'] ?? 0)),
                        'quantity_after' => max(0, (int) ($mRow['quantity_after'] ?? 0)),
                        'reference_type' => $mRow['reference_type'] ?? null,
                        'reference_id' => $mRow['reference_id'] ?? null,
                        'reason' => $mRow['reason'] ?? 'Backup restore',
                        'created_by' => $actor->id,
                        'created_at' => $mRow['created_at'] ?: now(),
                    ]);
                    $this->recordMap($sourceBackupUid, 'stock', 'inventory_movements', (string) $mRow['external_key'], $mov->id, $bId);
                }
                break;

            case 'customers':
                $customerIdByEmail = Customer::withTrashed()->pluck('id', 'email')->all();
                foreach ($this->readJson($zip, 'backup/customers/customers.json') as $row) {
                    if (! is_array($row) || empty($row['email'])) {
                        continue;
                    }
                    $email = strtolower(trim((string) $row['email']));
                    $existing = Customer::withTrashed()->where('email', $email)->first();
                    if ($existing) {
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'name' => $row['name'] ?? $existing->name,
                                'phone' => $row['phone'] ?? $existing->phone,
                                'birth_date' => $row['birth_date'] ?? $existing->birth_date,
                                'membership_status' => $row['membership_status'] ?? $existing->membership_status,
                                'membership_starts_at' => $row['membership_starts_at'] ?? $existing->membership_starts_at,
                                'membership_ends_at' => $row['membership_ends_at'] ?? $existing->membership_ends_at,
                                'membership_points' => (int) ($row['membership_points'] ?? $existing->membership_points),
                                'is_active' => (bool) ($row['is_active'] ?? $existing->is_active),
                            ]);
                            $customerIdByEmail[$email] = $existing->id;
                            $stats['updated']++;
                        } else {
                            // Never silently duplicate customer emails.
                            $customerIdByEmail[$email] = $existing->id;
                            $stats['skipped']++;
                            if ($policy === self::POLICY_CREATE_NEW) {
                                $stats['warnings'][] = "Pelanggan {$email} dilewati karena email harus unik.";
                            }
                        }

                        continue;
                    }
                    // Random unusable password since passwords are never exported!
                    $created = Customer::create([
                        'name' => $row['name'] ?? $email,
                        'email' => $email,
                        'phone' => $row['phone'] ?? null,
                        'birth_date' => $row['birth_date'] ?? null,
                        'password' => Hash::make(Str::random(40)),
                        'email_verified_at' => $row['email_verified_at'] ?? null,
                        'membership_status' => $row['membership_status'] ?? null,
                        'membership_starts_at' => $row['membership_starts_at'] ?? null,
                        'membership_ends_at' => $row['membership_ends_at'] ?? null,
                        'membership_points' => (int) ($row['membership_points'] ?? 0),
                        'is_active' => (bool) ($row['is_active'] ?? true),
                    ]);
                    $customerIdByEmail[$email] = $created->id;
                    $stats['inserted']++;
                }

                foreach ($this->readJson($zip, 'backup/customers/customer-addresses.json') as $aRow) {
                    if (! is_array($aRow) || empty($aRow['customer_email'])) {
                        continue;
                    }
                    $email = strtolower(trim((string) $aRow['customer_email']));
                    $cId = $customerIdByEmail[$email] ?? null;
                    if (! $cId) {
                        continue;
                    }
                    $extKey = (string) ($aRow['external_key'] ?? '');
                    if ($extKey !== '' && $this->hasMap('customer_addresses', $extKey, null)) {
                        continue;
                    }
                    $addr = CustomerAddress::create([
                        'customer_id' => $cId,
                        'label' => $aRow['label'] ?? 'Alamat',
                        'recipient_name' => $aRow['recipient_name'] ?? 'Penerima',
                        'recipient_phone' => $aRow['recipient_phone'] ?? '',
                        'province_id' => $aRow['province_id'] ?? null,
                        'regency_id' => $aRow['regency_id'] ?? null,
                        'district_id' => $aRow['district_id'] ?? null,
                        'village_id' => $aRow['village_id'] ?? null,
                        'latitude' => $aRow['latitude'] ?? null,
                        'longitude' => $aRow['longitude'] ?? null,
                        'location_source' => $aRow['location_source'] ?? null,
                        'location_accuracy_meters' => $aRow['location_accuracy_meters'] ?? null,
                        'postal_code' => $aRow['postal_code'] ?? null,
                        'address' => $aRow['address'] ?? '',
                        'notes' => $aRow['notes'] ?? null,
                        'is_primary' => (bool) ($aRow['is_primary'] ?? false),
                    ]);
                    if ($extKey !== '') {
                        $this->recordMap($sourceBackupUid, 'customers', 'customer_addresses', $extKey, $addr->id, null);
                    }
                }
                break;

            case 'promotions':
                foreach ($this->readJson($zip, 'backup/promotions/promotions.json') as $row) {
                    if (! is_array($row) || empty($row['code']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $bId = $resolveBranch($row['branch_slug'] ?? null);
                    $code = (string) $row['code'];
                    $existing = Promotion::query()
                        ->when($bId !== null, fn ($q) => $q->where('branch_id', $bId))
                        ->where('code', $code)
                        ->first();
                    if ($existing) {
                        if ($policy === self::POLICY_SKIP) {
                            $stats['skipped']++;

                            continue;
                        }
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'name' => $row['name'] ?? $existing->name,
                                'type' => $row['type'] ?? $existing->type,
                                'value' => $row['value'] ?? $existing->value,
                                'minimum_purchase' => $row['minimum_purchase'] ?? $existing->minimum_purchase,
                                'starts_at' => $row['starts_at'] ?? $existing->starts_at,
                                'ends_at' => $row['ends_at'] ?? $existing->ends_at,
                                'usage_limit' => $row['usage_limit'] ?? $existing->usage_limit,
                                'is_active' => (bool) ($row['is_active'] ?? $existing->is_active),
                            ]);
                            $stats['updated']++;

                            continue;
                        }
                        $code = $code.'-IMP-'.strtoupper(Str::random(4));
                        Promotion::create([
                            'branch_id' => $bId,
                            'applies_to_all_branches' => (bool) ($row['applies_to_all_branches'] ?? false),
                            'code' => $code,
                            'name' => $row['name'] ?? $code,
                            'type' => $row['type'] ?? 'fixed',
                            'value' => $row['value'] ?? 0,
                            'minimum_purchase' => $row['minimum_purchase'] ?? 0,
                            'starts_at' => $row['starts_at'] ?? null,
                            'ends_at' => $row['ends_at'] ?? null,
                            'usage_limit' => $row['usage_limit'] ?? null,
                            'used_count' => 0,
                            'is_active' => false,
                        ]);
                        $stats['created_new']++;

                        continue;
                    }
                    Promotion::create([
                        'branch_id' => $bId,
                        'applies_to_all_branches' => (bool) ($row['applies_to_all_branches'] ?? false),
                        'code' => $code,
                        'name' => $row['name'] ?? $code,
                        'type' => $row['type'] ?? 'fixed',
                        'value' => $row['value'] ?? 0,
                        'minimum_purchase' => $row['minimum_purchase'] ?? 0,
                        'starts_at' => $row['starts_at'] ?? null,
                        'ends_at' => $row['ends_at'] ?? null,
                        'usage_limit' => $row['usage_limit'] ?? null,
                        'used_count' => (int) ($row['used_count'] ?? 0),
                        'is_active' => (bool) ($row['is_active'] ?? true),
                    ]);
                    $stats['inserted']++;
                }
                break;

            case 'orders':
                $customerByEmail = Customer::withTrashed()->pluck('id', 'email')->all();
                $orderIdByNum = Order::query()->pluck('id', 'order_number')->all();

                foreach ($this->readJson($zip, 'backup/orders/orders.json') as $row) {
                    if (! is_array($row) || empty($row['order_number']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $bId = $resolveBranch($row['branch_slug'] ?? null);
                    $orderNumber = (string) $row['order_number'];
                    $existing = Order::query()->where('order_number', $orderNumber)->first();
                    if ($existing) {
                        if ($policy === self::POLICY_SKIP) {
                            $orderIdByNum[$orderNumber] = $existing->id;
                            $stats['skipped']++;

                            continue;
                        }
                        if ($policy === self::POLICY_UPDATE) {
                            // Never overwrite financial totals or payment status silently.
                            $existing->update([
                                'notes' => $row['notes'] ?? $existing->notes,
                                'order_status' => OrderStatus::tryFrom((string) ($row['order_status'] ?? '')) ?? $existing->order_status,
                            ]);
                            $orderIdByNum[$orderNumber] = $existing->id;
                            $stats['updated']++;

                            continue;
                        }
                        // create_new safely refused for orders to protect financial integrity.
                        $orderIdByNum[$orderNumber] = $existing->id;
                        $stats['skipped']++;
                        $stats['warnings'][] = "Pesanan {$orderNumber} dilewati: duplikasi pesanan tidak diizinkan demi integritas transaksi.";

                        continue;
                    }

                    $cId = ! empty($row['customer_email'])
                        ? ($customerByEmail[strtolower(trim((string) $row['customer_email']))] ?? null)
                        : null;
                    $promoId = ! empty($row['promotion_code'])
                        ? Promotion::query()->where('code', $row['promotion_code'])->value('id')
                        : null;

                    $created = Order::create([
                        'customer_id' => $cId,
                        'branch_id' => $bId,
                        'order_number' => $orderNumber,
                        'branch_code' => $row['branch_code'] ?? null,
                        'access_token' => bin2hex(random_bytes(24)),
                        'recipient_name' => $row['recipient_name'] ?? 'Pelanggan',
                        'recipient_phone' => $row['recipient_phone'] ?? '',
                        'address' => $row['address'] ?? '',
                        'province' => $row['province'] ?? '',
                        'city' => $row['city'] ?? '',
                        'district' => $row['district'] ?? '',
                        'village' => $row['village'] ?? null,
                        'postal_code' => $row['postal_code'] ?? null,
                        'notes' => $row['notes'] ?? null,
                        'subtotal' => $row['subtotal'] ?? 0,
                        'discount_total' => $row['discount_total'] ?? 0,
                        'shipping_cost' => $row['shipping_cost'] ?? 0,
                        'grand_total' => $row['grand_total'] ?? 0,
                        'order_status' => OrderStatus::tryFrom((string) ($row['order_status'] ?? '')) ?? OrderStatus::PendingPayment,
                        'payment_status' => PaymentStatus::tryFrom((string) ($row['payment_status'] ?? '')) ?? PaymentStatus::Pending,
                        'promotion_id' => $promoId,
                        'promotion_code' => $row['promotion_code'] ?? null,
                        'shipping_provider' => $row['shipping_provider'] ?? null,
                        'shipping_service' => $row['shipping_service'] ?? null,
                        'shipping_rate_snapshot' => $row['shipping_rate_snapshot'] ?? null,
                        'placed_at' => $row['placed_at'] ?? now(),
                        'payment_deadline_at' => $row['payment_deadline_at'] ?? null,
                        'expired_at' => $row['expired_at'] ?? null,
                        'stock_committed_at' => $row['stock_committed_at'] ?? null,
                        'policy_version' => $row['policy_version'] ?? null,
                        'policy_accepted_at' => $row['policy_accepted_at'] ?? null,
                    ]);
                    $orderIdByNum[$orderNumber] = $created->id;
                    $stats['inserted']++;
                }

                foreach ($this->readJson($zip, 'backup/orders/order-items.json') as $iRow) {
                    if (! is_array($iRow) || empty($iRow['order_number'])) {
                        continue;
                    }
                    $oId = $orderIdByNum[$iRow['order_number']] ?? null;
                    if (! $oId) {
                        continue;
                    }
                    $extKey = (string) ($iRow['external_key'] ?? '');
                    if ($extKey !== '' && $this->hasMap('order_items', $extKey, null)) {
                        continue;
                    }
                    $variantId = ! empty($iRow['sku']) ? ProductVariant::query()->where('sku', $iRow['sku'])->value('id') : null;
                    $item = OrderItem::create([
                        'order_id' => $oId,
                        'product_variant_id' => $variantId,
                        'product_name' => $iRow['product_name'] ?? 'Produk',
                        'sku' => $iRow['sku'] ?? 'SKU',
                        'variant_size' => $iRow['variant_size'] ?? null,
                        'variant_color' => $iRow['variant_color'] ?? null,
                        'unit_price' => $iRow['unit_price'] ?? 0,
                        'quantity' => max(1, (int) ($iRow['quantity'] ?? 1)),
                        'line_total' => $iRow['line_total'] ?? 0,
                    ]);
                    if ($extKey !== '') {
                        $this->recordMap($sourceBackupUid, 'orders', 'order_items', $extKey, $item->id, null);
                    }
                }

                foreach ($this->readJson($zip, 'backup/orders/order-history.json') as $hRow) {
                    if (! is_array($hRow) || empty($hRow['order_number'])) {
                        continue;
                    }
                    $oId = $orderIdByNum[$hRow['order_number']] ?? null;
                    if (! $oId) {
                        continue;
                    }
                    $extKey = (string) ($hRow['external_key'] ?? '');
                    if ($extKey !== '' && $this->hasMap('order_status_histories', $extKey, null)) {
                        continue;
                    }
                    $hist = OrderStatusHistory::create([
                        'order_id' => $oId,
                        'from_status' => $hRow['from_status'] ?? null,
                        'to_status' => $hRow['to_status'] ?? 'pending_payment',
                        'note' => $hRow['note'] ?? null,
                        'changed_by' => $actor->id,
                        'created_at' => $hRow['created_at'] ?: now(),
                    ]);
                    if ($extKey !== '') {
                        $this->recordMap($sourceBackupUid, 'orders', 'order_status_histories', $extKey, $hist->id, null);
                    }
                }
                break;

            case 'payments':
                if (Schema::hasTable('payment_methods')) {
                    foreach ($this->readJson($zip, 'backup/payments/payment-methods.json') as $pmRow) {
                        if (! is_array($pmRow) || empty($pmRow['code'])) {
                            continue;
                        }
                        $existingPm = PaymentMethod::query()->where('code', $pmRow['code'])->first();
                        if (! $existingPm) {
                            PaymentMethod::create([
                                'code' => $pmRow['code'],
                                'type' => $pmRow['type'] ?? PaymentMethod::TYPE_BANK_TRANSFER,
                                'name' => $pmRow['name'] ?? $pmRow['code'],
                                'bank_name' => $pmRow['bank_name'] ?? null,
                                'account_number' => $pmRow['account_number'] ?? null,
                                'account_holder' => $pmRow['account_holder'] ?? null,
                                'merchant_name' => $pmRow['merchant_name'] ?? null,
                                'nmid' => $pmRow['nmid'] ?? null,
                                'terminal_code' => $pmRow['terminal_code'] ?? null,
                                'qris_image_path' => $pmRow['qris_image_path'] ?? null,
                                'qris_image_disk' => $pmRow['qris_image_disk'] ?? 'local',
                                'instructions' => $pmRow['instructions'] ?? null,
                                'is_active' => (bool) ($pmRow['is_active'] ?? true),
                                'requires_proof' => (bool) ($pmRow['requires_proof'] ?? true),
                                'sort_order' => (int) ($pmRow['sort_order'] ?? 0),
                            ]);
                        }
                        if (($pmRow['qris_image_disk'] ?? '') === 'local') {
                            $restoreMediaIfExists('payments', $pmRow['qris_image_path'] ?? null, $policy === self::POLICY_UPDATE);
                        }
                    }
                }

                $paymentIdByRef = [];
                foreach ($this->readJson($zip, 'backup/payments/payments.json') as $row) {
                    if (! is_array($row) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $bId = $resolveBranch($row['branch_slug'] ?? null);
                    $ref = (string) ($row['provider_reference'] ?? '');
                    $extKey = (string) ($row['external_key'] ?? $ref);
                    $orderId = ! empty($row['order_number']) ? Order::query()->where('order_number', $row['order_number'])->value('id') : null;
                    if (! $orderId) {
                        $stats['warnings'][] = "Pembayaran {$extKey} dilewati: pesanan '{$row['order_number']}' tidak ditemukan.";
                        $stats['skipped']++;

                        continue;
                    }

                    $existing = $ref !== '' ? Payment::query()->where('provider_reference', $ref)->first() : null;
                    if ($existing) {
                        $paymentIdByRef[$extKey] = $existing->id;
                        // Never mutate payment amounts or flip status to paid automatically!
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'reconciliation_note' => $row['reconciliation_note'] ?? $existing->reconciliation_note,
                            ]);
                            $restoreMediaIfExists('payments', $row['proof_path'] ?? null, true);
                            $stats['updated']++;
                        } else {
                            $stats['skipped']++;
                        }

                        continue;
                    }

                    $pmId = ! empty($row['payment_method_code'])
                        ? PaymentMethod::query()->where('code', $row['payment_method_code'])->value('id')
                        : null;
                    $approverId = ! empty($row['approved_by_email'])
                        ? User::query()->where('email', $row['approved_by_email'])->value('id')
                        : null;

                    $created = Payment::create([
                        'branch_id' => $bId,
                        'order_id' => $orderId,
                        'payment_method_id' => $pmId,
                        'provider' => $row['provider'] ?? 'manual',
                        'method' => $row['method'] ?? 'manual_transfer',
                        'provider_reference' => $ref !== '' ? $ref : null,
                        'amount' => $row['amount'] ?? 0,
                        'currency' => $row['currency'] ?? 'IDR',
                        'status' => PaymentStatus::tryFrom((string) ($row['status'] ?? '')) ?? PaymentStatus::Pending,
                        'instructions' => $row['instructions'] ?? null,
                        'method_snapshot' => $row['method_snapshot'] ?? null,
                        'metadata' => $row['metadata'] ?? null,
                        'proof_path' => $row['proof_path'] ?? null,
                        'paid_at' => $row['paid_at'] ?? null,
                        'expires_at' => $row['expires_at'] ?? null,
                        'approved_by' => $approverId,
                        'approved_at' => $row['approved_at'] ?? null,
                        'rejected_at' => $row['rejected_at'] ?? null,
                        'rejection_reason' => $row['rejection_reason'] ?? null,
                        'late_payment_flag' => (bool) ($row['late_payment_flag'] ?? false),
                        'reconciled_at' => $row['reconciled_at'] ?? null,
                        'reconciliation_note' => $row['reconciliation_note'] ?? null,
                    ]);
                    $paymentIdByRef[$extKey] = $created->id;
                    $restoreMediaIfExists('payments', $row['proof_path'] ?? null, false);
                    $stats['inserted']++;
                }

                if (Schema::hasTable('payment_proofs')) {
                    foreach ($this->readJson($zip, 'backup/payments/payment-proofs.json') as $pfRow) {
                        if (! is_array($pfRow) || empty($pfRow['storage_path']) || $shouldSkipBranchRow($pfRow['branch_slug'] ?? null)) {
                            continue;
                        }
                        $pId = $paymentIdByRef[$pfRow['payment_ref'] ?? ''] ?? null;
                        $oId = ! empty($pfRow['order_number']) ? Order::query()->where('order_number', $pfRow['order_number'])->value('id') : null;
                        if (! $pId || ! $oId) {
                            continue;
                        }
                        $existsPf = PaymentProof::query()->where('payment_id', $pId)->where('storage_path', $pfRow['storage_path'])->exists();
                        if (! $existsPf) {
                            PaymentProof::create([
                                'payment_id' => $pId,
                                'order_id' => $oId,
                                'branch_id' => $resolveBranch($pfRow['branch_slug'] ?? null),
                                'uploaded_by_type' => $pfRow['uploaded_by_type'] ?? 'customer',
                                'storage_disk' => 'local', // Always private!
                                'storage_path' => $pfRow['storage_path'],
                                'original_filename' => $pfRow['original_filename'] ?? 'proof.jpg',
                                'mime_type' => $pfRow['mime_type'] ?? 'application/octet-stream',
                                'size' => (int) ($pfRow['size'] ?? 0),
                                'status' => $pfRow['status'] ?? PaymentProof::STATUS_SUBMITTED,
                                'reviewed_at' => $pfRow['reviewed_at'] ?? null,
                                'rejection_reason' => $pfRow['rejection_reason'] ?? null,
                                'customer_note' => $pfRow['customer_note'] ?? null,
                                'sender_name' => $pfRow['sender_name'] ?? null,
                                'sender_provider' => $pfRow['sender_provider'] ?? null,
                                'payer_whatsapp' => $pfRow['payer_whatsapp'] ?? null,
                            ]);
                        }
                        $restoreMediaIfExists('payments', $pfRow['storage_path'], $policy === self::POLICY_UPDATE);
                    }
                }
                break;

            case 'shipments':
            case 'instant_delivery':
                $path = $module === 'instant_delivery'
                    ? 'backup/instant-delivery/shipments.json'
                    : 'backup/shipments/shipments.json';
                foreach ($this->readJson($zip, $path) as $row) {
                    if (! is_array($row) || empty($row['order_number']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $orderId = Order::query()->where('order_number', $row['order_number'])->value('id');
                    if (! $orderId) {
                        $stats['skipped']++;

                        continue;
                    }
                    $bId = $resolveBranch($row['branch_slug'] ?? null);
                    $existing = Shipment::query()->where('order_id', $orderId)->first();
                    if ($existing) {
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'tracking_number' => $row['tracking_number'] ?? $existing->tracking_number,
                                'shipping_status' => $row['shipping_status'] ?? $existing->shipping_status,
                                'notes' => $row['notes'] ?? $existing->notes,
                                'delivered_at' => $row['delivered_at'] ?? $existing->delivered_at,
                            ]);
                            if ($module === 'instant_delivery') {
                                $restoreMediaIfExists('instant_delivery', $row['handover_proof_path'] ?? null, true);
                            }
                            $stats['updated']++;
                        } else {
                            $stats['skipped']++;
                        }

                        continue;
                    }
                    Shipment::create([
                        'order_id' => $orderId,
                        'branch_id' => $bId,
                        'origin_snapshot' => $row['origin_snapshot'] ?? null,
                        'destination_snapshot' => $row['destination_snapshot'] ?? null,
                        'provider' => $row['provider'] ?? 'manual',
                        'service' => $row['service'] ?? null,
                        'tracking_number' => $row['tracking_number'] ?? null,
                        'shipped_at' => $row['shipped_at'] ?? null,
                        'notes' => $row['notes'] ?? null,
                        'biteship_order_id' => $row['biteship_order_id'] ?? null,
                        'tracking_id' => $row['tracking_id'] ?? null,
                        'waybill_id' => $row['waybill_id'] ?? null,
                        'courier_code' => $row['courier_code'] ?? null,
                        'courier_service_code' => $row['courier_service_code'] ?? null,
                        'courier_service_name' => $row['courier_service_name'] ?? null,
                        'courier_name' => $row['courier_name'] ?? null,
                        'shipping_status' => $row['shipping_status'] ?? null,
                        'shipping_fee' => $row['shipping_fee'] ?? null,
                        'actual_shipping_cost' => $row['actual_shipping_cost'] ?? null,
                        'metadata' => $row['metadata'] ?? null,
                        'tracking_link' => $row['tracking_link'] ?? null,
                        'driver_name' => $row['driver_name'] ?? null,
                        'driver_phone' => $row['driver_phone'] ?? null,
                        'driver_plate_number' => $row['driver_plate_number'] ?? null,
                        'assigned_courier_name' => $row['assigned_courier_name'] ?? null,
                        'assigned_courier_phone' => $row['assigned_courier_phone'] ?? null,
                        'handover_proof_path' => $row['handover_proof_path'] ?? null,
                        'handover_proof_mime' => $row['handover_proof_mime'] ?? null,
                        'handover_proof_original_name' => $row['handover_proof_original_name'] ?? null,
                        'handover_at' => $row['handover_at'] ?? null,
                        'delivered_at' => $row['delivered_at'] ?? null,
                        'creation_status' => $row['creation_status'] ?? Shipment::CREATION_MANUAL,
                    ]);
                    if ($module === 'instant_delivery') {
                        $restoreMediaIfExists('instant_delivery', $row['handover_proof_path'] ?? null, false);
                    }
                    $stats['inserted']++;
                }
                break;

            case 'shipment_history':
                foreach ($this->readJson($zip, 'backup/shipments/shipment-history.json') as $row) {
                    if (! is_array($row) || empty($row['external_key']) || empty($row['order_number'])) {
                        continue;
                    }
                    if ($this->hasMap('shipment_tracking_histories', (string) $row['external_key'], null)) {
                        $stats['skipped']++;

                        continue;
                    }
                    $orderId = Order::query()->where('order_number', $row['order_number'])->value('id');
                    $shipmentId = $orderId ? Shipment::query()->where('order_id', $orderId)->value('id') : null;
                    if (! $shipmentId) {
                        $stats['skipped']++;

                        continue;
                    }
                    $h = ShipmentTrackingHistory::create([
                        'shipment_id' => $shipmentId,
                        'actor_id' => $actor->id,
                        'actor_name' => $row['actor_name'] ?? 'Restore',
                        'status' => $row['status'] ?? 'pending',
                        'note' => $row['note'] ?? null,
                        'service_type' => $row['service_type'] ?? null,
                        'location' => $row['location'] ?? null,
                        'occurred_at' => $row['occurred_at'] ?? now(),
                        'raw' => $row['raw'] ?? null,
                    ]);
                    $this->recordMap($sourceBackupUid, 'shipment_history', 'shipment_tracking_histories', (string) $row['external_key'], $h->id, null);
                    $stats['inserted']++;
                }
                break;

            case 'memberships':
                if (Schema::hasTable('membership_applications')) {
                    foreach ($this->readJson($zip, 'backup/memberships/applications.json') as $row) {
                        if (! is_array($row) || empty($row['application_number'])) {
                            continue;
                        }
                        $existing = MembershipApplication::query()->where('application_number', $row['application_number'])->first();
                        if ($existing) {
                            if ($policy === self::POLICY_UPDATE) {
                                $existing->update(['admin_note' => $row['admin_note'] ?? $existing->admin_note]);
                                $restoreMediaIfExists('memberships', $row['payment_proof_path'] ?? null, true);
                                $stats['updated']++;
                            } else {
                                $stats['skipped']++;
                            }

                            continue;
                        }
                        $cId = ! empty($row['customer_email'])
                            ? Customer::withTrashed()->where('email', strtolower(trim((string) $row['customer_email'])))->value('id')
                            : null;
                        if (! $cId) {
                            $stats['skipped']++;

                            continue;
                        }
                        MembershipApplication::create([
                            'customer_id' => $cId,
                            'application_number' => $row['application_number'],
                            'applicant_name' => $row['applicant_name'] ?? 'Member',
                            'applicant_email' => $row['applicant_email'] ?? $row['customer_email'],
                            'applicant_phone' => $row['applicant_phone'] ?? '',
                            'full_name' => $row['full_name'] ?? $row['applicant_name'] ?? 'Member',
                            'gender' => $row['gender'] ?? null,
                            'birth_date' => $row['birth_date'] ?? null,
                            'identity_number' => $row['identity_number'] ?? null,
                            'address' => $row['address'] ?? '',
                            'province' => $row['province'] ?? '',
                            'regency' => $row['regency'] ?? '',
                            'district' => $row['district'] ?? '',
                            'postal_code' => $row['postal_code'] ?? '',
                            'registration_fee' => (int) ($row['registration_fee'] ?? 0),
                            'payment_proof_path' => $row['payment_proof_path'] ?? null,
                            'payment_proof_original_name' => $row['payment_proof_original_name'] ?? null,
                            'payment_proof_mime' => $row['payment_proof_mime'] ?? null,
                            'payment_proof_size' => $row['payment_proof_size'] ?? null,
                            'terms_accepted' => (bool) ($row['terms_accepted'] ?? true),
                            'terms_version' => $row['terms_version'] ?? null,
                            'status' => $row['status'] ?? MembershipApplication::STATUS_PENDING,
                            'submitted_at' => $row['submitted_at'] ?? now(),
                            'decided_at' => $row['decided_at'] ?? null,
                            'rejection_reason' => $row['rejection_reason'] ?? null,
                            'admin_note' => $row['admin_note'] ?? null,
                            'membership_starts_at' => $row['membership_starts_at'] ?? null,
                            'membership_ends_at' => $row['membership_ends_at'] ?? null,
                        ]);
                        $restoreMediaIfExists('memberships', $row['payment_proof_path'] ?? null, false);
                        $stats['inserted']++;
                    }
                }
                if (Schema::hasTable('membership_histories')) {
                    foreach ($this->readJson($zip, 'backup/memberships/members.json') as $hRow) {
                        if (! is_array($hRow) || empty($hRow['external_key']) || empty($hRow['customer_email'])) {
                            continue;
                        }
                        if ($this->hasMap('membership_histories', (string) $hRow['external_key'], null)) {
                            continue;
                        }
                        $cId = Customer::withTrashed()->where('email', strtolower(trim((string) $hRow['customer_email'])))->value('id');
                        if (! $cId) {
                            continue;
                        }
                        $appId = ! empty($hRow['application_number'])
                            ? MembershipApplication::query()->where('application_number', $hRow['application_number'])->value('id')
                            : null;
                        $id = DB::table('membership_histories')->insertGetId([
                            'customer_id' => $cId,
                            'membership_application_id' => $appId,
                            'actor_id' => $actor->id,
                            'action' => $hRow['action'] ?? 'updated',
                            'from_status' => $hRow['from_status'] ?? null,
                            'to_status' => $hRow['to_status'] ?? null,
                            'previous_starts_at' => $hRow['previous_starts_at'] ?? null,
                            'previous_ends_at' => $hRow['previous_ends_at'] ?? null,
                            'new_starts_at' => $hRow['new_starts_at'] ?? null,
                            'new_ends_at' => $hRow['new_ends_at'] ?? null,
                            'note' => $hRow['note'] ?? null,
                            'created_at' => $hRow['created_at'] ?: now(),
                            'updated_at' => now(),
                        ]);
                        $this->recordMap($sourceBackupUid, 'memberships', 'membership_histories', (string) $hRow['external_key'], (int) $id, null);
                    }
                }
                if (Schema::hasTable('loyalty_points_entries')) {
                    foreach ($this->readJson($zip, 'backup/memberships/loyalty-history.json') as $lRow) {
                        if (! is_array($lRow) || empty($lRow['external_key']) || empty($lRow['customer_email'])) {
                            continue;
                        }
                        if ($this->hasMap('loyalty_points_entries', (string) $lRow['external_key'], null)) {
                            continue;
                        }
                        $cId = Customer::withTrashed()->where('email', strtolower(trim((string) $lRow['customer_email'])))->value('id');
                        if (! $cId) {
                            continue;
                        }
                        $oId = ! empty($lRow['order_number'])
                            ? Order::query()->where('order_number', $lRow['order_number'])->value('id')
                            : null;
                        $id = DB::table('loyalty_points_entries')->insertGetId([
                            'customer_id' => $cId,
                            'order_id' => $oId,
                            'type' => $lRow['type'] ?? 'adjust',
                            'points' => (int) ($lRow['points'] ?? 0),
                            'balance_after' => (int) ($lRow['balance_after'] ?? 0),
                            'value_cents' => (int) ($lRow['value_cents'] ?? 0),
                            'note' => $lRow['note'] ?? null,
                            'created_by' => $actor->id,
                            'created_at' => $lRow['created_at'] ?: now(),
                            'updated_at' => now(),
                        ]);
                        $this->recordMap($sourceBackupUid, 'memberships', 'loyalty_points_entries', (string) $lRow['external_key'], (int) $id, null);
                    }
                }
                break;

            case 'events':
                $eventIdBySlug = Event::query()->pluck('id', 'slug')->all();
                foreach ($this->readJson($zip, 'backup/events/events.json') as $row) {
                    if (! is_array($row) || empty($row['slug']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $slug = (string) $row['slug'];
                    $bId = $resolveBranch($row['branch_slug'] ?? null);
                    $existing = Event::query()->where('slug', $slug)->first();
                    if ($existing) {
                        if ($policy === self::POLICY_SKIP) {
                            $eventIdBySlug[$slug] = $existing->id;
                            $stats['skipped']++;

                            continue;
                        }
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'title_id' => $row['title_id'] ?? $existing->title_id,
                                'title_en' => $row['title_en'] ?? $existing->title_en,
                                'description_id' => $row['description_id'] ?? $existing->description_id,
                                'description_en' => $row['description_en'] ?? $existing->description_en,
                                'location' => $row['location'] ?? $existing->location,
                                'starts_at' => $row['starts_at'] ?? $existing->starts_at,
                                'ends_at' => $row['ends_at'] ?? $existing->ends_at,
                                'banner_path' => $row['banner_path'] ?? $existing->banner_path,
                                'status' => $row['status'] ?? $existing->status,
                                'is_published' => (bool) ($row['is_published'] ?? $existing->is_published),
                                'is_active' => (bool) ($row['is_active'] ?? $existing->is_active),
                            ]);
                            $restoreMediaIfExists('events', $row['banner_path'] ?? null, true);
                            $eventIdBySlug[$slug] = $existing->id;
                            $stats['updated']++;

                            continue;
                        }
                        $slug = $this->uniqueSlug(Event::class, $slug);
                        $created = Event::create([
                            'branch_id' => $bId,
                            'slug' => $slug,
                            'title_id' => $row['title_id'] ?? $slug,
                            'title_en' => $row['title_en'] ?? null,
                            'description_id' => $row['description_id'] ?? null,
                            'description_en' => $row['description_en'] ?? null,
                            'location' => $row['location'] ?? null,
                            'starts_at' => $row['starts_at'] ?? null,
                            'ends_at' => $row['ends_at'] ?? null,
                            'banner_path' => $row['banner_path'] ?? null,
                            'status' => Event::STATUS_DRAFT,
                            'is_published' => false,
                            'is_active' => true,
                        ]);
                        $restoreMediaIfExists('events', $row['banner_path'] ?? null, false);
                        $eventIdBySlug[(string) $row['slug']] = $created->id;
                        $stats['created_new']++;

                        continue;
                    }
                    $created = Event::create([
                        'branch_id' => $bId,
                        'slug' => $slug,
                        'title_id' => $row['title_id'] ?? $slug,
                        'title_en' => $row['title_en'] ?? null,
                        'description_id' => $row['description_id'] ?? null,
                        'description_en' => $row['description_en'] ?? null,
                        'location' => $row['location'] ?? null,
                        'starts_at' => $row['starts_at'] ?? null,
                        'ends_at' => $row['ends_at'] ?? null,
                        'banner_path' => $row['banner_path'] ?? null,
                        'status' => $row['status'] ?? Event::STATUS_DRAFT,
                        'is_published' => (bool) ($row['is_published'] ?? false),
                        'is_active' => (bool) ($row['is_active'] ?? true),
                    ]);
                    $restoreMediaIfExists('events', $row['banner_path'] ?? null, false);
                    $eventIdBySlug[$slug] = $created->id;
                    $stats['inserted']++;
                }

                foreach ($this->readJson($zip, 'backup/events/event-images.json') as $imgRow) {
                    if (! is_array($imgRow) || empty($imgRow['path'])) {
                        continue;
                    }
                    $eId = $eventIdBySlug[$imgRow['event_slug'] ?? ''] ?? null;
                    if (! $eId) {
                        continue;
                    }
                    if (! EventImage::query()->where('event_id', $eId)->where('path', $imgRow['path'])->exists()) {
                        EventImage::create([
                            'event_id' => $eId,
                            'path' => $imgRow['path'],
                            'alt' => $imgRow['alt'] ?? null,
                            'sort_order' => (int) ($imgRow['sort_order'] ?? 0),
                        ]);
                    }
                    $restoreMediaIfExists('events', $imgRow['path'], $policy === self::POLICY_UPDATE);
                }
                break;

            case 'complaints':
                $compIdByTicket = Complaint::query()->pluck('id', 'ticket_number')->all();
                foreach ($this->readJson($zip, 'backup/complaints/complaints.json') as $row) {
                    if (! is_array($row) || empty($row['ticket_number']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $ticket = (string) $row['ticket_number'];
                    $existing = Complaint::query()->where('ticket_number', $ticket)->first();
                    if ($existing) {
                        $compIdByTicket[$ticket] = $existing->id;
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'status' => $row['status'] ?? $existing->status,
                                'priority' => $row['priority'] ?? $existing->priority,
                                'whatsapp_consultation_notes' => $row['whatsapp_consultation_notes'] ?? $existing->whatsapp_consultation_notes,
                            ]);
                            $stats['updated']++;
                        } else {
                            $stats['skipped']++;
                        }

                        continue;
                    }
                    $cId = ! empty($row['customer_email'])
                        ? Customer::withTrashed()->where('email', strtolower(trim((string) $row['customer_email'])))->value('id')
                        : null;
                    $oId = ! empty($row['order_number'])
                        ? Order::query()->where('order_number', $row['order_number'])->value('id')
                        : null;
                    $created = Complaint::create([
                        'branch_id' => $resolveBranch($row['branch_slug'] ?? null),
                        'ticket_number' => $ticket,
                        'customer_id' => $cId,
                        'order_id' => $oId,
                        'category' => $row['category'] ?? 'other',
                        'subject' => $row['subject'] ?? 'Pengaduan',
                        'message' => $row['message'] ?? '',
                        'whatsapp_consultation_notes' => $row['whatsapp_consultation_notes'] ?? null,
                        'status' => $row['status'] ?? 'open',
                        'priority' => $row['priority'] ?? 'normal',
                        'closed_at' => $row['closed_at'] ?? null,
                    ]);
                    $compIdByTicket[$ticket] = $created->id;
                    $stats['inserted']++;
                }

                foreach ($this->readJson($zip, 'backup/complaints/messages.json') as $mRow) {
                    if (! is_array($mRow) || empty($mRow['ticket_number']) || empty($mRow['external_key'])) {
                        continue;
                    }
                    if ($this->hasMap('complaint_messages', (string) $mRow['external_key'], null)) {
                        continue;
                    }
                    $compId = $compIdByTicket[$mRow['ticket_number']] ?? null;
                    if (! $compId) {
                        continue;
                    }
                    $msg = ComplaintMessage::create([
                        'complaint_id' => $compId,
                        'sender_type' => $mRow['sender_type'] ?? 'admin',
                        'sender_id' => $actor->id,
                        'message' => $mRow['message'] ?? '',
                        'is_internal_note' => (bool) ($mRow['is_internal_note'] ?? false),
                    ]);
                    $this->recordMap($sourceBackupUid, 'complaints', 'complaint_messages', (string) $mRow['external_key'], $msg->id, null);
                }

                foreach ($this->readJson($zip, 'backup/complaints/attachments.json') as $aRow) {
                    if (! is_array($aRow) || empty($aRow['ticket_number']) || empty($aRow['stored_path'])) {
                        continue;
                    }
                    $compId = $compIdByTicket[$aRow['ticket_number']] ?? null;
                    if (! $compId) {
                        continue;
                    }
                    if (! ComplaintAttachment::query()->where('complaint_id', $compId)->where('stored_path', $aRow['stored_path'])->exists()) {
                        ComplaintAttachment::create([
                            'complaint_id' => $compId,
                            'uploaded_by_type' => $aRow['uploaded_by_type'] ?? 'customer',
                            'uploaded_by_id' => $actor->id,
                            'original_filename' => $aRow['original_filename'] ?? 'attachment',
                            'stored_path' => $aRow['stored_path'],
                            'mime_type' => $aRow['mime_type'] ?? 'application/octet-stream',
                            'size' => (int) ($aRow['size'] ?? 0),
                        ]);
                    }
                    $restoreMediaIfExists('complaints', $aRow['stored_path'], $policy === self::POLICY_UPDATE);
                }
                break;

            case 'returns':
                if (Schema::hasTable('return_requests')) {
                    foreach ($this->readJson($zip, 'backup/returns/returns.json') as $row) {
                        if (! is_array($row) || empty($row['request_number']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                            continue;
                        }
                        $existing = ReturnRequest::query()->where('request_number', $row['request_number'])->first();
                        if ($existing) {
                            if ($policy === self::POLICY_UPDATE) {
                                $existing->update(['status' => $row['status'] ?? $existing->status]);
                                $stats['updated']++;
                            } else {
                                $stats['skipped']++;
                            }

                            continue;
                        }
                        $orderId = ! empty($row['order_number']) ? Order::query()->where('order_number', $row['order_number'])->value('id') : null;
                        if (! $orderId) {
                            $stats['skipped']++;

                            continue;
                        }
                        $cId = ! empty($row['customer_email'])
                            ? Customer::withTrashed()->where('email', strtolower(trim((string) $row['customer_email'])))->value('id')
                            : null;
                        ReturnRequest::create([
                            'request_number' => $row['request_number'],
                            'branch_id' => $resolveBranch($row['branch_slug'] ?? null),
                            'customer_id' => $cId,
                            'order_id' => $orderId,
                            'type' => $row['type'] ?? ReturnRequest::TYPE_RETURN,
                            'status' => $row['status'] ?? ReturnRequest::STATUS_REQUESTED,
                            'reason_category' => $row['reason_category'] ?? 'other',
                            'reason_detail' => $row['reason_detail'] ?? '',
                            'packaging_condition' => $row['packaging_condition'] ?? null,
                            'return_instructions' => $row['return_instructions'] ?? null,
                            'return_tracking_number' => $row['return_tracking_number'] ?? null,
                            'rejection_reason' => $row['rejection_reason'] ?? null,
                            'price_difference' => $row['price_difference'] ?? 0,
                        ]);
                        $stats['inserted']++;
                    }
                }
                break;

            case 'website_content':
                foreach ($this->readJson($zip, 'backup/website-content/banners.json') as $row) {
                    if (! is_array($row) || empty($row['title']) || $shouldSkipBranchRow($row['branch_slug'] ?? null)) {
                        continue;
                    }
                    $existing = Banner::query()->where('title', $row['title'])->where('image_path', $row['image_path'] ?? '')->first();
                    if ($existing) {
                        if ($policy === self::POLICY_UPDATE) {
                            $existing->update([
                                'subtitle' => $row['subtitle'] ?? $existing->subtitle,
                                'link_url' => $row['link_url'] ?? $existing->link_url,
                                'is_active' => (bool) ($row['is_active'] ?? $existing->is_active),
                                'sort_order' => (int) ($row['sort_order'] ?? $existing->sort_order),
                            ]);
                            $restoreMediaIfExists('website_content', $row['image_path'] ?? null, true);
                            $stats['updated']++;
                        } else {
                            $stats['skipped']++;
                        }

                        continue;
                    }
                    Banner::create([
                        'branch_id' => $resolveBranch($row['branch_slug'] ?? null),
                        'title' => $row['title'],
                        'subtitle' => $row['subtitle'] ?? null,
                        'image_path' => $row['image_path'] ?? '',
                        'link_url' => $row['link_url'] ?? null,
                        'destination_type' => $row['destination_type'] ?? null,
                        'starts_at' => $row['starts_at'] ?? null,
                        'ends_at' => $row['ends_at'] ?? null,
                        'is_active' => (bool) ($row['is_active'] ?? true),
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                    ]);
                    $restoreMediaIfExists('website_content', $row['image_path'] ?? null, false);
                    $stats['inserted']++;
                }

                $pages = $this->readJson($zip, 'backup/website-content/pages.json');
                if (Schema::hasTable('certificates') && is_array($pages['certificates'] ?? null)) {
                    foreach ($pages['certificates'] as $cRow) {
                        if (! is_array($cRow) || empty($cRow['slug'])) {
                            continue;
                        }
                        $existingC = Certificate::query()->where('slug', $cRow['slug'])->first();
                        if ($existingC) {
                            if ($policy === self::POLICY_UPDATE) {
                                $existingC->update([
                                    'name' => $cRow['name'] ?? $existingC->name,
                                    'issuer' => $cRow['issuer'] ?? $existingC->issuer,
                                    'year' => $cRow['year'] ?? $existingC->year,
                                    'description' => $cRow['description'] ?? $existingC->description,
                                    'is_active' => (bool) ($cRow['is_active'] ?? $existingC->is_active),
                                ]);
                                $stats['updated']++;
                            } else {
                                $stats['skipped']++;
                            }

                            continue;
                        }
                        Certificate::create([
                            'slug' => $cRow['slug'],
                            'name' => $cRow['name'] ?? $cRow['slug'],
                            'issuer' => $cRow['issuer'] ?? '',
                            'year' => $cRow['year'] ?? '',
                            'type' => $cRow['type'] ?? 'Sertifikat',
                            'description' => $cRow['description'] ?? null,
                            'image_path' => $cRow['image_path'] ?? null,
                            'sort_order' => (int) ($cRow['sort_order'] ?? 0),
                            'is_active' => (bool) ($cRow['is_active'] ?? true),
                        ]);
                        if (! empty($cRow['image_path'])) {
                            $restoreMediaIfExists('website_content', $cRow['image_path'], $policy === self::POLICY_UPDATE);
                        }
                        $stats['inserted']++;
                    }
                }

                if ($actor->isSuperAdmin() && Schema::hasTable('store_settings') && is_array($pages['store_settings'] ?? null)) {
                    foreach ($pages['store_settings'] as $sRow) {
                        if (! is_array($sRow) || empty($sRow['key']) || BackupModuleRegistry::isSensitiveSettingKey((string) $sRow['key'])) {
                            continue;
                        }
                        $existingS = StoreSetting::query()->where('key', $sRow['key'])->first();
                        if (! $existingS || $policy === self::POLICY_UPDATE) {
                            StoreSetting::query()->updateOrCreate(
                                ['key' => $sRow['key']],
                                [
                                    'value' => $sRow['value'] ?? null,
                                    'group' => $sRow['group'] ?? 'general',
                                    'description' => $sRow['description'] ?? null,
                                    'updated_by' => $actor->id,
                                ],
                            );
                        }
                    }
                }
                break;
        }

        return $stats;
    }

    private function hasMap(string $table, string $externalKey, ?int $branchId): bool
    {
        return BackupEntityMap::query()
            ->where('table_name', $table)
            ->where('external_key', mb_substr($externalKey, 0, 191))
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->exists();
    }

    private function recordMap(string $sourceBackupUid, string $module, string $table, string $externalKey, int $localId, ?int $branchId): void
    {
        $key = mb_substr($externalKey, 0, 191);
        BackupEntityMap::query()->updateOrCreate(
            [
                'table_name' => $table,
                'external_key' => $key,
                'branch_id' => $branchId,
            ],
            [
                'source_backup_uid' => $sourceBackupUid,
                'module' => $module,
                'local_id' => $localId,
            ],
        );
    }

    private function uniqueSlug(string $modelClass, string $baseSlug): string
    {
        $candidate = $baseSlug.'-imp-'.strtolower(Str::random(4));
        while ($modelClass::query()->where('slug', $candidate)->exists()) {
            $candidate = $baseSlug.'-imp-'.strtolower(Str::random(5));
        }

        return $candidate;
    }

    private function uniqueBranchSlug(string $modelClass, string $baseSlug, ?int $branchId): string
    {
        $candidate = $baseSlug.'-imp-'.strtolower(Str::random(4));
        while ($modelClass::withTrashed()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('slug', $candidate)->exists()) {
            $candidate = $baseSlug.'-imp-'.strtolower(Str::random(5));
        }

        return $candidate;
    }

    private function uniqueBranchSku(string $baseSku, ?int $branchId): string
    {
        $candidate = $baseSku.'-IMP-'.strtoupper(Str::random(4));
        while (ProductVariant::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('sku', $candidate)->exists()) {
            $candidate = $baseSku.'-IMP-'.strtoupper(Str::random(5));
        }

        return $candidate;
    }

    /** @return array<int|string, mixed> */
    private function readJson(ZipArchive $zip, string $entry): array
    {
        $raw = $zip->getFromName($entry);
        if ($raw === false) {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
