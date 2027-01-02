<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Event;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Audit\SystemActivityLogService;
use App\Services\Branch\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

/**
 * Super Admin Control Center: cross-branch overview, filtered management tabs,
 * and safe dependency-checked single/bulk actions with full audit logging.
 *
 * Financial and operational histories (orders, payments, shipments, inventory
 * movements, audit logs) are intentionally read-only and never deletable here.
 */
class ControlCenterController extends Controller
{
    /** @var array<string, list<string>> */
    private const ALLOWED_ACTIONS = [
        'products' => ['activate', 'archive', 'trash', 'restore', 'force_delete'],
        'categories' => ['activate', 'archive', 'delete'],
        'brands' => ['activate', 'archive', 'delete'],
        'promotions' => ['activate', 'archive', 'delete'],
        'events' => ['publish', 'archive', 'delete'],
        'banners' => ['activate', 'archive', 'delete'],
        'customers' => ['activate', 'suspend'],
        'backups' => ['delete_archive'],
    ];

    /** @var array<string, string> */
    private const MODULE_LABELS = [
        'products' => 'Produk',
        'categories' => 'Kategori',
        'brands' => 'Brand',
        'promotions' => 'Promo & Voucher',
        'events' => 'Event',
        'banners' => 'Banner',
        'customers' => 'Pelanggan',
        'backups' => 'Arsip Backup',
    ];

    /** @var list<string> */
    private const DESTRUCTIVE_ACTIONS = [
        'trash',
        'force_delete',
        'delete',
        'delete_archive',
    ];

    public function __construct(
        private readonly BranchScope $scope,
        private readonly AuditLogService $audit,
        private readonly SystemActivityLogService $systemLog,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->requireSuperAdmin($request);
        $branchId = $this->scope->activeBranchId($request, $user);
        $tab = $this->resolveTab((string) $request->query('tab', 'overview'));
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $count = static function (string $table) use ($branchId): int {
            if (! Schema::hasTable($table)) {
                return 0;
            }

            return (int) DB::table($table)
                ->when($branchId !== null && Schema::hasColumn($table, 'branch_id'), fn ($query) => $query->where('branch_id', $branchId))
                ->count();
        };

        $sections = collect(config('admin_navigation'))
            ->map(fn (array $section) => [
                'label' => $section['label'],
                'items' => collect($section['items'])
                    ->filter(fn (array $item) => ($item['route'] ?? null) !== 'admin.control-center' && $user->canManage($item['ability']))
                    ->values()
                    ->all(),
            ])
            ->filter(fn (array $section) => $section['items'] !== [])
            ->values()
            ->all();

        $branches = Branch::query()->ordered()->get(['id', 'name', 'slug']);
        $latestBackup = Backup::query()->forBranch($branchId)->where('type', Backup::TYPE_EXPORT)->latest('id')->first();

        $items = $tab === 'overview'
            ? null
            : $this->loadTabItems($tab, $branchId, $search, $status);

        return view('admin.control-center.index', [
            'branches' => $branches,
            'activeBranchId' => $branchId,
            'sections' => $sections,
            'tab' => $tab,
            'moduleLabels' => self::MODULE_LABELS,
            'allowedActions' => self::ALLOWED_ACTIONS[$tab] ?? [],
            'search' => $search,
            'status' => $status,
            'items' => $items,
            'stats' => [
                'products' => $count('products'),
                'orders' => $count('orders'),
                'payments' => $count('payments'),
                'inventory' => $count('inventories'),
                'customers' => $count('customers'),
                'backups' => Backup::query()->forBranch($branchId)->count(),
            ],
            'latestBackup' => $latestBackup,
        ]);
    }

