<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Services\Branch\BranchScope;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $branchId = $this->scope->activeBranchId($request, $request->user());

        return view('admin.reports.index', [
            'from' => $from, 'to' => $to,
            'summary' => $this->summary($from, $to, $branchId),
            'statusCounts' => $this->statusCounts($from, $to, $branchId),
            'paymentCounts' => $this->paymentCounts($from, $to, $branchId),
            'branchBreakdown' => $branchId === null ? $this->branchBreakdown($from, $to) : collect(),
            'topProducts' => $this->topProducts($from, $to, $branchId),
            'stock' => ProductVariant::query()
                ->whereHas('product')
                ->with(['product', 'inventory'])
                ->when($branchId !== null, fn ($q) => $q->forBranch($branchId))
                ->orderBy('sku')->limit(100)->get(),
            'transactions' => $this->revenueQuery($from, $to, $branchId)->with('branch')->latest('placed_at')->paginate(25)->withQueryString(),
            'totals' => $this->revenueQuery($from, $to, $branchId)->selectRaw('sum(subtotal) as subtotal, sum(discount_total) as discount_total, sum(shipping_cost) as shipping_cost, sum(grand_total) as grand_total')->first(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $branchId = $this->scope->activeBranchId($request, $request->user());
        $summary = $this->summary($from, $to, $branchId);
        $top = $this->topProducts($from, $to, $branchId);

        return response()->streamDownload(function () use ($from, $to, $summary, $top, $request, $branchId) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens Indonesian text correctly.
            fputcsv($out, ['Laporan Planet Shoes']);
            fputcsv($out, ['Periode', $from->toDateString(), $to->toDateString()]);
            fputcsv($out, ['Cabang', $request->user() && $branchId === null ? 'Semua cabang' : (optional($this->scope->activeBranch($request, $request->user()))->name ?? '—')]);
            fputcsv($out, ['Definisi omzet', 'Order dengan pembayaran paid dan status bukan cancelled; grand_total.']);
            fputcsv($out, []);
            fputcsv($out, ['Metrik', 'Nilai']);
            foreach ($summary as $label => $value) {
                fputcsv($out, Csv::safeRow([$label, $value]));
            }
            fputcsv($out, []);
            fputcsv($out, ['Produk', 'SKU', 'Qty terjual', 'Omzet']);
            foreach ($top as $row) {
                fputcsv($out, Csv::safeRow([$row->product_name, $row->sku, $row->quantity, $row->revenue]));
            }
            fclose($out);
        }, 'laporan-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();

        return [$from, $to];
    }

    private function revenueQuery($from, $to, ?int $branchId = null): Builder
    {
        return Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('payment_status', PaymentStatus::Paid)
            ->where('order_status', '!=', OrderStatus::Cancelled)
            ->whereBetween('placed_at', [$from, $to]);
    }

    private function summary($from, $to, ?int $branchId = null): array
    {
        $revenue = (float) $this->revenueQuery($from, $to, $branchId)->sum('grand_total');
        $paid = $this->revenueQuery($from, $to, $branchId)->count();
        $all = Order::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->whereBetween('placed_at', [$from, $to])->count();

        return [
            'Total order' => $all,
            'Order lunas' => $paid,
            'Omzet (paid, non-cancelled)' => number_format($revenue, 0, ',', '.'),
            'Rata-rata nilai order lunas' => $paid ? number_format($revenue / $paid, 0, ',', '.') : '0',
            'Order dibatalkan' => Order::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('order_status', OrderStatus::Cancelled)->whereBetween('placed_at', [$from, $to])->count(),
        ];
    }

    private function statusCounts($from, $to, ?int $branchId = null): array
    {
        return Order::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('placed_at', [$from, $to])
            ->selectRaw('order_status, count(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status')
            ->all();
    }

    private function paymentCounts($from, $to, ?int $branchId = null): array
    {
        return Payment::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('status, count(*) as total, sum(amount) as amount')
            ->groupBy('status')
            ->get()
            ->keyBy(fn ($row) => $row->status instanceof PaymentStatus ? $row->status->value : (string) $row->status)
            ->all();
    }

    private function branchBreakdown($from, $to)
    {
        return Order::query()
            ->join('branches', 'branches.id', '=', 'orders.branch_id')
            ->where('orders.payment_status', PaymentStatus::Paid)
            ->where('orders.order_status', '!=', OrderStatus::Cancelled)
            ->whereBetween('orders.placed_at', [$from, $to])
            ->selectRaw('branches.name as branch_name, count(orders.id) as paid_orders, sum(orders.grand_total) as revenue')
            ->groupBy('branches.id', 'branches.name')
            ->orderByDesc('revenue')
            ->get();
    }

    private function topProducts($from, $to, ?int $branchId = null)
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->when($branchId !== null, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->where('orders.payment_status', PaymentStatus::Paid)
            ->where('orders.order_status', '!=', OrderStatus::Cancelled)
            ->whereBetween('orders.placed_at', [$from, $to])
            ->selectRaw('order_items.product_name, order_items.sku, sum(order_items.quantity) as quantity, sum(order_items.line_total) as revenue')
            ->groupBy('order_items.product_name', 'order_items.sku')
            ->orderByDesc('quantity')
            ->limit(20)
            ->get();
    }
}
