<?php

namespace App\Services\Backup;

use App\Models\BackupImportStaging;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Inventory;
use App\Models\MembershipApplication;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Validates uploaded Planet Shoes backup ZIP archives, enforces anti-ZIP-bomb
 * and path-traversal defenses, verifies SHA-256 integrity of every data and
 * media entry, and builds a non-destructive conflict preview before import.
 */
class BackupArchiveValidator
{
    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar',
        'sh', 'bash', 'zsh', 'bat', 'cmd', 'exe', 'dll', 'so', 'js', 'mjs', 'cjs', 'py', 'rb', 'pl', 'htaccess',
    ];

    public function __construct(
        private readonly BackupSummaryService $summary,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Validate an uploaded ZIP file, save it into private staging storage,
     * and persist a BackupImportStaging record with full conflict preview.
     */
    public function stageUploadedArchive(UploadedFile $file, User $actor): BackupImportStaging
    {
        if (! $actor->canManage('import-backups')) {
            abort(403, 'Anda tidak memiliki izin untuk mengunggah arsip backup.');
        }

        $maxUpload = (int) config('backup.max_upload_bytes', 100 * 1024 * 1024);
        $size = (int) ($file->getSize() ?: 0);
        if ($size <= 0 || $size > $maxUpload) {
            throw new RuntimeException('Ukuran file arsip tidak valid atau melebihi batas maksimum.');
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext !== 'zip') {
            throw new RuntimeException('Hanya file arsip berformat ZIP yang diperbolehkan.');
        }

        $realTmp = $file->getRealPath();
        if (! $realTmp || ! is_file($realTmp)) {
            throw new RuntimeException('File unggahan sementara tidak dapat dibaca.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($realTmp);
        if (! in_array($mime, ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'], true)) {
            throw new RuntimeException('Tipe MIME file bukan arsip ZIP yang valid ('.$mime.').');
        }

        $checksum = hash_file('sha256', $realTmp);
        if ($checksum === false) {
            throw new RuntimeException('Gagal menghitung checksum SHA-256 arsip.');
        }

        $validated = $this->validateZipPath($realTmp, $actor);

        $stagingUid = BackupImportStaging::generateUid();
        $stagingDir = trim((string) config('backup.staging_directory', 'backups/staging'), '/');
        $diskName = (string) config('backup.storage_disk', 'local');
        $safeOriginalName = $this->sanitizeFilename($file->getClientOriginalName());
        $storagePath = $stagingDir.'/'.$stagingUid.'.zip';

        $stream = fopen($realTmp, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Gagal membaca arsip untuk staging.');
        }
        $stored = Storage::disk($diskName)->put($storagePath, $stream);
        fclose($stream);

        if (! $stored) {
            throw new RuntimeException('Gagal menyimpan arsip ke ruang staging privat.');
        }

        $branchId = $actor->isSuperAdmin() ? null : $actor->branch_id;

        $staging = BackupImportStaging::create([
            'staging_uid' => $stagingUid,
            'uploaded_by' => $actor->id,
            'branch_id' => $branchId,
            'original_filename' => $safeOriginalName,
            'storage_disk' => $diskName,
            'storage_path' => $storagePath,
            'archive_size' => $size,
            'checksum_sha256' => $checksum,
            'manifest' => $validated['manifest'],
            'metadata' => $validated['metadata'],
            'preview' => $validated['preview'],
            'status' => BackupImportStaging::STATUS_VALIDATED,
            'expires_at' => now()->addHours((int) config('backup.staging_expiration_hours', 24)),
        ]);

        $this->audit->record(
            action: 'backup.upload_validated',
            auditable: $staging,
            actor: $actor,
            branchId: $branchId,
            metadata: [
                'staging_uid' => $stagingUid,
                'filename' => $safeOriginalName,
                'archive_size' => $size,
                'checksum_sha256' => $checksum,
                'modules' => $validated['manifest']['modules'] ?? [],
            ],
        );

        return $staging;
    }

    /**
     * Validate an existing ZIP archive on disk and return manifest, metadata, and preview.
     *
     * @return array{manifest: array<string, mixed>, metadata: array<string, mixed>, preview: array<string, mixed>}
     */
    public function validateZipPath(string $zipFilePath, User $actor): array
    {
        $zip = new ZipArchive;
        $openResult = $zip->open($zipFilePath, ZipArchive::RDONLY);
        if ($openResult !== true) {
            throw new RuntimeException('Arsip ZIP rusak atau tidak dapat dibuka.');
        }

        try {
            $maxFiles = (int) config('backup.max_file_count', 10000);
            $maxTotalBytes = (int) config('backup.max_extracted_bytes', 500 * 1024 * 1024);
            $maxSingleBytes = (int) config('backup.max_single_file_bytes', 25 * 1024 * 1024);
            $maxRatio = (float) config('backup.max_compression_ratio', 100.0);

            if ($zip->numFiles === 0) {
                throw new RuntimeException('Arsip ZIP kosong.');
            }
            if ($zip->numFiles > $maxFiles) {
                throw new RuntimeException('Jumlah file dalam arsip melebihi batas maksimum ('.$maxFiles.').');
            }

            $totalUncompressed = 0;
            $entryNames = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! is_array($stat)) {
                    throw new RuntimeException('Metadata entry arsip tidak dapat dibaca.');
                }

                $name = (string) ($stat['name'] ?? '');
                $this->assertSafeEntryName($name);

                // Detect UNIX symlinks inside ZIP (S_IFLNK = 0120000).
                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                    $mode = ($attr >> 16) & 0170000;
                    if ($mode === 0120000) {
                        throw new RuntimeException('Arsip mengandung symlink yang tidak diizinkan.');
                    }
                }

                $uncompressed = (int) ($stat['size'] ?? 0);
                $compressed = (int) ($stat['comp_size'] ?? 0);

                if ($uncompressed > $maxSingleBytes) {
                    throw new RuntimeException('File di dalam arsip melebihi batas ukuran per file: '.$name);
                }

                $totalUncompressed += $uncompressed;
                if ($totalUncompressed > $maxTotalBytes) {
                    throw new RuntimeException('Total ukuran hasil ekstraksi arsip melebihi batas keamanan (anti ZIP-bomb).');
                }

                // ZIP-bomb ratio check on larger entries (> 1 MB uncompressed).
                if ($uncompressed > 1024 * 1024) {
                    $ratio = $compressed > 0 ? ($uncompressed / $compressed) : ($maxRatio + 1);
                    if ($ratio > $maxRatio) {
                        throw new RuntimeException('Rasio kompresi mencurigakan terdeteksi (potensi ZIP-bomb).');
                    }
                }

                $entryNames[$name] = true;
            }

            if (! isset($entryNames['backup/manifest.json'])) {
                throw new RuntimeException('File backup/manifest.json tidak ditemukan dalam arsip.');
            }

            $manifestRaw = $zip->getFromName('backup/manifest.json');
            if ($manifestRaw === false) {
                throw new RuntimeException('File backup/manifest.json tidak dapat dibaca.');
            }

            $manifest = json_decode($manifestRaw, true);
            if (! is_array($manifest)) {
                throw new RuntimeException('Format backup/manifest.json tidak valid.');
            }

            $expectedApp = (string) config('backup.app_source', 'planet-shoes');
            if (($manifest['app_source'] ?? '') !== $expectedApp) {
                throw new RuntimeException('Arsip ini bukan backup resmi Planet Shoes.');
            }

            $compatibleVersions = config('backup.compatible_versions', ['1.0']);
            $version = (string) ($manifest['format_version'] ?? '');
            if (! in_array($version, $compatibleVersions, true)) {
                throw new RuntimeException('Versi format arsip ('.$version.') tidak kompatibel dengan sistem saat ini.');
            }

            // Verify SHA-256 checksum of every JSON data file listed in manifest.
            $fileChecksums = $manifest['file_checksums'] ?? [];
            if (! is_array($fileChecksums) || $fileChecksums === []) {
                throw new RuntimeException('Manifest tidak memuat daftar checksum file data.');
            }

            foreach ($fileChecksums as $path => $expectedSha) {
                $path = (string) $path;
                $this->assertSafeEntryName($path);
                if (! isset($entryNames[$path])) {
                    throw new RuntimeException('File data yang tercatat di manifest hilang: '.$path);
                }
                $contents = $zip->getFromName($path);
                if ($contents === false) {
                    throw new RuntimeException('Gagal membaca file arsip: '.$path);
                }
                if (! is_string($expectedSha) || ! hash_equals(strtolower($expectedSha), hash('sha256', $contents))) {
                    throw new RuntimeException('Checksum file tidak valid (kemungkinan arsip corrupt/diubah): '.$path);
                }
            }

            // Verify SHA-256 checksum of every media file listed in manifest.
            $mediaFiles = $manifest['media_files'] ?? [];
            if (is_array($mediaFiles)) {
                foreach ($mediaFiles as $m) {
                    if (! is_array($m)) {
                        continue;
                    }
                    $zipPath = (string) ($m['zip_path'] ?? '');
                    $expectedSha = (string) ($m['sha256'] ?? '');
                    $this->assertSafeEntryName($zipPath);
                    if (! str_starts_with($zipPath, 'backup/media/')) {
                        throw new RuntimeException('Lokasi media di luar folder backup/media/ ditolak.');
                    }
                    if (! isset($entryNames[$zipPath])) {
                        throw new RuntimeException('File media yang tercatat di manifest hilang: '.$zipPath);
                    }
                    $bytes = $zip->getFromName($zipPath);
                    if ($bytes === false || ($expectedSha !== '' && ! hash_equals(strtolower($expectedSha), hash('sha256', $bytes)))) {
                        throw new RuntimeException('Checksum file media tidak valid: '.$zipPath);
                    }
                }
            }

            $metadata = [];
            if (isset($entryNames['backup/metadata.json'])) {
                $metaRaw = $zip->getFromName('backup/metadata.json');
                $decodedMeta = is_string($metaRaw) ? json_decode($metaRaw, true) : null;
                if (is_array($decodedMeta)) {
                    $metadata = $decodedMeta;
                }
            }

            $preview = $this->buildImportPreview($zip, $manifest, $actor);

            return [
                'manifest' => $manifest,
                'metadata' => $metadata,
                'preview' => $preview,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Build conflict & dependency preview without mutating the database.
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    private function buildImportPreview(ZipArchive $zip, array $manifest, User $actor): array
    {
        $archiveModules = is_array($manifest['modules'] ?? null) ? $manifest['modules'] : [];
        $allowedModules = BackupModuleRegistry::allowedForUser($actor);
        $mediaFiles = is_array($manifest['media_files'] ?? null) ? $manifest['media_files'] : [];
        $effectiveBranchId = $this->summary->effectiveBranchId($actor);

        $branchSlug = $manifest['branch_slug'] ?? null;
        $branchWarning = null;

        if (! $actor->isSuperAdmin()) {
            $actorBranchSlug = $actor->branch?->slug;
            if ($branchSlug === null) {
                $branchWarning = 'Arsip ini mencakup semua cabang. Hanya data milik cabang '.$actor->branch?->name.' yang dapat diimpor.';
            } elseif ($actorBranchSlug && $branchSlug !== $actorBranchSlug) {
                throw new RuntimeException('Akses ditolak: arsip ini berasal dari cabang lain ('.$branchSlug.').');
            }
        }

        $mediaCountByModule = [];
        $publicMediaTotal = 0;
        $privateMediaTotal = 0;
        foreach ($mediaFiles as $m) {
            if (! is_array($m)) {
                continue;
            }
            $mod = (string) ($m['module'] ?? '');
            $mediaCountByModule[$mod] = ($mediaCountByModule[$mod] ?? 0) + 1;
            if (($m['visibility'] ?? 'public') === 'private') {
                $privateMediaTotal++;
            } else {
                $publicMediaTotal++;
            }
        }

        $modulesPreview = [];
        $totalRecords = 0;
        $totalNew = 0;
        $totalConflicts = 0;

        foreach (BackupModuleRegistry::orderModules($archiveModules) as $moduleKey) {
            $meta = BackupModuleRegistry::get($moduleKey);
            if (! $meta) {
                continue;
            }
            $canImport = isset($allowedModules[$moduleKey]) && $this->summary->canExportModule($actor, $moduleKey, $effectiveBranchId);
            $analysis = $this->analyzeModuleConflicts($zip, $moduleKey, $effectiveBranchId);

            $modulesPreview[$moduleKey] = [
                'key' => $moduleKey,
                'label' => $meta['label'],
                'unit' => $meta['unit'],
                'can_import' => $canImport,
                'required_dependencies' => $meta['required_dependencies'],
                'optional_dependencies' => $meta['optional_dependencies'],
                'total' => $analysis['total'],
                'new_count' => $analysis['new'],
                'conflict_count' => $analysis['conflicts'],
                'conflict_samples' => $analysis['samples'],
                'conflict_note' => $analysis['note'],
                'media_count' => $mediaCountByModule[$moduleKey] ?? 0,
            ];

            $totalRecords += $analysis['total'];
            $totalNew += $analysis['new'];
            $totalConflicts += $analysis['conflicts'];
        }

        return [
            'backup_id' => $manifest['backup_id'] ?? null,
            'format_version' => $manifest['format_version'] ?? '1.0',
            'created_at' => $manifest['created_at'] ?? null,
            'scope_label' => $manifest['scope_label'] ?? 'Semua Cabang',
            'branch_slug' => $branchSlug,
            'branch_warning' => $branchWarning,
            'total_records' => $totalRecords,
            'total_new' => $totalNew,
            'total_conflicts' => $totalConflicts,
            'total_media' => count($mediaFiles),
            'public_media' => $publicMediaTotal,
            'private_media' => $privateMediaTotal,
            'modules' => $modulesPreview,
        ];
    }

    /**
     * @return array{total: int, new: int, conflicts: int, samples: list<string>, note: string|null}
     */
    private function analyzeModuleConflicts(ZipArchive $zip, string $module, ?int $branchId): array
    {
        $rows = match ($module) {
            'categories' => $this->readJson($zip, 'backup/categories/categories.json'),
            'brands' => $this->readJson($zip, 'backup/brands/brands.json'),
            'products' => $this->readJson($zip, 'backup/products/products.json'),
            'stock' => $this->readJson($zip, 'backup/stock/inventories.json'),
            'customers' => $this->readJson($zip, 'backup/customers/customers.json'),
            'orders' => $this->readJson($zip, 'backup/orders/orders.json'),
            'payments' => $this->readJson($zip, 'backup/payments/payments.json'),
            'shipments' => $this->readJson($zip, 'backup/shipments/shipments.json'),
            'instant_delivery' => $this->readJson($zip, 'backup/instant-delivery/shipments.json'),
            'shipment_history' => $this->readJson($zip, 'backup/shipments/shipment-history.json'),
            'memberships' => $this->readJson($zip, 'backup/memberships/applications.json'),
            'events' => $this->readJson($zip, 'backup/events/events.json'),
            'complaints' => $this->readJson($zip, 'backup/complaints/complaints.json'),
            'returns' => $this->readJson($zip, 'backup/returns/returns.json'),
            'promotions' => $this->readJson($zip, 'backup/promotions/promotions.json'),
            'website_content' => $this->readJson($zip, 'backup/website-content/banners.json'),
            default => [],
        };

        $branchMap = Branch::query()->pluck('id', 'slug')->all();
        $conflicts = 0;
        $samples = [];
        $note = null;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rowBranchId = isset($row['branch_slug']) && isset($branchMap[$row['branch_slug']])
                ? (int) $branchMap[$row['branch_slug']]
                : $branchId;

            $exists = false;
            $label = '';

            switch ($module) {
                case 'categories':
                    $slug = (string) ($row['slug'] ?? '');
                    $exists = $slug !== '' && Category::query()->where('slug', $slug)->exists();
                    $label = $slug;
                    break;
                case 'brands':
                    $slug = (string) ($row['slug'] ?? '');
                    $exists = $slug !== '' && Brand::query()->where('slug', $slug)->exists();
                    $label = $slug;
                    break;
                case 'products':
                    $slug = (string) ($row['slug'] ?? '');
                    $exists = $slug !== '' && Product::withTrashed()
                        ->when($rowBranchId, fn ($q) => $q->where('branch_id', $rowBranchId))
                        ->where('slug', $slug)
                        ->exists();
                    $label = $slug;
                    break;
                case 'stock':
                    $sku = (string) ($row['variant_sku'] ?? '');
                    $variantId = $sku !== '' ? ProductVariant::query()
                        ->when($rowBranchId, fn ($q) => $q->where('branch_id', $rowBranchId))
                        ->where('sku', $sku)->value('id') : null;
                    $exists = $variantId !== null && Inventory::query()
                        ->where('product_variant_id', $variantId)
                        ->when($rowBranchId, fn ($q) => $q->where('branch_id', $rowBranchId))
                        ->exists();
                    $label = $sku;
                    break;
                case 'customers':
                    $email = strtolower(trim((string) ($row['email'] ?? '')));
                    $exists = $email !== '' && Customer::withTrashed()->where('email', $email)->exists();
                    $label = $email;
                    break;
                case 'orders':
                    $orderNumber = (string) ($row['order_number'] ?? '');
                    $exists = $orderNumber !== '' && Order::query()->where('order_number', $orderNumber)->exists();
                    $label = $orderNumber;
                    break;
                case 'payments':
                    $ref = (string) ($row['provider_reference'] ?? '');
                    $exists = $ref !== '' && Payment::query()->where('provider_reference', $ref)->exists();
                    $label = $ref;
                    break;
                case 'shipments':
                case 'instant_delivery':
                    $orderNumber = (string) ($row['order_number'] ?? '');
                    $provider = (string) ($row['provider'] ?? '');
                    $orderId = $orderNumber !== '' ? Order::query()->where('order_number', $orderNumber)->value('id') : null;
                    $exists = $orderId !== null && Shipment::query()->where('order_id', $orderId)->where('provider', $provider)->exists();
                    $label = $orderNumber.' ('.$provider.')';
                    break;
                case 'memberships':
                    $num = (string) ($row['application_number'] ?? '');
                    $exists = $num !== '' && Schema::hasTable('membership_applications') && MembershipApplication::query()->where('application_number', $num)->exists();
                    $label = $num;
                    break;
                case 'events':
                    $slug = (string) ($row['slug'] ?? '');
                    $exists = $slug !== '' && Event::query()->where('slug', $slug)->exists();
                    $label = $slug;
                    break;
                case 'complaints':
                    $ticket = (string) ($row['ticket_number'] ?? '');
                    $exists = $ticket !== '' && Complaint::query()->where('ticket_number', $ticket)->exists();
                    $label = $ticket;
                    break;
                case 'returns':
                    $num = (string) ($row['request_number'] ?? '');
                    $exists = $num !== '' && Schema::hasTable('return_requests') && ReturnRequest::query()->where('request_number', $num)->exists();
                    $label = $num;
                    break;
                case 'promotions':
                    $code = (string) ($row['code'] ?? '');
                    $exists = $code !== '' && Promotion::query()
                        ->when($rowBranchId, fn ($q) => $q->where('branch_id', $rowBranchId))
                        ->where('code', $code)
                        ->exists();
                    $label = $code;
                    break;
                case 'website_content':
                    $title = (string) ($row['title'] ?? '');
                    $img = (string) ($row['image_path'] ?? '');
                    $exists = $title !== '' && Banner::query()->where('title', $title)->where('image_path', $img)->exists();
                    $label = $title;
                    break;
            }

            if ($exists) {
                $conflicts++;
                if (count($samples) < 5 && $label !== '') {
                    $samples[] = $label;
                }
            }
        }

        if ($module === 'customers' && $conflicts > 0) {
            $note = "Konflik email: {$conflicts} pelanggan sudah ada di database.";
        } elseif ($module === 'stock') {
            $note = 'Stock movement menggunakan deduplikasi checksum agar mutasi tidak tergandakan.';
        } elseif ($module === 'payments') {
            $note = 'Gateway DOIT.id tidak diaktifkan otomatis dan status pembayaran tidak diubah sepihak.';
        } elseif ($module === 'website_content') {
            $pages = $this->readJson($zip, 'backup/website-content/pages.json');
            $certCount = is_array($pages['certificates'] ?? null) ? count($pages['certificates']) : 0;
            if ($certCount > 0 && Schema::hasTable('certificates')) {
                $certConflicts = Certificate::query()->whereIn('slug', array_column($pages['certificates'], 'slug'))->count();
                $note = "Termasuk {$certCount} sertifikat ({$certConflicts} sudah ada).";
            }
        }

        $total = count($rows);

        return [
            'total' => $total,
            'new' => max(0, $total - $conflicts),
            'conflicts' => $conflicts,
            'samples' => $samples,
            'note' => $note,
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function readJson(ZipArchive $zip, string $entry): array
    {
        $raw = $zip->getFromName($entry);
        if ($raw === false) {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function assertSafeEntryName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0")) {
            throw new RuntimeException('Nama entry arsip tidak valid.');
        }

        if (str_starts_with($name, '/') || str_contains($name, '\\') || preg_match('#^[a-zA-Z]:#', $name)) {
            throw new RuntimeException('Path absolut atau backslash dalam arsip ditolak: '.$name);
        }

        if (str_contains($name, '..')) {
            throw new RuntimeException('Path traversal dalam arsip ditolak: '.$name);
        }

        // Ignore directory placeholders
        if (str_ends_with($name, '/')) {
            return;
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext !== '' && in_array($ext, self::BLOCKED_EXTENSIONS, true)) {
            throw new RuntimeException('Ekstensi file berbahaya dalam arsip ditolak: '.$name);
        }
    }

    private function sanitizeFilename(?string $raw): string
    {
        $base = basename(str_replace('\\', '/', (string) $raw));
        $clean = preg_replace('/[^a-zA-Z0-9._-]/', '-', $base) ?: 'backup.zip';

        return mb_substr($clean, 0, 180);
    }
}