    public function bulkAction(Request $request): RedirectResponse|JsonResponse
    {
        $user = $this->requireSuperAdmin($request);
        $branchId = $this->scope->activeBranchId($request, $user);

        $validated = $request->validate([
            'module' => ['required', 'string', 'in:'.implode(',', array_keys(self::ALLOWED_ACTIONS))],
            'action' => ['required', 'string', 'max:40'],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);

        $module = $validated['module'];
        $action = $validated['action'];

        if (! in_array($action, self::ALLOWED_ACTIONS[$module], true)) {
            $message = 'Aksi tidak diizinkan untuk modul ini.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }

        if (in_array($action, self::DESTRUCTIVE_ACTIONS, true) && ! $request->boolean('confirmed')) {
            $message = 'Konfirmasi diperlukan sebelum menjalankan aksi destruktif.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->with('error', $message);
        }

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $succeeded = 0;
        $skipped = [];
        $failed = [];
        $startedAt = microtime(true);

        foreach ($ids as $id) {
            try {
                $reason = DB::transaction(fn () => $this->applySingleAction($module, $action, $id, $branchId, $user));
                if ($reason === null) {
                    $succeeded++;
                } else {
                    $skipped[$id] = $reason;
                }
            } catch (Throwable $e) {
                report($e);
                $failed[$id] = 'Terjadi kesalahan sistem saat memproses item #'.$id.'.';
            }
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $this->systemLog->record(
            severity: $failed !== [] ? 'warning' : 'info',
            component: 'admin.control_center',
            event: 'control_center.bulk_action',
            message: sprintf(
                'Bulk action %s.%s oleh %s: %d berhasil, %d dilewati, %d gagal.',
                $module,
                $action,
                $user->name,
                $succeeded,
                count($skipped),
                count($failed),
            ),
            result: $failed !== [] ? 'partial' : 'success',
            durationMs: $durationMs,
            context: [
                'module' => $module,
                'action' => $action,
                'branch_id' => $branchId,
                'requested' => count($ids),
                'succeeded' => $succeeded,
                'skipped' => count($skipped),
                'failed' => count($failed),
            ],
        );

        $summary = sprintf(
            '%s (%s): %d berhasil',
            self::MODULE_LABELS[$module] ?? $module,
            $action,
            $succeeded,
        );
        if ($skipped !== []) {
            $summary .= ', '.count($skipped).' dilewati ('.collect($skipped)->unique()->take(2)->implode('; ').')';
        }
        if ($failed !== []) {
            $summary .= ', '.count($failed).' gagal';
        }
        $summary .= '.';

        if ($request->expectsJson()) {
            return response()->json([
                'module' => $module,
                'action' => $action,
                'succeeded' => $succeeded,
                'skipped' => $skipped,
                'failed' => $failed,
                'message' => $summary,
            ], $succeeded === 0 && ($skipped !== [] || $failed !== []) ? 422 : 200);
        }

        $flashKey = ($succeeded === 0 && ($skipped !== [] || $failed !== [])) || $failed !== [] ? 'error' : 'success';

        return redirect()
            ->route('admin.control-center', array_filter([
                'tab' => $module,
                'q' => $request->input('return_q'),
                'status' => $request->input('return_status'),
            ]))
            ->with($flashKey, $summary);
    }

    private function applySingleAction(string $module, string $action, int $id, ?int $branchId, User $actor): ?string
    {
        return match ($module) {
            'products' => $this->handleProductAction($action, $id, $branchId, $actor),
            'categories' => $this->handleCategoryAction($action, $id, $actor),
            'brands' => $this->handleBrandAction($action, $id, $actor),
            'promotions' => $this->handlePromotionAction($action, $id, $branchId, $actor),
            'events' => $this->handleEventAction($action, $id, $branchId, $actor),
            'banners' => $this->handleBannerAction($action, $id, $branchId, $actor),
            'customers' => $this->handleCustomerAction($action, $id, $actor),
            'backups' => $this->handleBackupAction($action, $id, $branchId, $actor),
            default => 'Modul tidak dikenali.',
        };
    }

    private function handleProductAction(string $action, int $id, ?int $branchId, User $actor): ?string
    {
        $product = Product::withTrashed()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->find($id);

        if (! $product) {
            return 'Produk #'.$id.' tidak ditemukan pada cabang aktif.';
        }

        if ($action === 'activate') {
            if ($product->trashed()) {
                $product->restore();
            }
            $old = ['status' => $product->status instanceof \BackedEnum ? $product->status->value : (string) $product->status];
            $product->update(['status' => ProductStatus::Active]);
            $this->logMutation('control_center.product.activate', $product, $actor, $product->branch_id, $old, ['status' => ProductStatus::Active->value]);

            return null;
        }

        if ($action === 'archive') {
            $old = ['status' => $product->status instanceof \BackedEnum ? $product->status->value : (string) $product->status];
            $product->update(['status' => ProductStatus::Inactive]);
            $this->logMutation('control_center.product.archive', $product, $actor, $product->branch_id, $old, ['status' => ProductStatus::Inactive->value]);

            return null;
        }

        if ($action === 'trash') {
            if ($product->trashed()) {
                return 'Produk "'.$product->name.'" sudah berada di sampah.';
            }
            $product->delete();
            $this->logMutation('control_center.product.trash', $product, $actor, $product->branch_id);

            return null;
        }

        if ($action === 'restore') {
            if (! $product->trashed()) {
                return 'Produk "'.$product->name.'" tidak sedang berada di sampah.';
            }
            $product->restore();
            $this->logMutation('control_center.product.restore', $product, $actor, $product->branch_id);

            return null;
        }

        // force_delete
        $variantIds = $product->variants()->pluck('id');
        if ($variantIds->isNotEmpty() && OrderItem::query()->whereIn('product_variant_id', $variantIds)->exists()) {
            return 'Produk "'.$product->name.'" memiliki histori pesanan dan tidak boleh dihapus permanen.';
        }

        $imagePaths = $product->images()->pluck('path')->filter()->all();
        $productName = $product->name;
        $productBranchId = $product->branch_id;
        $this->logMutation('control_center.product.force_delete', $product, $actor, $productBranchId, ['name' => $productName, 'slug' => $product->slug]);
        $product->forceDelete();

        foreach ($imagePaths as $path) {
            Storage::disk('public')->delete($path);
        }

        return null;
    }

    private function handleCategoryAction(string $action, int $id, User $actor): ?string
    {
        $category = Category::query()->find($id);
        if (! $category) {
            return 'Kategori #'.$id.' tidak ditemukan.';
        }

        if ($action === 'activate') {
            $category->update(['is_active' => true]);
            $this->logMutation('control_center.category.activate', $category, $actor, null, null, ['is_active' => true]);

            return null;
        }

        if ($action === 'archive') {
            $category->update(['is_active' => false]);
            $this->logMutation('control_center.category.archive', $category, $actor, null, null, ['is_active' => false]);

            return null;
        }

        if ($category->products()->withTrashed()->exists()) {
            return 'Kategori "'.$category->name.'" masih dipakai produk dan tidak dapat dihapus.';
        }
        if ($category->children()->exists()) {
            return 'Kategori "'.$category->name.'" masih memiliki subkategori.';
        }

        $imagePath = $category->image_path;
        $this->logMutation('control_center.category.delete', $category, $actor, null, ['name' => $category->name, 'slug' => $category->slug]);
        $category->delete();
        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return null;
    }

    private function handleBrandAction(string $action, int $id, User $actor): ?string
    {
        $brand = Brand::query()->find($id);
        if (! $brand) {
            return 'Brand #'.$id.' tidak ditemukan.';
        }

        if ($action === 'activate') {
            $brand->update(['is_active' => true]);
            $this->logMutation('control_center.brand.activate', $brand, $actor, null, null, ['is_active' => true]);

            return null;
        }

        if ($action === 'archive') {
            $brand->update(['is_active' => false]);
            $this->logMutation('control_center.brand.archive', $brand, $actor, null, null, ['is_active' => false]);

            return null;
        }

        if ($brand->products()->withTrashed()->exists()) {
            return 'Brand "'.$brand->name.'" masih dipakai produk dan tidak dapat dihapus.';
        }

        $logoPath = $brand->logo_path;
        $this->logMutation('control_center.brand.delete', $brand, $actor, null, ['name' => $brand->name, 'slug' => $brand->slug]);
        $brand->delete();
        if ($logoPath) {
            Storage::disk('public')->delete($logoPath);
        }

        return null;
    }

    private function handlePromotionAction(string $action, int $id, ?int $branchId, User $actor): ?string
    {
        $promotion = Promotion::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->find($id);

        if (! $promotion) {
            return 'Promo #'.$id.' tidak ditemukan pada cabang aktif.';
        }

        if ($action === 'activate') {
            $promotion->update(['is_active' => true]);
            $this->logMutation('control_center.promotion.activate', $promotion, $actor, $promotion->branch_id, null, ['is_active' => true]);

            return null;
        }

        if ($action === 'archive') {
            $promotion->update(['is_active' => false]);
            $this->logMutation('control_center.promotion.archive', $promotion, $actor, $promotion->branch_id, null, ['is_active' => false]);

            return null;
        }

        if ($promotion->usages()->exists()) {
            return 'Promo "'.$promotion->code.'" sudah memiliki histori pemakaian dan harus diarsipkan saja.';
        }

        $this->logMutation('control_center.promotion.delete', $promotion, $actor, $promotion->branch_id, ['code' => $promotion->code]);
        $promotion->delete();

        return null;
    }

    private function handleEventAction(string $action, int $id, ?int $branchId, User $actor): ?string
    {
        $event = Event::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->find($id);

        if (! $event) {
            return 'Event #'.$id.' tidak ditemukan pada cabang aktif.';
        }

        if ($action === 'publish') {
            $event->update(['status' => Event::STATUS_PUBLISHED, 'is_published' => true, 'is_active' => true]);
            $this->logMutation('control_center.event.publish', $event, $actor, $event->branch_id);

            return null;
        }

        if ($action === 'archive') {
            $event->update(['status' => Event::STATUS_ARCHIVED, 'is_published' => false, 'is_active' => false]);
            $this->logMutation('control_center.event.archive', $event, $actor, $event->branch_id);

            return null;
        }

        $paths = array_filter(array_merge([$event->banner_path], $event->images()->pluck('path')->all()));
        $this->logMutation('control_center.event.delete', $event, $actor, $event->branch_id, ['title_id' => $event->title_id]);
        $event->delete();
        foreach ($paths as $path) {
            Storage::disk('public')->delete($path);
        }

        return null;
    }

    private function handleBannerAction(string $action, int $id, ?int $branchId, User $actor): ?string
    {
        $banner = Banner::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->find($id);

        if (! $banner) {
            return 'Banner #'.$id.' tidak ditemukan pada cabang aktif.';
        }

        if ($action === 'activate') {
            $banner->update(['is_active' => true]);
            $this->logMutation('control_center.banner.activate', $banner, $actor, $banner->branch_id, null, ['is_active' => true]);

            return null;
        }

        if ($action === 'archive') {
            $banner->update(['is_active' => false]);
            $this->logMutation('control_center.banner.archive', $banner, $actor, $banner->branch_id, null, ['is_active' => false]);

            return null;
        }

        $imagePath = $banner->image_path;
        $this->logMutation('control_center.banner.delete', $banner, $actor, $banner->branch_id, ['title' => $banner->title]);
        $banner->delete();
        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return null;
    }

    private function handleCustomerAction(string $action, int $id, User $actor): ?string
    {
        $customer = Customer::query()->find($id);
        if (! $customer) {
            return 'Pelanggan #'.$id.' tidak ditemukan.';
        }

        $isActive = $action === 'activate';
        $old = ['is_active' => (bool) $customer->is_active];
        $customer->update(['is_active' => $isActive]);
        $this->logMutation(
            $isActive ? 'control_center.customer.activate' : 'control_center.customer.suspend',
            $customer,
            $actor,
            null,
            $old,
            ['is_active' => $isActive],
        );

        return null;
    }

    private function handleBackupAction(string $action, int $id, ?int $branchId, User $actor): ?string
    {
        $backup = Backup::query()->forBranch($branchId)->find($id);
        if (! $backup) {
            return 'Arsip backup #'.$id.' tidak ditemukan pada cabang aktif.';
        }

        if ($action !== 'delete_archive' || ! $backup->canDeleteArchive()) {
            return 'Arsip '.$backup->backup_uid.' sedang diproses, sudah dihapus, atau masih dalam masa retensi.';
        }

        $disk = Storage::disk($backup->storage_disk ?: 'local');
        if ($backup->storage_path && $disk->exists($backup->storage_path) && ! $disk->delete($backup->storage_path)) {
            return 'Gagal menghapus file arsip '.$backup->backup_uid.' dari storage.';
        }

        $backup->update([
            'storage_path' => null,
            'deleted_archive_at' => now(),
            'deleted_archive_by' => $actor->id,
        ]);

        $this->logMutation('backup.archive_deleted', $backup, $actor, $backup->branch_id, null, [
            'backup_uid' => $backup->backup_uid,
            'filename' => $backup->filename,
            'source' => 'control_center',
        ]);

        return null;
    }

    private function loadTabItems(string $tab, ?int $branchId, string $search, string $status)
    {
        $term = $search !== '' ? '%'.$search.'%' : null;

        return match ($tab) {
            'products' => Product::query()
                ->when($status === 'trashed', fn ($q) => $q->onlyTrashed())
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->when($status !== '' && $status !== 'trashed', fn ($q) => $q->where('status', $status))
                ->when($term, fn ($q) => $q->where(fn ($i) => $i->where('name', 'like', $term)->orWhere('slug', 'like', $term)))
                ->with(['branch:id,name', 'category:id,name', 'brand:id,name'])
                ->withCount('variants')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'categories' => Category::query()
                ->when($status === 'active', fn ($q) => $q->where('is_active', true))
                ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
                ->when($term, fn ($q) => $q->where(fn ($i) => $i->where('name', 'like', $term)->orWhere('slug', 'like', $term)))
                ->withCount(['products', 'children'])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString(),
            'brands' => Brand::query()
                ->when($status === 'active', fn ($q) => $q->where('is_active', true))
                ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
                ->when($term, fn ($q) => $q->where(fn ($i) => $i->where('name', 'like', $term)->orWhere('slug', 'like', $term)))
                ->withCount('products')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString(),
            'promotions' => Promotion::query()
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->when($status === 'active', fn ($q) => $q->where('is_active', true))
                ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
                ->when($term, fn ($q) => $q->where(fn ($i) => $i->where('code', 'like', $term)->orWhere('name', 'like', $term)))
                ->with('branch:id,name')
                ->withCount('usages')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'events' => Event::query()
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->when($term, fn ($q) => $q->where(fn ($i) => $i->where('title_id', 'like', $term)->orWhere('slug', 'like', $term)))
                ->with('branch:id,name')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'banners' => Banner::query()
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->when($status === 'active', fn ($q) => $q->where('is_active', true))
                ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
                ->when($term, fn ($q) => $q->where('title', 'like', $term))
                ->with('branch:id,name')
                ->orderBy('sort_order')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'customers' => Customer::query()
                ->when($branchId !== null, fn ($q) => $q->whereHas('orders', fn ($oq) => $oq->where('branch_id', $branchId)))
                ->when($status === 'active', fn ($q) => $q->where('is_active', true))
                ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
                ->when($term, fn ($q) => $q->where(fn ($i) => $i->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)))
                ->withCount('orders')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'backups' => Backup::query()
                ->forBranch($branchId)
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->when($term, fn ($q) => $q->where(fn ($i) => $i->where('backup_uid', 'like', $term)->orWhere('actor_name', 'like', $term)->orWhere('filename', 'like', $term)))
                ->with('branch:id,name')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            default => null,
        };
    }

    private function resolveTab(string $raw): string
    {
        return array_key_exists($raw, self::ALLOWED_ACTIONS) ? $raw : 'overview';
    }

    private function requireSuperAdmin(Request $request): User
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($user?->isSuperAdmin() && $user->canManage('manage-settings'), 403);

        return $user;
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function logMutation(string $action, Model $model, User $actor, ?int $branchId, ?array $oldValues = null, ?array $newValues = null): void
    {
        $this->audit->record(
            action: $action,
            auditable: $model,
            actor: $actor,
            branchId: $branchId,
            source: 'control_center',
            oldValues: $oldValues,
            newValues: $newValues,
        );
    }
}
