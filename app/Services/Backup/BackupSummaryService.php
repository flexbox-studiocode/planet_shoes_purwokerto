<?php

namespace App\Services\Backup;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Backup;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\Inventory;
use App\Models\MembershipApplication;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentProof;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\ShipmentTrackingHistory;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Shipping\InstantDeliveryProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Computes real database counts, detailed breakdowns, and safe archive size
 * estimates strictly respecting the actor's role permissions and branch scope.
 */
class BackupSummaryService
{
    public function __construct(private readonly BackupMediaService $media) {}

    /**
     * Resolve effective branch scope for an actor and requested branch filter.
     * Branch admins are strictly locked to their assigned branch.
     */
    public function effectiveBranchId(User $user, ?int $requestedBranchId = null): ?int
    {
        if (! $user->isSuperAdmin()) {
            return $user->branch_id !== null ? (int) $user->branch_id : 0;
        }

        if ($requestedBranchId !== null && $requestedBranchId > 0) {
            return Branch::query()->whereKey($requestedBranchId)->exists()
                ? $requestedBranchId
                : null;
        }

        return null;
    }

    /**
     * Module overview cards with live database counts for the Export UI.
     *
     * @return list<array<string, mixed>>
     */
    public function moduleCounts(User $user, ?int $branchId = null): array
    {
        $effectiveBranchId = $this->effectiveBranchId($user, $branchId);
        $allowed = BackupModuleRegistry::allowedForUser($user);
        $results = [];

        $cacheKey = 'backup:module-counts:v2:'.($effectiveBranchId ?? 'all').':'.$user->id;
        $results = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($allowed, $effectiveBranchId, $user) {
            $cached = [];
            foreach ($allowed as $key => $meta) {
                $cached[] = array_merge($meta, [
                    'count' => $this->countForModule($key, $effectiveBranchId, []),
                    'can_export' => $this->canExportModule($user, $key, $effectiveBranchId),
                ]);
            }

            return $cached;
        });

