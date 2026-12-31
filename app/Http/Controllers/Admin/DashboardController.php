<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Services\Branch\BranchScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $today = today();
        $range = $request->validate([
            'from' => ['required_with:to', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today->toDateString()],
        ], [
            'from.required_with' => 'Pilih tanggal awal.',
            'to.required_with' => 'Pilih tanggal akhir.',
            'to.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            '*.before_or_equal' => 'Pilih tanggal hingga hari ini.',
            '*.date_format' => 'Pilih tanggal yang valid.',
        ]);
        $from = isset($range['from'])
            ? Carbon::parse($range['from'])
            : $today->copy()->subDays($request->query('period') === 'yesterday' ? 1 : 0);
        $to = isset($range['to']) ? Carbon::parse($range['to']) : $from->copy();
        $end = $to->copy()->addDay();
        $orders = $user->canManage('view-orders');
        $inventory = $user->canManage('view-inventory');

        // Strict branch isolation: a branch admin only sees their own branch.
        $branchId = $this->scope->activeBranchId($request, $user);

        $orderScope = fn () => Order::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));
        $inventoryScope = fn () => Inventory::query()->whereHas('variant.product')->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));

        $periodOrders = $orderScope()->where('placed_at', '>=', $from)->where('placed_at', '<', $end);

        return view('admin.dashboard', [
            'from' => $from,
            'to' => $to,
            'today' => $today,
            'orderCount' => $orders ? $periodOrders->count() : null,
            'ordersPendingPayment' => $orders ? (clone $periodOrders)->where('order_status', OrderStatus::PendingPayment)->count() : null,
            'ordersProcessing' => $orders ? $orderScope()->where('order_status', OrderStatus::Processing)->count() : null,
            'ordersReadyToShip' => $orders ? $orderScope()->where('order_status', OrderStatus::ReadyToShip)->count() : null,
            'revenue' => $orders ? (clone $periodOrders)->where('payment_status', PaymentStatus::Paid)
                ->where('order_status', '!=', OrderStatus::Cancelled)->sum('grand_total') : null,
            'lowStock' => $inventory ? $inventoryScope()->whereBetween('quantity_on_hand', [1, 4])->count() : null,
            'reservedUnits' => $inventory ? (int) $inventoryScope()->sum('quantity_reserved') : null,
            'paymentsUnderReview' => $user->canManage('view-payments') ? Payment::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('status', PaymentStatus::UnderReview)->count() : null,
            'paymentsRejected' => $user->canManage('view-payments') ? Payment::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('status', PaymentStatus::Rejected)->count() : null,
            'paymentsExpired' => $user->canManage('view-payments') ? Payment::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('status', PaymentStatus::Expired)->count() : null,
            'shipmentsFailed' => $orders ? Shipment::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('creation_status', Shipment::CREATION_FAILED)->count() : null,
            'openComplaints' => $user->canManage('manage-support') ? Complaint::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->whereIn('status', ['open', 'in_progress', 'waiting_customer'])->count() : null,
            'openReturns' => $user->canManage('manage-support') ? ReturnRequest::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->whereNotIn('status', [ReturnRequest::STATUS_COMPLETED, ReturnRequest::STATUS_REJECTED, ReturnRequest::STATUS_CANCELLED])->count() : null,
            'recentOrders' => $orders ? $periodOrders->withSum('items', 'quantity')->latest('placed_at')->limit(5)->get() : collect(),
            'orderActivity' => $orders ? OrderStatusHistory::with('order')
                ->whereHas('order', fn ($q) => $q->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId)))
                ->where('created_at', '>=', $from)
                ->where('created_at', '<', $end)->latest()->limit(3)->get() : collect(),
            'stockActivity' => $inventory ? InventoryMovement::with('variant')
                ->whereHas('variant.product')
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->where('created_at', '>=', $from)
                ->where('created_at', '<', $end)->latest()->limit(3)->get() : collect(),
        ]);
    }
}
