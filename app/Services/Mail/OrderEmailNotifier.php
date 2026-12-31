<?php

namespace App\Services\Mail;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Member\LoyaltyPointService;
use App\Support\EmailUrl;
use App\Support\Money;
use Illuminate\Support\Facades\Log;

/**
 * Semua notifikasi email pesanan untuk pelanggan yang login.
 *
 * - Pesanan tamu (customer_id null) tidak punya alamat email tersimpan, jadi
 *   tidak ada email yang dikirim.
 * - Kegagalan email tidak pernah melempar exception ke alur bisnis.
 */
class OrderEmailNotifier
{
    public function __construct(private readonly BrevoMailService $mail) {}

    public function orderCreated(Order $order): void
    {
        $this->safe(function () use ($order) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $order->loadMissing('items');

            $this->mail->queue('order-created', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'branchName' => $order->branchName(),
                'branchAddress' => $order->branch?->address,
                'branchWhatsapp' => $order->branch?->whatsapp,
                'placedAt' => $order->placed_at?->copy()->locale('id')->translatedFormat('j F Y H:i') ?? now()->locale('id')->translatedFormat('j F Y H:i'),
                'grandTotal' => Money::rupiahFromAmount($order->grand_total),
                'paymentStatus' => $order->payment_status instanceof PaymentStatus
                    ? $order->payment_status->label()
                    : PaymentStatus::from((string) $order->payment_status)->label(),
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->product_name,
                    'qty' => $item->quantity,
                    'lineTotal' => Money::rupiahFromAmount($item->line_total),
                ])->all(),
                'statusUrl' => EmailUrl::route('order.status', ['order' => $order->access_token]),
            ], $customer->email, 'Pesanan '.$order->order_number.' Berhasil Dibuat', $customer->name);
        });
    }

    public function paymentSuccess(Order $order, ?string $method = null, ?string $amount = null): void
    {
        $this->safe(function () use ($order, $method, $amount) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $pointsEarned = app(LoyaltyPointService::class)->earnedPointsForOrder($order);
            $freshCustomer = $customer->fresh();
            $subjectSuffix = $pointsEarned > 0
                ? ' (+'.number_format($pointsEarned, 0, ',', '.').' Poin!)'
                : '';

            $this->mail->queue('payment-success', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'method' => $method ?: ($order->payment_method ?: 'Transfer'),
                'amount' => $amount ?: Money::rupiahFromAmount($order->grand_total),
                'paidAt' => now()->locale('id')->translatedFormat('j F Y H:i'),
                'pointsEarned' => $pointsEarned,
                'pointsBalance' => (int) ($freshCustomer?->membership_points ?? $customer->membership_points ?? 0),
                'memberUrl' => EmailUrl::route('customer.profile').'#member',
                'statusUrl' => EmailUrl::route('order.status', ['order' => $order->access_token]),
            ], $customer->email, 'Pembayaran Pesanan '.$order->order_number.' Berhasil'.$subjectSuffix, $customer->name);
        });
    }

    public function paymentFailed(Order $order, string $reason = 'Pembayaran tidak berhasil atau kedaluwarsa.'): void
    {
        $this->safe(function () use ($order, $reason) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $this->mail->queue('payment-failed', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'method' => $order->payment_method ?: 'Transfer',
                'reason' => $reason,
                'statusUrl' => EmailUrl::route('order.status', ['order' => $order->access_token]),
            ], $customer->email, 'Pembayaran Pesanan '.$order->order_number.' Gagal', $customer->name);
        });
    }

    public function statusChanged(Order $order, OrderStatus $newStatus, ?string $note = null): void
    {
        $this->safe(function () use ($order, $newStatus, $note) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $this->mail->queue('order-status', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'newStatus' => $newStatus->label(),
                'note' => $note,
                'statusUrl' => EmailUrl::route('order.status', ['order' => $order->access_token]),
            ], $customer->email, 'Status Pesanan '.$order->order_number.' Diperbarui', $customer->name);
        });
    }

    public function shipped(Order $order, ?string $courier = null, ?string $trackingNumber = null, ?string $trackingUrl = null): void
    {
        $this->safe(function () use ($order, $courier, $trackingNumber, $trackingUrl) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $this->mail->queue('order-shipped', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'branchName' => $order->branchName(),
                'branchAddress' => $order->branch?->address,
                'courier' => $courier ?: ($order->shipping_service ?: 'Kurir'),
                'trackingNumber' => $trackingNumber ?: '-',
                'trackingUrl' => EmailUrl::external($trackingUrl),
                'shippedAt' => now()->locale('id')->translatedFormat('j F Y H:i'),
            ], $customer->email, 'Pesanan '.$order->order_number.' Sudah Dikirim', $customer->name);
        });
    }

    public function orderCancelled(Order $order, string $reason): void
    {
        $this->safe(function () use ($order, $reason) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $order->loadMissing('items');

            $this->mail->queue('order-cancelled', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'reason' => $reason,
                'statusUrl' => EmailUrl::route('order.status', ['order' => $order->access_token]),
            ], $customer->email, 'Pesanan '.$order->order_number.' Dibatalkan', $customer->name);
        });
    }

    public function paymentReminder(Order $order, int $hoursRemaining): void
    {
        $this->safe(function () use ($order, $hoursRemaining) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $this->mail->queue('order-status', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'newStatus' => 'Pengingat pembayaran',
                'note' => "Sisa waktu pembayaran pesanan Anda sekitar {$hoursRemaining} jam lagi. Segera selesaikan pembayaran sebesar ".Money::rupiahFromAmount($order->grand_total).' dan unggah bukti pembayaran agar reservasi stok tetap aman.',
                'statusUrl' => EmailUrl::route('order.status', ['order' => $order->access_token]),
            ], $customer->email, 'Pengingat Pembayaran Pesanan '.$order->order_number.' ('.$hoursRemaining.' Jam Tersisa)', $customer->name);
        });
    }

    public function paymentExpired(Order $order): void
    {
        $this->safe(function () use ($order) {
            $customer = $order->customer;
            if (! $customer || ! $customer->email) {
                return;
            }

            $this->mail->queue('order-cancelled', [
                'name' => $customer->name,
                'orderNumber' => $order->order_number,
                'reason' => 'Batas waktu pembayaran 12 jam telah berakhir sehingga pesanan otomatis kedaluwarsa dan stok dilepas kembali.',
                'statusUrl' => EmailUrl::route('order.status', ['order' => $order->access_token]),
            ], $customer->email, 'Pesanan '.$order->order_number.' Kedaluwarsa', $customer->name);
        });
    }

    private function safe(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            Log::warning('Gagal mengantri email pesanan', ['error' => class_basename($exception)]);
        }
    }
}
