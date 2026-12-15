<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $paidStatuses = [PaymentStatus::Paid];
        $today = now()->startOfDay();

        return view('admin.dashboard', [
            'ordersToday' => Order::where('placed_at', '>=', $today)->count(),
            'ordersPendingPayment' => Order::where('order_status', OrderStatus::PendingPayment)->count(),
            'ordersProcessing' => Order::whereIn('order_status', [OrderStatus::Processing, OrderStatus::ReadyToShip])->count(),
            'revenueToday' => (string) Order::whereIn('payment_status', $paidStatuses)->where('placed_at', '>=', $today)->sum('grand_total'),
            'revenueTotal' => (string) Order::whereIn('payment_status', $paidStatuses)->sum('grand_total'),
            'productsActive' => Product::where('status', ProductStatus::Active)->count(),
            'manualPaymentsPending' => Payment::where('provider', 'manual')->where('status', PaymentStatus::Pending)->count(),
            'lowStock' => Inventory::with('variant.product')->where('quantity_on_hand', '<=', 3)->orderBy('quantity_on_hand')->limit(10)->get(),
        ]);
    }
}
