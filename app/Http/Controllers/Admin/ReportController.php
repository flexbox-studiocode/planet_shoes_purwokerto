<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);

        return view('admin.reports.index', [
            'from' => $from, 'to' => $to,
            'summary' => $this->summary($from, $to),
            'statusCounts' => $this->statusCounts($from, $to),
            'topProducts' => $this->topProducts($from, $to),
            'stock' => ProductVariant::query()->with(['product', 'inventory'])->orderBy('sku')->limit(100)->get(),
            'transactions' => $this->revenueQuery($from, $to)->latest('placed_at')->paginate(25)->withQueryString(),
            'totals' => $this->revenueQuery($from, $to)->selectRaw('sum(subtotal) as subtotal, sum(discount_total) as discount_total, sum(shipping_cost) as shipping_cost, sum(grand_total) as grand_total')->first(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $summary = $this->summary($from, $to);
        $top = $this->topProducts($from, $to);

        return response()->streamDownload(function () use ($from, $to, $summary, $top) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens Indonesian text correctly.
            fputcsv($out, ['Laporan Planet Shoes']);
            fputcsv($out, ['Periode', $from->toDateString(), $to->toDateString()]);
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

    private function revenueQuery($from, $to): Builder
    {
        return Order::query()
            ->where('payment_status', PaymentStatus::Paid)
            ->where('order_status', '!=', OrderStatus::Cancelled)
            ->whereBetween('placed_at', [$from, $to]);
    }

    private function summary($from, $to): array
    {
        $revenue = (float) $this->revenueQuery($from, $to)->sum('grand_total');
        $paid = $this->revenueQuery($from, $to)->count();
        $all = Order::whereBetween('placed_at', [$from, $to])->count();

        return [
            'Total order' => $all,
            'Order lunas' => $paid,
            'Omzet (paid, non-cancelled)' => number_format($revenue, 0, ',', '.'),
            'Rata-rata nilai order lunas' => $paid ? number_format($revenue / $paid, 0, ',', '.') : '0',
            'Order dibatalkan' => Order::where('order_status', OrderStatus::Cancelled)->whereBetween('placed_at', [$from, $to])->count(),
        ];
    }

    private function statusCounts($from, $to): array
    {
        return Order::query()
            ->whereBetween('placed_at', [$from, $to])
            ->selectRaw('order_status, count(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status')
            ->all();
    }

    private function topProducts($from, $to)
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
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
