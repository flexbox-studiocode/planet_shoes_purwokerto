<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\Order;
use App\Services\Member\LoyaltyPointService;
use App\Services\Orders\OrderCancellationService;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class OrderStatusController extends Controller
{
    use RendersStorefrontPage;

    public function show(Request $request, Order $order): Response
    {
        $this->authorizeOrderAccess($request, $order);

        $order->load(['customer', 'items.variant.product.images', 'items.variant.product.category', 'payments', 'shipment.trackingHistories', 'histories']);

        $loyalty = app(LoyaltyPointService::class);
        $earnedPoints = $loyalty->earnedPointsForOrder($order);
        $earnedPointsReversed = $loyalty->isEarnedPointsReversedForOrder($order);

        return $this->renderStorefront('orders.show', 'order', $request, [
            'order' => $order,
            'availableMethods' => app(PaymentService::class)->availableMethods(),
            'earnedPoints' => $earnedPoints,
            'earnedPointsReversed' => $earnedPointsReversed,
            'customerPointsBalance' => (int) ($order->customer?->membership_points ?? 0),
        ]);
    }

    /**
     * A logged-in customer may only open orders that belong to them. Guest orders
     * (customer_id null) stay reachable via the unguessable access_token so guest
     * checkout keeps working without requiring login.
     */
    private function authorizeOrderAccess(Request $request, Order $order): void
    {
        $customer = $request->user('customer');

        if ($customer && $order->customer_id && (int) $order->customer_id !== (int) $customer->id) {
            abort(404);
        }
    }

    public function choosePayment(Request $request, Order $order, PaymentService $payments): RedirectResponse
    {
        $this->authorizeOrderAccess($request, $order);
        $data = $request->validate(['method' => ['required', 'string', 'max:32']]);

        try {
            $payments->start($order, $data['method']);
        } catch (\DomainException|\RuntimeException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->route('order.status', $order)->with('success', 'Instruksi pembayaran tersedia.');
    }

    /**
     * Customer cancels an unpaid order. Uses the same domain service as the
     * admin path so order + payment statuses stay consistent. Refuses paid
     * orders (use the refund flow) and completed/cancelled orders.
     */
    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrderAccess($request, $order);

        $result = app(OrderCancellationService::class)->cancel($order, null, 'Dibatalkan oleh pelanggan.');

        if (! $result['ok']) {
            return back()->withErrors(['cancel' => $result['message']]);
        }

        return redirect()->route('order.status', $order)->with('success', 'Pesanan berhasil dibatalkan.');
    }

    public function uploadProof(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrderAccess($request, $order);
        $data = $request->validate([
            'payment_id' => ['required', 'integer', 'exists:payments,id'],
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        abort_unless(
            $order->payment_status === PaymentStatus::Pending
            && $order->order_status === OrderStatus::PendingPayment,
            409,
        );

        $payment = $order->payments()->whereKey($data['payment_id'])->where('provider', 'manual')->where('status', PaymentStatus::Pending)->firstOrFail();
        $path = $request->file('proof')->store('payment-proofs/'.$order->id, 'local');

        if (! $path) {
            return back()->withErrors(['proof' => 'Gagal menyimpan bukti transfer.']);
        }

        if ($payment->proof_path) {
            Storage::disk('local')->delete($payment->proof_path);
        }

        $payment->update([
            'proof_path' => $path,
            'metadata' => array_merge($payment->metadata ?? [], ['proof_uploaded_at' => now()->toIso8601String()]),
        ]);

        return back()->with('success', 'Bukti transfer terkirim dan menunggu verifikasi admin.');
    }
}
