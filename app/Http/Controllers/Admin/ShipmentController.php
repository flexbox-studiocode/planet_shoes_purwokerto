<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Branch\BranchScope;
use App\Services\Shipping\InstantDeliveryProvider;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Shipping queue: paid orders that move through ready_to_ship / shipped,
 * plus branch-scoped shipping history.
 */
class ShipmentController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());
        $scoped = fn () => Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where(function ($q) {
                $q->whereNull('shipping_service')
                    ->orWhere('shipping_service', '!=', InstantDeliveryProvider::SERVICE);
            });

        $orders = $scoped()
            ->with(['shipment', 'branch'])
            ->where('payment_status', 'paid')
            ->whereIn('order_status', [OrderStatus::Processing, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Completed])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('order_number', 'like', $term)
                    ->orWhere('recipient_name', 'like', $term)
                    ->orWhereHas('shipment', fn ($s) => $s->where('tracking_number', 'like', $term)));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('order_status', $request->string('status')))
            ->when($request->filled('shipment'), fn ($q) => match ($request->string('shipment')->value()) {
                'pending' => $q->whereDoesntHave('shipment'),
                'shipped' => $q->whereHas('shipment'),
                default => $q,
            })
            ->latest('placed_at')
            ->paginate(25)
            ->withQueryString();

        $counts = [
            'pending' => $scoped()->where('payment_status', 'paid')->whereIn('order_status', [OrderStatus::Processing, OrderStatus::ReadyToShip])->whereDoesntHave('shipment')->count(),
            'shipped' => $scoped()->where('payment_status', 'paid')->whereHas('shipment')->count(),
        ];

        return view('admin.shipments.index', ['orders' => $orders, 'counts' => $counts]);
    }

    public function history(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());
        $user = $request->user();

        $shipments = Shipment::query()
            ->with(['order', 'branch', 'trackingHistories.actor'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($user?->isPurbalinggaAdmin(), fn ($q) => $q->where('provider', '!=', 'planet-shoes-instant'))
            ->when($request->filled('type'), fn ($q) => match ($request->string('type')->value()) {
                'instant' => $q->where('provider', 'planet-shoes-instant'),
                'regular' => $q->where('provider', '!=', 'planet-shoes-instant'),
                default => $q,
            })
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.shipments.history', ['shipments' => $shipments]);
    }
}
