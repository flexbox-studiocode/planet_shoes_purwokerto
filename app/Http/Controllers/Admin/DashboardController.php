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
        $yesterday = request()->query('period') === 'yesterday';
        $date = now()->startOfDay()->subDays($yesterday ? 1 : 0);
        $end = $date->copy()->addDay();
        $orders = $user->canManage('view-orders');
        $inventory = $user->canManage('view-inventory');
        $dailyOrders = Order::where('placed_at', '>=', $date)->where('placed_at', '<', $end);

        return view('admin.dashboard', [
            'date' => $date,
            'yesterday' => $yesterday,
            'orderCount' => $orders ? $dailyOrders->count() : null,
            'ordersPendingPayment' => $orders ? (clone $dailyOrders)->where('order_status', OrderStatus::PendingPayment)->count() : null,
            'ordersProcessing' => $orders ? Order::where('order_status', OrderStatus::Processing)->count() : null,
            'ordersReadyToShip' => $orders ? Order::where('order_status', OrderStatus::ReadyToShip)->count() : null,
            'revenue' => $orders ? (clone $dailyOrders)->where('payment_status', PaymentStatus::Paid)
                ->where('order_status', '!=', OrderStatus::Cancelled)->sum('grand_total') : null,
            'lowStock' => $inventory ? Inventory::whereBetween('quantity_on_hand', [1, 4])->count() : null,
            'recentOrders' => $orders ? $dailyOrders->withSum('items', 'quantity')->latest('placed_at')->limit(5)->get() : collect(),
            'orderActivity' => $orders ? OrderStatusHistory::with('order')->where('created_at', '>=', $date)
                ->where('created_at', '<', $end)->latest()->limit(3)->get() : collect(),
            'stockActivity' => $inventory ? InventoryMovement::with('variant')->where('created_at', '>=', $date)
                ->where('created_at', '<', $end)->latest()->limit(3)->get() : collect(),
        ]);
    }
}
