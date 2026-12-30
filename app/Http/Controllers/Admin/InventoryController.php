<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InventoryMovementType;
use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Services\Admin\BulkArchiveService;
use App\Services\Branch\BranchScope;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    use HandlesBulkArchive;

    public function __construct(private readonly BranchScope $scope) {}

    private function branchId(): ?int
    {
        return $this->scope->activeBranchId(request(), request()->user());
    }

    public function index(Request $request): View
    {
        $branchId = $this->branchId();

        $variants = ProductVariant::query()
            ->whereHas('product')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->with(['product.category', 'product.images', 'inventory', 'branch'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('sku', 'like', $term)->orWhereHas('product', fn ($p) => $p->where('name', 'like', $term)));
            })
            ->when($request->input('condition') === 'low', fn ($query) => $query->whereHas('inventory', fn ($inventory) => $inventory->whereBetween('quantity_on_hand', [1, 4])))
            ->when($request->input('condition') === 'empty', fn ($query) => $query->where(fn ($query) => $query->doesntHave('inventory')->orWhereHas('inventory', fn ($inventory) => $inventory->where('quantity_on_hand', 0))))
            ->when($request->input('condition') === 'available', fn ($query) => $query->whereHas('inventory', fn ($inventory) => $inventory->where('quantity_on_hand', '>=', 5)))
            ->orderBy('sku')
            ->paginate(30)
            ->withQueryString();

        return view('admin.inventory.index', [
            'variants' => $variants,
            'activeCount' => ProductVariant::query()->whereHas('product')->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('is_active', true)->count(),
            'availableCount' => Inventory::query()->whereHas('variant.product')->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->sum('quantity_on_hand'),
            'lowCount' => Inventory::query()->whereHas('variant.product')->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->whereBetween('quantity_on_hand', [1, 4])->count(),
            'emptyCount' => Inventory::query()->whereHas('variant.product')->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('quantity_on_hand', 0)->count(),
        ]);
    }

    public function showAdjustment(ProductVariant $variant): View
    {
        $this->scope->authorize(request()->user(), $variant->branch_id ?? $variant->product?->branch_id);

        return view('admin.inventory.adjust', [
            'variant' => $variant->load(['product', 'inventory']),
            'movements' => InventoryMovement::where('product_variant_id', $variant->id)
                ->when($this->branchId() !== null, fn ($q) => $q->where('branch_id', $this->branchId()))
                ->with('actor')->latest()->paginate(15),
        ]);
    }

    public function adjust(Request $request, ProductVariant $variant, InventoryService $inventory): RedirectResponse
    {
        $this->scope->authorize($request->user(), $variant->branch_id ?? $variant->product?->branch_id);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:-1000000', 'max:1000000'],
            'direction' => ['nullable', 'in:in,out'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $quantity = (int) $data['quantity'];
        if ($quantity === 0 || (isset($data['direction']) && $quantity < 0)) {
            return back()->withErrors(['quantity' => 'Jumlah perubahan tidak boleh 0.']);
        }
        if (($data['direction'] ?? null) === 'out') {
            $quantity = -$quantity;
        }

        $type = $quantity > 0 ? InventoryMovementType::StockIn : InventoryMovementType::StockAdjustment;

        try {
            $inventory->adjust($variant, $quantity, $type, $request->user(), $data['reason']);
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['quantity' => $exception->getMessage()]);
        }

        return back()->with('success', 'Stok '.$variant->sku.' diperbarui.');
    }

    public function movements(): View
    {
        $branchId = $this->branchId();

        $movements = InventoryMovement::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->with(['variant.product', 'actor'])
            ->latest()
            ->paginate(50);

        return view('admin.inventory.movements', ['movements' => $movements]);
    }

    /**
     * Bulk archive product variants (SKUs) by setting is_active = false.
     * Inventories and inventory_movements are never deleted or altered.
     */
    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu SKU untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' SKU per permintaan.');
        }

        $result = $archiver->archive(ProductVariant::class, $parsed['ids'], function (ProductVariant $variant) {
            $this->scope->authorize(request()->user(), $variant->branch_id ?? $variant->product?->branch_id);
            if (! $variant->is_active) {
                return $variant->sku.' sudah nonaktif.';
            }
            // Archive only: quantity_on_hand and inventory_movements stay intact.
            $variant->update(['is_active' => false]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'SKU', 'SKU');
    }
}
