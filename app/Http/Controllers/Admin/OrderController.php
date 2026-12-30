<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Branch\BranchScope;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Notifications\CustomerNotificationService;
use App\Services\Orders\OrderCancellationService;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());

        $orders = $this->filtered($request)->withSum('items', 'quantity')->paginate(25)->withQueryString();

        $counts = Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('order_status, count(*) as total')->groupBy('order_status')->pluck('total', 'order_status');

        return view('admin.orders.index', ['orders' => $orders, 'counts' => $counts]);
    }

    private function filtered(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        $branchId = $this->scope->activeBranchId($request, $request->user());

        return Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('order_number', 'like', $term)->orWhere('recipient_name', 'like', $term)->orWhere('recipient_phone', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('order_status', $request->string('status')))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->string('payment_status')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('placed_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('placed_at', '<=', $request->date('to')))
            ->latest('placed_at');
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request);

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Nomor pesanan', 'Cabang', 'Tanggal', 'Total', 'Pembayaran', 'Status']);
            foreach ($query->with('branch')->cursor() as $order) {
                fputcsv($output, Csv::safeRow([$order->order_number, $order->branch?->name ?? '-', $order->placed_at->toDateTimeString(), $order->grand_total, $order->payment_status->value, $order->order_status->value]));
            }
            fclose($output);
        }, 'pesanan.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, Order $order): View
    {
        $this->scope->authorize($request->user(), $order->branch_id);

        $order->load(['items', 'payments', 'shipment', 'histories', 'usages.promotion', 'branch']);

        return view('admin.orders.show', ['order' => $order]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $this->scope->authorize($request->user(), $order->branch_id);

        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_column(OrderStatus::cases(), 'value'))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $next = OrderStatus::from($data['status']);

        // Cancellation goes through the domain service so order + payment
        // statuses stay consistent (a cancelled order must not keep a
        // "Menunggu pembayaran" payment badge).
        if ($next === OrderStatus::Cancelled) {
            $result = app(OrderCancellationService::class)->cancel($order, $request->user(), $data['note'] ?? null);

            if (! $result['ok']) {
                return back()->withErrors(['status' => $result['message']]);
            }

            return back()->with('success', 'Pesanan dibatalkan dan status pembayaran diselaraskan.');
        }

        $error = DB::transaction(function () use ($order, $next, $data, $request) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->order_status->canTransitionTo($next) || ($next !== OrderStatus::Cancelled && ! $locked->isPaid())) {
                return 'Transisi status tidak diizinkan sebelum pembayaran terverifikasi.';
            }
            if ($next === OrderStatus::Shipped && ! $locked->shipment?->tracking_number
                && ($locked->shipping_provider ?? '') !== 'planet-shoes-instant') {
                return 'Simpan nomor resi terlebih dahulu.';
            }
            $from = $locked->order_status;
            $locked->update(['order_status' => $next]);
            $locked->histories()->create(['from_status' => $from->value, 'to_status' => $next->value, 'note' => $data['note'] ?? null, 'changed_by' => $request->user()->id]);

            return null;
        });
        if ($error) {
            return back()->withErrors(['status' => $error]);
        }

        $freshOrder = $order->fresh();
        app(OrderEmailNotifier::class)->statusChanged($freshOrder, $next, $data['note'] ?? null);

        try {
            app(CustomerNotificationService::class)->notifyOrderStatus($freshOrder, $next, $data['note'] ?? null);
        } catch (\Throwable) {
            // In-app notification failure never blocks status updates.
        }

        return back()->with('success', 'Status pesanan diperbarui.');
    }

    public function updateShipment(Request $request, Order $order): RedirectResponse
    {
        $this->scope->authorize($request->user(), $order->branch_id);

        $isInstant = ($order->shipping_provider ?? '') === 'planet-shoes-instant';

        $data = $request->validate([
            'provider' => ['required', 'string', 'max:100'],
            'service' => ['required', 'string', 'max:100'],
            // Internal Instant Planet Shoes has no carrier waybill; admin records
            // dispatch/delivery manually instead.
            'tracking_number' => [$isInstant ? 'nullable' : 'required', 'string', 'max:100'],
            'shipped_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $saved = DB::transaction(function () use ($order, $data, $request) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->isPaid() || ! in_array($locked->order_status, [OrderStatus::ReadyToShip, OrderStatus::Shipped], true)) {
                return false;
            }
            Shipment::updateOrCreate(['order_id' => $locked->id], $data + ['branch_id' => $locked->branch_id, 'shipped_at' => $data['shipped_at'] ?? $locked->shipment?->shipped_at ?? now()]);
            $from = $locked->order_status;
            if ($from === OrderStatus::ReadyToShip) {
                $locked->update(['order_status' => OrderStatus::Shipped]);
            }
            $note = filled($data['tracking_number'] ?? null)
                ? 'Resi '.$data['tracking_number'].' diinput admin.'
                : 'Pengiriman internal Instant Planet Shoes dicatat admin.';
            $locked->histories()->create(['from_status' => $from->value, 'to_status' => OrderStatus::Shipped->value, 'note' => $note, 'changed_by' => $request->user()->id]);

            return true;
        });
        if (! $saved) {
            return back()->withErrors(['tracking_number' => 'Resi hanya dapat disimpan pada pesanan lunas yang siap dikirim atau telah dikirim.']);
        }

        $shipment = $order->fresh()->shipment;
        app(OrderEmailNotifier::class)->shipped(
            $order->fresh(),
            $data['provider'] ?? null,
            $shipment?->tracking_number,
        );

        return back()->with('success', 'Data pengiriman disimpan.');
    }
}
