<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InventoryMovementType;
use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $variants = ProductVariant::query()
            ->with(['product.category', 'inventory'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('sku', 'like', $term)->orWhereHas('product', fn ($p) => $p->where('name', 'like', $term)));
            })
            ->orderBy('sku')
            ->paginate(30)
            ->withQueryString();

        return view('admin.inventory.index', ['variants' => $variants]);
    }

    public function adjust(Request $request, ProductVariant $variant, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:-1000000', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        if ($data['quantity'] === 0) {
            return back()->withErrors(['quantity' => 'Jumlah perubahan tidak boleh 0.']);
        }

        $type = $data['quantity'] > 0 ? InventoryMovementType::StockIn : InventoryMovementType::StockAdjustment;

        try {
            $inventory->adjust($variant, (int) $data['quantity'], $type, $request->user(), $data['reason']);
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['quantity' => $exception->getMessage()]);
        }

        return back()->with('success', 'Stok '.$variant->sku.' diperbarui.');
    }

    public function movements(): View
    {
        $movements = InventoryMovement::query()
            ->with(['variant.product', 'actor'])
            ->latest()
            ->paginate(50);

        return view('admin.inventory.movements', ['movements' => $movements]);
    }
}
