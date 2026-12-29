<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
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
        $periodOrders = Order::where('placed_at', '>=', $from)->where('placed_at', '<', $end);

        return view('admin.dashboard', [
            'from' => $from,
            'to' => $to,
            'today' => $today,
            'orderCount' => $orders ? $periodOrders->count() : null,
            'ordersPendingPayment' => $orders ? (clone $periodOrders)->where('order_status', OrderStatus::PendingPayment)->count() : null,
            'ordersProcessing' => $orders ? Order::where('order_status', OrderStatus::Processing)->count() : null,
            'ordersReadyToShip' => $orders ? Order::where('order_status', OrderStatus::ReadyToShip)->count() : null,
            'revenue' => $orders ? (clone $periodOrders)->where('payment_status', PaymentStatus::Paid)
                ->where('order_status', '!=', OrderStatus::Cancelled)->sum('grand_total') : null,
            'lowStock' => $inventory ? Inventory::whereBetween('quantity_on_hand', [1, 4])->count() : null,
            'recentOrders' => $orders ? $periodOrders->withSum('items', 'quantity')->latest('placed_at')->limit(5)->get() : collect(),
            'orderActivity' => $orders ? OrderStatusHistory::with('order')->where('created_at', '>=', $from)
                ->where('created_at', '<', $end)->latest()->limit(3)->get() : collect(),
            'stockActivity' => $inventory ? InventoryMovement::with('variant')->where('created_at', '>=', $from)
                ->where('created_at', '<', $end)->latest()->limit(3)->get() : collect(),
        ]);
    }
}
