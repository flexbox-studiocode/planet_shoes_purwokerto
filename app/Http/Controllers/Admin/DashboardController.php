<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $user = request()->user();
        $today = now()->startOfDay();
        $orders = $user->canManage('view-orders');
        $inventory = $user->canManage('view-inventory');

        return view('admin.dashboard', [
            'ordersToday' => $orders ? Order::where('placed_at', '>=', $today)->count() : null,
            'ordersPendingPayment' => $orders ? Order::where('order_status', OrderStatus::PendingPayment)->count() : null,
            'ordersProcessing' => $orders ? Order::whereIn('order_status', [OrderStatus::Processing, OrderStatus::ReadyToShip])->count() : null,
            'revenueToday' => $orders ? Order::where('payment_status', PaymentStatus::Paid)->where('placed_at', '>=', $today)->sum('grand_total') : null,
            'lowStock' => $inventory ? Inventory::whereBetween('quantity_on_hand', [1, 4])->count() : null,
            'recentOrders' => $orders ? Order::where('placed_at', '>=', $today)->withSum('items', 'quantity')->latest('placed_at')->limit(5)->get() : collect(),
            'orderActivity' => $orders ? OrderStatusHistory::with('order')->latest()->limit(3)->get() : collect(),
            'stockActivity' => $inventory ? InventoryMovement::with('variant')->latest()->limit(3)->get() : collect(),
        ]);
    }
}