        return $results;
    }

    public function canExportModule(User $user, string $module, ?int $effectiveBranchId): bool
    {
        $meta = BackupModuleRegistry::get($module);
        if (! $meta) {
            return false;
        }

        if ($meta['super_admin_only'] && ! $user->isSuperAdmin()) {
            return false;
        }

        if (! $user->canManage($meta['ability'])) {
            return false;
        }

        // Instant Planet Shoes is strictly Purwokerto-only.
        if ($module === 'instant_delivery' && $user->isPurbalinggaAdmin()) {
            return false;
        }

        if ($module === 'instant_delivery' && $effectiveBranchId !== null && ! $user->isSuperAdmin()) {
            $branch = Branch::query()->find($effectiveBranchId);
            if ($branch && $branch->slug !== Branch::PURWOKERTO) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build a complete pre-export summary with exact breakdown details and
     * estimated ZIP archive size.
     *
     * @param  list<string>  $selectedModules
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function exportPreview(User $user, array $selectedModules, array $filters = [], string $dependencyMode = 'include'): array
    {
        $allowed = BackupModuleRegistry::allowedForUser($user);
        $effectiveBranchId = $this->effectiveBranchId(
            $user,
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
        );

        $filteredModules = array_values(array_filter(
            $selectedModules,
            fn (string $key): bool => $this->canExportModule($user, $key, $effectiveBranchId),
        ));

        $depResolution = BackupModuleRegistry::resolveDependencies($filteredModules, $dependencyMode, $allowed);

        $totalRecords = 0;
        $totalFiles = 0;
        $estimatedJsonBytes = 0;
        $estimatedMediaBytes = 0;
        $modulesBreakdown = [];

        foreach ($depResolution['modules'] as $moduleKey) {
            $detail = $this->detailedBreakdown($moduleKey, $effectiveBranchId, $filters);
            $modulesBreakdown[$moduleKey] = $detail;
            $totalRecords += (int) $detail['primary_count'];
            $totalFiles += (int) $detail['media_count'];
            $estimatedJsonBytes += (int) $detail['estimated_json_bytes'];
            $estimatedMediaBytes += (int) $detail['media_bytes'];
        }

        $branchName = $effectiveBranchId
            ? (Branch::query()->whereKey($effectiveBranchId)->value('name') ?? 'Cabang Terbatas')
            : 'Semua Cabang';

        // JSON typically compresses ~3.5x; media files (jpg/webp/png) barely compress.
        $estimatedArchiveBytes = (int) round(($estimatedJsonBytes / 3.5) + $estimatedMediaBytes + 4096);

        return [
            'branch_id' => $effectiveBranchId,
            'scope_label' => $branchName,
            'dependency_mode' => $dependencyMode,
            'requested_modules' => $filteredModules,
            'resolved_modules' => $depResolution['modules'],
            'added_dependencies' => $depResolution['added'],
            'missing_dependencies' => $depResolution['missing'],
            'total_records' => $totalRecords,
            'total_files' => $totalFiles,
            'estimated_json_bytes' => $estimatedJsonBytes,
            'estimated_media_bytes' => $estimatedMediaBytes,
            'estimated_archive_bytes' => $estimatedArchiveBytes,
            'estimated_archive_human' => Backup::formatBytes($estimatedArchiveBytes),
            'modules' => $modulesBreakdown,
            'can_proceed' => ! ($dependencyMode === 'strict' && $depResolution['missing'] !== []) && $depResolution['modules'] !== [],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function countForModule(string $module, ?int $branchId, array $filters): int
    {
        return match ($module) {
            'products' => $this->productQuery($branchId, $filters)->count(),
            'categories' => $this->categoryQuery($filters)->count(),
            'brands' => $this->brandQuery($filters)->count(),
            'stock' => $this->inventoryQuery($branchId, $filters)->count(),
            'orders' => $this->orderQuery($branchId, $filters)->count(),
            'payments' => $this->paymentQuery($branchId, $filters)->count(),
            'customers' => $this->customerQuery($branchId, $filters)->count(),
            'shipments' => $this->regularShipmentQuery($branchId, $filters)->count(),
            'instant_delivery' => $this->instantShipmentQuery($branchId, $filters)->count(),
            'shipment_history' => $this->shipmentHistoryQuery($branchId, $filters)->count(),
            'memberships' => Schema::hasTable('membership_applications') ? $this->membershipApplicationQuery($filters)->count() : 0,
            'events' => $this->eventQuery($branchId, $filters)->count(),
            'complaints' => $this->complaintQuery($branchId, $filters)->count(),
            'returns' => Schema::hasTable('return_requests') ? $this->returnRequestQuery($branchId, $filters)->count() : 0,
            'promotions' => $this->promotionQuery($branchId, $filters)->count(),
            'website_content' => $this->bannerQuery($branchId, $filters)->count()
                + (Schema::hasTable('certificates') ? Certificate::query()->count() : 0),
            default => 0,
        };
    }

    /**
     * Detailed breakdown shown before export confirmation (Fase 7).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function detailedBreakdown(string $module, ?int $branchId, array $filters): array
    {
        $meta = BackupModuleRegistry::get($module) ?? ['label' => $module, 'unit' => 'item'];
        $stats = [];
        $mediaCount = 0;
        $mediaBytes = 0;
        $primaryCount = 0;
        $avgRowBytes = 650;

        switch ($module) {
            case 'products':
                $pq = $this->productQuery($branchId, $filters);
                $ids = (clone $pq)->pluck('id');
                $primaryCount = $ids->count();
                $active = (clone $pq)->where('status', ProductStatus::Active)->count();
                $inactive = $primaryCount - $active;
                $variantCount = ProductVariant::query()->whereIn('product_id', $ids)->count();
                $images = ProductImage::query()->whereIn('product_id', $ids)->get(['path']);
                [$mediaCount, $mediaBytes] = $this->sumMedia('public', $images->pluck('path')->all());
                $stats = [
                    'Total produk' => $primaryCount,
                    'Produk aktif' => $active,
                    'Produk nonaktif/draft' => $inactive,
                    'Total varian' => $variantCount,
                    'Total gambar' => $images->count(),
                    'File media ditemukan' => $mediaCount,
                ];
                $avgRowBytes = 900 + ($variantCount > 0 && $primaryCount > 0 ? (int) (($variantCount / $primaryCount) * 420) : 0);
                break;

            case 'categories':
                $q = $this->categoryQuery($filters);
                $rows = (clone $q)->get(['id', 'is_active', 'image_path']);
                $primaryCount = $rows->count();
                [$mediaCount, $mediaBytes] = $this->sumMedia('public', $rows->pluck('image_path')->filter()->all());
                $stats = [
                    'Total kategori' => $primaryCount,
                    'Kategori aktif' => $rows->where('is_active', true)->count(),
                    'Kategori nonaktif' => $rows->where('is_active', false)->count(),
                    'File gambar ditemukan' => $mediaCount,
                ];
                break;

            case 'brands':
                $q = $this->brandQuery($filters);
                $rows = (clone $q)->get(['id', 'is_active', 'logo_path']);
                $primaryCount = $rows->count();
                [$mediaCount, $mediaBytes] = $this->sumMedia('public', $rows->pluck('logo_path')->filter()->all());
                $stats = [
                    'Total brand' => $primaryCount,
                    'Brand aktif' => $rows->where('is_active', true)->count(),
                    'Brand nonaktif' => $rows->where('is_active', false)->count(),
                    'File logo ditemukan' => $mediaCount,
                ];
                break;

            case 'stock':
                $iq = $this->inventoryQuery($branchId, $filters);
                $primaryCount = (clone $iq)->count();
                $totalUnits = (int) (clone $iq)->sum('quantity_on_hand');
                $totalReserved = (int) (clone $iq)->sum('quantity_reserved');
                $stats = [
                    'Total varian stok' => $primaryCount,
                    'Total stok fisik' => $totalUnits,
                    'Stok tereservasi' => $totalReserved,
                    'Stok tersedia' => max(0, $totalUnits - $totalReserved),
                ];
                $branches = Branch::query()->ordered()->when($branchId, fn ($q) => $q->whereKey($branchId))->get();
                foreach ($branches as $b) {
                    $bCount = (clone $iq)->where('branch_id', $b->id)->count();
                    $stats['Cabang '.$b->name] = $bCount.' varian';
                }
                break;

            case 'orders':
                $oq = $this->orderQuery($branchId, $filters);
                $primaryCount = (clone $oq)->count();
                $byStatus = (clone $oq)
                    ->select('order_status', DB::raw('count(*) as total'))
                    ->groupBy('order_status')
                    ->pluck('total', 'order_status')
                    ->all();
                $stats = [
                    'Total pesanan' => $primaryCount,
                    'Menunggu pembayaran' => (int) ($byStatus[OrderStatus::PendingPayment->value] ?? 0),
                    'Menunggu verifikasi' => (int) ($byStatus[OrderStatus::PaymentUnderReview->value] ?? 0),
                    'Diproses' => (int) ($byStatus[OrderStatus::Processing->value] ?? 0) + (int) ($byStatus[OrderStatus::Paid->value] ?? 0),
                    'Siap dikirim' => (int) ($byStatus[OrderStatus::ReadyToShip->value] ?? 0),
                    'Dikirim' => (int) ($byStatus[OrderStatus::Shipped->value] ?? 0),
                    'Selesai' => (int) ($byStatus[OrderStatus::Completed->value] ?? 0),
                    'Dibatalkan/Kedaluwarsa' => (int) ($byStatus[OrderStatus::Cancelled->value] ?? 0) + (int) ($byStatus[OrderStatus::Expired->value] ?? 0),
                ];
                $avgRowBytes = 1400;
                break;

            case 'payments':
                $payQ = $this->paymentQuery($branchId, $filters);
                $primaryCount = (clone $payQ)->count();
                $paymentIds = (clone $payQ)->pluck('id');
                $byStatus = (clone $payQ)
                    ->select('status', DB::raw('count(*) as total'))
                    ->groupBy('status')
                    ->pluck('total', 'status')
                    ->all();
                $byMethod = (clone $payQ)
                    ->select('method', DB::raw('count(*) as total'))
                    ->groupBy('method')
                    ->pluck('total', 'method')
                    ->all();
                $proofPaths = [];
                if (Schema::hasTable('payment_proofs')) {
                    $proofPaths = PaymentProof::query()->whereIn('payment_id', $paymentIds)->pluck('storage_path')->filter()->all();
                }
                $legacyProofs = (clone $payQ)->whereNotNull('proof_path')->pluck('proof_path')->filter()->all();
                [$mediaCount, $mediaBytes] = $this->sumMedia('local', array_unique(array_merge($proofPaths, $legacyProofs)));

                $stats = [
                    'Total pembayaran' => $primaryCount,
                    'Menunggu pembayaran' => (int) ($byStatus[PaymentStatus::Pending->value] ?? 0),
                    'Menunggu verifikasi' => (int) ($byStatus[PaymentStatus::UnderReview->value] ?? 0),
                    'Lunas' => (int) ($byStatus[PaymentStatus::Paid->value] ?? 0),
                    'Ditolak' => (int) ($byStatus[PaymentStatus::Rejected->value] ?? 0),
                    'Kedaluwarsa' => (int) ($byStatus[PaymentStatus::Expired->value] ?? 0),
                    'Bukti pembayaran privat' => $mediaCount,
                ];
                foreach (['manual_qris' => 'QRIS', 'manual_bca' => 'BCA', 'manual_bni' => 'BNI', 'manual_bri_1' => 'BRI 1', 'manual_bri_2' => 'BRI 2'] as $code => $label) {
                    if (isset($byMethod[$code])) {
                        $stats['Metode '.$label] = (int) $byMethod[$code];
                    }
                }
                $avgRowBytes = 900;
                break;

            case 'customers':
                $cq = $this->customerQuery($branchId, $filters);
                $ids = (clone $cq)->pluck('id');
                $primaryCount = $ids->count();
                $active = (clone $cq)->where('is_active', true)->count();
                $verified = (clone $cq)->whereNotNull('email_verified_at')->count();
                $addressCount = DB::table('customer_addresses')->whereIn('customer_id', $ids)->count();
                $stats = [
                    'Total pelanggan' => $primaryCount,
                    'Aktif' => $active,
                    'Email terverifikasi' => $verified,
                    'Total alamat' => $addressCount,
                ];
                break;

            case 'shipments':
                $sq = $this->regularShipmentQuery($branchId, $filters);
                $primaryCount = (clone $sq)->count();
                $stats = [
                    'Total pengiriman reguler' => $primaryCount,
                    'Terkirim' => (clone $sq)->where('shipping_status', 'delivered')->count(),
                    'Gagal/Retur' => (clone $sq)->where(fn ($q) => $q->where('creation_status', Shipment::CREATION_FAILED)->orWhereIn('shipping_status', ['failed', 'rejected', 'returned']))->count(),
                ];
                $avgRowBytes = 1200;
                break;

            case 'instant_delivery':
                $iq = $this->instantShipmentQuery($branchId, $filters);
                $primaryCount = (clone $iq)->count();
                $proofs = (clone $iq)->whereNotNull('handover_proof_path')->pluck('handover_proof_path')->filter()->all();
                [$mediaCount, $mediaBytes] = $this->sumMedia('local', $proofs);
                $stats = [
                    'Total pengantaran Instant' => $primaryCount,
                    'Terkirim' => (clone $iq)->where('shipping_status', Shipment::INSTANT_DELIVERED)->count(),
                    'Bukti serah terima' => $mediaCount,
                ];
                $avgRowBytes = 1000;
                break;

            case 'shipment_history':
                $primaryCount = $this->shipmentHistoryQuery($branchId, $filters)->count();
                $apiLogs = Schema::hasTable('shipment_api_logs')
                    ? DB::table('shipment_api_logs')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->count()
                    : 0;
                $webhooks = Schema::hasTable('shipping_webhook_events')
                    ? DB::table('shipping_webhook_events')->count()
                    : 0;
                $stats = [
                    'Histori tracking' => $primaryCount,
                    'Log API pengiriman' => $apiLogs,
                    'Webhook event' => $webhooks,
                ];
                break;

            case 'memberships':
                $apps = Schema::hasTable('membership_applications') ? $this->membershipApplicationQuery($filters) : null;
                $primaryCount = $apps ? (clone $apps)->count() : 0;
                $proofs = $apps ? (clone $apps)->whereNotNull('payment_proof_path')->pluck('payment_proof_path')->filter()->all() : [];
                [$mediaCount, $mediaBytes] = $this->sumMedia('local', $proofs);
                $stats = [
                    'Pengajuan membership' => $primaryCount,
                    'Disetujui' => $apps ? (clone $apps)->where('status', MembershipApplication::STATUS_APPROVED)->count() : 0,
                    'Menunggu' => $apps ? (clone $apps)->where('status', MembershipApplication::STATUS_PENDING)->count() : 0,
                    'Bukti bayar privat' => $mediaCount,
                    'Histori loyalitas' => Schema::hasTable('loyalty_points_entries') ? DB::table('loyalty_points_entries')->count() : 0,
                ];
                break;

            case 'events':
                $eq = $this->eventQuery($branchId, $filters);
                $rows = (clone $eq)->get(['id', 'status', 'banner_path']);
                $primaryCount = $rows->count();
                $eventImages = EventImage::query()->whereIn('event_id', $rows->pluck('id'))->pluck('path')->filter()->all();
                $allPaths = array_unique(array_merge($rows->pluck('banner_path')->filter()->all(), $eventImages));
                [$mediaCount, $mediaBytes] = $this->sumMedia('public', $allPaths);
                $stats = [
                    'Total event' => $primaryCount,
                    'Terbit' => $rows->where('status', Event::STATUS_PUBLISHED)->count(),
                    'Draft/Arsip' => $rows->where('status', '!=', Event::STATUS_PUBLISHED)->count(),
                    'File gambar ditemukan' => $mediaCount,
                ];
                break;

            case 'complaints':
                $cq = $this->complaintQuery($branchId, $filters);
                $ids = (clone $cq)->pluck('id');
                $primaryCount = $ids->count();
                $attachments = ComplaintAttachment::query()->whereIn('complaint_id', $ids)->pluck('stored_path')->filter()->all();
                [$mediaCount, $mediaBytes] = $this->sumMedia('local', $attachments);
                $stats = [
                    'Total tiket pengaduan' => $primaryCount,
                    'Terbuka/Diproses' => (clone $cq)->whereIn('status', ['open', 'in_progress', 'waiting_customer'])->count(),
                    'Selesai/Ditutup' => (clone $cq)->whereIn('status', ['resolved', 'closed'])->count(),
                    'Lampiran privat' => $mediaCount,
                ];
                break;

            case 'returns':
                if (Schema::hasTable('return_requests')) {
                    $rq = $this->returnRequestQuery($branchId, $filters);
                    $primaryCount = (clone $rq)->count();
                    $stats = [
                        'Total pengajuan retur/tukar' => $primaryCount,
                        'Retur' => (clone $rq)->where('type', ReturnRequest::TYPE_RETURN)->count(),
                        'Penukaran' => (clone $rq)->where('type', ReturnRequest::TYPE_EXCHANGE)->count(),
                        'Kebijakan retur' => Schema::hasTable('return_policies') ? DB::table('return_policies')->count() : 0,
                    ];
                }
                break;

            case 'promotions':
                $prQ = $this->promotionQuery($branchId, $filters);
                $primaryCount = (clone $prQ)->count();
                $stats = [
                    'Total promo/voucher' => $primaryCount,
                    'Aktif' => (clone $prQ)->where('is_active', true)->count(),
                    'Nonaktif' => (clone $prQ)->where('is_active', false)->count(),
                ];
                break;

            case 'website_content':
                $banners = $this->bannerQuery($branchId, $filters)->get(['image_path']);
                $certs = Schema::hasTable('certificates') ? Certificate::query()->get(['image_path']) : collect();
                $reviewsCount = Review::query()
                    ->when($branchId !== null, function ($q) use ($branchId) {
                        $q->whereHas('product', fn ($pq) => $pq->where('branch_id', $branchId));
                    })
                    ->count();
                $settingsCount = Schema::hasTable('store_settings')
                    ? StoreSetting::query()->get(['key'])->filter(fn ($s) => ! BackupModuleRegistry::isSensitiveSettingKey($s->key))->count()
                    : 0;
                $primaryCount = $banners->count() + $certs->count();
                $mediaPaths = array_unique(array_merge(
                    $banners->pluck('image_path')->filter()->all(),
                    $certs->pluck('image_path')->filter()->all(),
                ));
                [$mediaCount, $mediaBytes] = $this->sumMedia('public', $mediaPaths);
                $stats = [
                    'Banner' => $banners->count(),
                    'Sertifikat' => $certs->count(),
                    'Ulasan produk' => $reviewsCount,
                    'Pengaturan non-rahasia' => $settingsCount,
                    'File media ditemukan' => $mediaCount,
                ];
                break;
        }

        return [
            'key' => $module,
            'label' => $meta['label'],
            'unit' => $meta['unit'],
            'primary_count' => $primaryCount,
            'media_count' => $mediaCount,
            'media_bytes' => $mediaBytes,
            'estimated_json_bytes' => max(256, $primaryCount * $avgRowBytes),
            'stats' => $stats,
        ];
    }

    /**
     * @param  list<string>  $paths
     * @return array{0: int, 1: int}
     */
    private function sumMedia(string $disk, array $paths): array
    {
        $count = 0;
        $bytes = 0;
        $seen = [];

        foreach ($paths as $path) {
            if (! is_string($path) || isset($seen[$path])) {
                continue;
            }
            $seen[$path] = true;
            $info = $this->media->inspectStorageFile($disk, $path, withChecksum: false, verifyMime: false);
            if ($info !== null) {
                $count++;
                $bytes += $info['size'];
            }
        }

        return [$count, $bytes];
    }

    /** @param array<string, mixed> $filters */
    public function productQuery(?int $branchId, array $filters): Builder
    {
        return Product::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['category_id']), fn (Builder $q) => $q->where('category_id', (int) $filters['category_id']))
            ->when(! empty($filters['brand_id']), fn (Builder $q) => $q->where('brand_id', (int) $filters['brand_id']))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function categoryQuery(array $filters): Builder
    {
        return Category::query()
            ->when(isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true), function (Builder $q) use ($filters) {
                $q->where('is_active', $filters['status'] === 'active');
            });
    }

    /** @param array<string, mixed> $filters */
    public function brandQuery(array $filters): Builder
    {
        return Brand::query()
            ->when(isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true), function (Builder $q) use ($filters) {
                $q->where('is_active', $filters['status'] === 'active');
            });
    }

    /** @param array<string, mixed> $filters */
    public function inventoryQuery(?int $branchId, array $filters): Builder
    {
        return Inventory::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['category_id']) || ! empty($filters['brand_id']), function (Builder $q) use ($filters) {
                $q->whereHas('variant.product', function (Builder $pq) use ($filters) {
                    if (! empty($filters['category_id'])) {
                        $pq->where('category_id', (int) $filters['category_id']);
                    }
                    if (! empty($filters['brand_id'])) {
                        $pq->where('brand_id', (int) $filters['brand_id']);
                    }
                });
            })
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('updated_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('updated_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function orderQuery(?int $branchId, array $filters): Builder
    {
        return Order::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('order_status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('placed_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('placed_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function paymentQuery(?int $branchId, array $filters): Builder
    {
        return Payment::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function customerQuery(?int $branchId, array $filters): Builder
    {
        return Customer::query()
            ->when($branchId !== null, function (Builder $q) use ($branchId) {
                $q->whereHas('orders', fn (Builder $oq) => $oq->where('branch_id', $branchId));
            })
            ->when(isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true), function (Builder $q) use ($filters) {
                $q->where('is_active', $filters['status'] === 'active');
            })
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function regularShipmentQuery(?int $branchId, array $filters): Builder
    {
        return Shipment::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where(function (Builder $q) {
                $q->whereNull('provider')->orWhere('provider', '!=', 'planet-shoes-instant');
            })
            ->where(function (Builder $q) {
                $q->whereNull('service')->orWhere('service', '!=', InstantDeliveryProvider::SERVICE);
            })
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('shipping_status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function instantShipmentQuery(?int $branchId, array $filters): Builder
    {
        return Shipment::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->where(function (Builder $q) {
                $q->where('provider', 'planet-shoes-instant')
                    ->orWhere('service', InstantDeliveryProvider::SERVICE);
            })
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('shipping_status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function shipmentHistoryQuery(?int $branchId, array $filters): Builder
    {
        return ShipmentTrackingHistory::query()
            ->when($branchId !== null, function (Builder $q) use ($branchId) {
                $q->whereHas('shipment', fn (Builder $sq) => $sq->where('branch_id', $branchId));
            })
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('occurred_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('occurred_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function membershipApplicationQuery(array $filters): Builder
    {
        return MembershipApplication::query()
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('submitted_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('submitted_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function eventQuery(?int $branchId, array $filters): Builder
    {
        return Event::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where(fn ($i) => $i->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function complaintQuery(?int $branchId, array $filters): Builder
    {
        return Complaint::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function returnRequestQuery(?int $branchId, array $filters): Builder
    {
        return ReturnRequest::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', (string) $filters['status']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function promotionQuery(?int $branchId, array $filters): Builder
    {
        return Promotion::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where(fn ($i) => $i->where('branch_id', $branchId)->orWhere('applies_to_all_branches', true)))
            ->when(isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true), function (Builder $q) use ($filters) {
                $q->where('is_active', $filters['status'] === 'active');
            })
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $filters['date_to']));
    }

    /** @param array<string, mixed> $filters */
    public function bannerQuery(?int $branchId, array $filters): Builder
    {
        return Banner::query()
            ->when($branchId !== null, fn (Builder $q) => $q->where(fn ($i) => $i->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->when(isset($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true), function (Builder $q) use ($filters) {
                $q->where('is_active', $filters['status'] === 'active');
            });
    }
}
