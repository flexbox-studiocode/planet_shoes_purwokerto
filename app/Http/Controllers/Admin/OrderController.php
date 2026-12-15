<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::query()
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('order_number', 'like', $term)->orWhere('recipient_name', 'like', $term)->orWhere('recipient_phone', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('order_status', $request->string('status')))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->string('payment_status')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('placed_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('placed_at', '<=', $request->date('to')))
            ->latest('placed_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.orders.index', ['orders' => $orders]);
    }

    public function show(Order $order): View
    {
        $order->load(['items', 'payments', 'shipment', 'histories', 'usages.promotion']);

        return view('admin.orders.show', ['order' => $order]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_column(OrderStatus::cases(), 'value'))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $next = OrderStatus::from($data['status']);

        if (! $order->order_status->canTransitionTo($next)) {
            return back()->withErrors(['status' => 'Transisi status dari '.$order->order_status->label().' ke '.$next->label().' tidak diizinkan.']);
        }

        $from = $order->order_status;
        $order->update(['order_status' => $next]);
        $order->histories()->create([
            'from_status' => $from->value,
            'to_status' => $next->value,
            'note' => $data['note'] ?? null,
            'changed_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Status pesanan diperbarui.');
    }

    public function updateShipment(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'max:100'],
            'service' => ['required', 'string', 'max:100'],
            'tracking_number' => ['required', 'string', 'max:100'],
            'shipped_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        Shipment::updateOrCreate(['order_id' => $order->id], $data + ['shipped_at' => $data['shipped_at'] ?? now()]);

        if ($order->order_status->canTransitionTo(OrderStatus::Shipped)) {
            $from = $order->order_status;
            $order->update(['order_status' => OrderStatus::Shipped]);
            $order->histories()->create([
                'from_status' => $from->value,
                'to_status' => OrderStatus::Shipped->value,
                'note' => 'Resi '.$data['tracking_number'].' diinput admin.',
                'changed_by' => $request->user()->id,
            ]);
        }

        return back()->with('success', 'Data pengiriman disimpan.');
    }
}
