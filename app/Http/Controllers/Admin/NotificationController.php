<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\MembershipApplication;
use App\Models\OrderStatusHistory;
use App\Services\Branch\BranchScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class NotificationController extends Controller
{
    private const LIMIT = 12;

    public function __construct(private readonly BranchScope $scope) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $branchId = $this->scope->activeBranchId($request, $user);
        $items = collect();
        if ($user->canManage('view-orders')) {
            $items = $items->concat($this->orderEvents($branchId));
        }
        if ($user->canManage('view-inventory')) {
            $items = $items->concat($this->stockEvents($branchId));
        }
        if ($user->canManage('manage-members')) {
            $items = $items->concat($this->memberEvents());
        }

        return response()->json($items->sortByDesc('time')->take(self::LIMIT)->values())
            ->header('Cache-Control', 'private, no-store');
    }

    private function orderEvents(?int $branchId): Collection
    {
        return OrderStatusHistory::with('order:id,order_number,access_token,branch_id')
            ->whereHas('order', fn ($q) => $q->when($branchId !== null, fn ($inner) => $inner->where('branch_id', $branchId)))
            ->whereIn('to_status', [OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Cancelled])
            ->where(fn ($query) => $query->whereNull('from_status')->orWhereColumn('from_status', '!=', 'to_status'))
            ->latest('id')->limit(self::LIMIT)->get()
            ->map(fn ($event) => [
                'id' => 'order-'.$event->id,
                'title' => match ($event->to_status) {
                    OrderStatus::PendingPayment->value => 'Pesanan baru',
                    OrderStatus::Processing->value => 'Pembayaran lunas',
                    OrderStatus::Cancelled->value => 'Pesanan dibatalkan',
                },
                'detail' => $event->order->order_number,
                'time' => $event->created_at->toIso8601String(),
                'url' => route('admin.orders.show', $event->order, false),
            ]);
    }

    private function stockEvents(?int $branchId): Collection
    {
        return InventoryMovement::with('variant:id,sku,branch_id')
            ->whereHas('variant.product')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('quantity_before', '>', 0)->where('quantity_after', '<', 5)
            ->where(fn ($query) => $query->where('quantity_before', '>=', 5)->orWhere('quantity_after', 0))
            ->latest('id')->limit(self::LIMIT)->get()
            ->map(fn ($event) => [
                'id' => 'stock-'.$event->id,
                'title' => $event->quantity_after ? 'Stok menipis' : 'Stok habis',
                'detail' => $event->variant->sku.' · Sisa '.$event->quantity_after,
                'time' => $event->created_at->toIso8601String(),
                'url' => route('admin.inventory.index', ['q' => $event->variant->sku], false),
            ]);
    }

    private function memberEvents(): Collection
    {
        return MembershipApplication::latest('id')->limit(self::LIMIT)
            ->get(['id', 'application_number', 'created_at'])
            ->map(fn ($event) => [
                'id' => 'member-'.$event->id,
                'title' => 'Pendaftaran member',
                'detail' => $event->application_number,
                'time' => $event->created_at->toIso8601String(),
                'url' => route('admin.members.applications.show', $event, false),
            ]);
    }
}
