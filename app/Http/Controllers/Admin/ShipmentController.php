<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Audit\AuditLogService;
use App\Services\Branch\BranchScope;
use App\Services\Shipping\BiteshipShipmentService;
use App\Services\Shipping\InstantDeliveryProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(['regular', 'instant', 'failed'])],
            'courier' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(array_keys(Shipment::STATUS_GROUPS))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        // Every query in this page (list, stats, courier options) starts from
        // the same branch-scoped base. Purbalingga never sees Instant rows.
        $scoped = fn () => Shipment::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($user?->isPurbalinggaAdmin(), fn ($q) => $q->where('provider', '!=', 'planet-shoes-instant'));

        $shipments = $scoped()
            ->with(['order.customer', 'branch', 'trackingHistories', 'apiLogs'])
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters) {
                $term = '%'.trim($filters['q']).'%';
                $query->where(function ($q) use ($term) {
                    $q->where('tracking_number', 'like', $term)
                        ->orWhere('waybill_id', 'like', $term)
                        ->orWhere('courier_name', 'like', $term)
                        ->orWhere('assigned_courier_name', 'like', $term)
                        ->orWhere('assigned_courier_phone', 'like', $term)
                        ->orWhereHas('order', fn ($order) => $order
                            ->where('order_number', 'like', $term)
                            ->orWhere('recipient_name', 'like', $term)
                            ->orWhere('recipient_phone', 'like', $term)
                            ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $term)));
                });
            })
            ->when(filled($filters['type'] ?? null), fn ($q) => match ($filters['type']) {
                'instant' => $q->where(function ($inner) {
                    $inner->where('provider', 'planet-shoes-instant')
                        ->orWhere('service', InstantDeliveryProvider::SERVICE);
                }),
                'regular' => $q->where('provider', '!=', 'planet-shoes-instant')
                    ->where(fn ($inner) => $inner->whereNull('service')->orWhere('service', '!=', InstantDeliveryProvider::SERVICE)),
                'failed' => $q->where('creation_status', Shipment::CREATION_FAILED),
                default => $q,
            })
            ->when(filled($filters['courier'] ?? null), function ($q) use ($filters) {
                $courier = $filters['courier'];
                $q->where(fn ($inner) => $inner
                    ->where('courier_name', $courier)
                    ->orWhere('provider', $courier)
                    ->orWhere('courier_code', $courier));
            })
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->inStatusGroup($filters['status']))
            ->when(filled($filters['date_from'] ?? null), fn ($q) => $q->whereDate('updated_at', '>=', $filters['date_from']))
            ->when(filled($filters['date_to'] ?? null), fn ($q) => $q->whereDate('updated_at', '<=', $filters['date_to']))
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        $stats = ['total' => $scoped()->count()];
        foreach (array_keys(Shipment::STATUS_GROUPS) as $group) {
            $stats[$group] = $scoped()->inStatusGroup($group)->count();
        }

        $courierOptions = $scoped()
            ->get(['provider', 'courier_name', 'courier_code'])
            ->flatMap(fn (Shipment $shipment) => array_filter([
                $shipment->courier_name,
                $shipment->provider,
                $shipment->courier_code,
            ]))
            ->unique()
            ->sort()
            ->values();

        return view('admin.shipments.history', [
            'shipments' => $shipments,
            'stats' => $stats,
            'courierOptions' => $courierOptions,
            'filters' => $filters,
        ]);
    }

    public function historyShow(Request $request, Shipment $shipment): View
    {
        $this->scope->authorize($request->user(), $shipment->branch_id ?? $shipment->order?->branch_id);

        if ($request->user()?->isPurbalinggaAdmin() && $shipment->isInstant()) {
            abort(403, 'Admin Purbalingga tidak dapat mengakses pengiriman Instant Planet Shoes.');
        }

        $shipment->load(['order.customer', 'order.items', 'branch', 'trackingHistories.actor', 'apiLogs']);

        return view('admin.shipments.history-show', [
            'shipment' => $shipment,
            'order' => $shipment->order,
        ]);
    }

    /**
     * Safely retry creating a Biteship shipment for a paid order.
     * Strictly idempotent: never creates duplicate Biteship orders.
     */
    public function retry(Request $request, Order $order, BiteshipShipmentService $biteship, AuditLogService $audit): RedirectResponse
    {
        $this->scope->authorize($request->user(), $order->branch_id);

        if (! $order->isPaid()) {
            return back()->withErrors(['shipment' => 'Pesanan belum lunas; pengiriman belum dapat dibuat.']);
        }

        $result = $biteship->ensureShipmentForOrder($order);

        $audit->record(
            action: 'shipment.retry_requested',
            auditable: $result['shipment'] ?? $order,
            actor: $request->user(),
            branchId: $order->branch_id ? (int) $order->branch_id : null,
            source: 'admin',
            metadata: [
                'order_number' => $order->order_number,
                'created' => $result['created'],
                'error' => $result['error'],
            ],
        );

        if ($result['error']) {
            return back()->withErrors(['shipment' => 'Retry pengiriman gagal: '.$result['error']]);
        }

        return back()->with('success', $result['created']
            ? 'Pengiriman Biteship berhasil dibuat.'
            : 'Pengiriman sudah terdaftar (tidak ada duplikat dibuat).');
    }

    /**
     * Sync tracking status from Biteship for an existing shipment.
     */
    public function sync(Request $request, Shipment $shipment, BiteshipShipmentService $biteship): RedirectResponse
    {
        $this->scope->authorize($request->user(), $shipment->branch_id ?? $shipment->order?->branch_id);

        $result = $biteship->syncTracking($shipment);

        if (! $result['updated']) {
            return back()->withErrors(['shipment' => $result['error'] ?? 'Tracking gagal disinkronkan.']);
        }

        return back()->with('success', 'Status tracking berhasil disinkronkan dari Biteship.');
    }
}
