<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PaymentProof;
use App\Services\Member\LoyaltyPointService;
use App\Services\Orders\OrderCancellationService;
use App\Services\Payment\PaymentService;
use App\Support\WhatsAppNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderStatusController extends Controller
{
    use RendersStorefrontPage;

    public function show(Request $request, Order $order): Response
    {
        $this->authorizeOrderAccess($request, $order);

        $order->load([
            'customer',
            'items.variant.product.images',
            'items.variant.product.category',
            'payments.proofs',
            'payments.paymentMethod',
            'shipment.trackingHistories',
            'histories.actor',
        ]);

        $loyalty = app(LoyaltyPointService::class);
        $earnedPoints = $loyalty->earnedPointsForOrder($order);
        $earnedPointsReversed = $loyalty->isEarnedPointsReversedForOrder($order);
        $paymentService = app(PaymentService::class);

        return $this->renderStorefront('orders.show', 'order', $request, [
            'order' => $order,
            'availableMethods' => $paymentService->availableMethods(),
            'manualMethods' => $paymentService->activeManualMethods()->keyBy('code'),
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
        $data = $request->validate(['method' => ['required', 'string', 'max:48']]);

        try {
            $payments->start($order, $data['method']);
        } catch (\DomainException|\RuntimeException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->route('order.status', $order)->with('success', 'Instruksi pembayaran tersedia.');
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrderAccess($request, $order);

        $result = app(OrderCancellationService::class)->cancel($order, null, 'Dibatalkan oleh pelanggan.');

        if (! $result['ok']) {
            return back()->withErrors(['cancel' => $result['message']]);
        }

        return redirect()->route('order.status', $order)->with('success', 'Pesanan berhasil dibatalkan.');
    }

    public function uploadProof(Request $request, Order $order, PaymentService $payments): RedirectResponse
    {
        $this->authorizeOrderAccess($request, $order);

        $data = $request->validate([
            'payment_id' => ['required', 'integer', 'exists:payments,id'],
            'proof' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'sender_name' => ['required', 'string', 'max:120'],
            'sender_provider' => ['required', 'string', 'max:120'],
            'payer_whatsapp' => ['required', 'string', 'max:32', function (string $attribute, mixed $value, \Closure $fail) {
                if (WhatsAppNumber::normalizeIndonesian((string) $value) === null) {
                    $fail('Nomor WhatsApp tidak valid. Gunakan format Indonesia, contoh 6281234567890.');
                }
            }],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'proof.image' => 'Bukti pembayaran harus berupa gambar JPG, JPEG, PNG, atau WebP.',
            'proof.mimes' => 'Format bukti pembayaran yang diterima hanya JPG, JPEG, PNG, atau WebP.',
            'proof.max' => 'Ukuran bukti pembayaran maksimal 5 MB.',
            'sender_name.required' => 'Isi nama pemilik rekening atau e-wallet pengirim.',
            'sender_provider.required' => 'Isi nama bank atau e-wallet yang digunakan untuk membayar.',
            'payer_whatsapp.required' => 'Isi nomor WhatsApp pembayar.',
            'payer_whatsapp.max' => 'Nomor WhatsApp terlalu panjang.',
        ], [
            'sender_name' => 'nama pengirim',
            'sender_provider' => 'bank atau e-wallet pengirim',
            'payer_whatsapp' => 'nomor WhatsApp pembayar',
        ]);

        $payment = $order->payments()->whereKey($data['payment_id'])->firstOrFail();

        try {
            $payments->uploadProof(
                $order,
                $payment,
                $request->file('proof'),
                senderName: $data['sender_name'],
                senderProvider: $data['sender_provider'],
                note: $data['note'] ?? null,
                customerId: $request->user('customer')?->id,
                payerWhatsapp: WhatsAppNumber::normalizeIndonesian($data['payer_whatsapp']),
            );
        } catch (\DomainException $exception) {
            return back()->withErrors(['proof' => $exception->getMessage()]);
        }

        return back()->with('success', 'Bukti pembayaran terkirim dan menunggu verifikasi admin.');
    }

    /**
     * Customer downloads one of their own historical payment proofs.
     */
    public function viewProof(Request $request, Order $order, PaymentProof $proof): StreamedResponse
    {
        $this->authorizeOrderAccess($request, $order);
        abort_unless((int) $proof->order_id === (int) $order->id, 404);
        abort_unless($proof->isPreviewable(), 404);

        $disk = Storage::disk($proof->diskName());
        abort_unless($disk->exists($proof->storage_path), 404);

        // Trust the stored bytes: only an allow-listed raster image may be
        // rendered inline, never a tampered database MIME or file body.
        $actualMime = $disk->mimeType($proof->storage_path);
        abort_unless(is_string($actualMime) && array_key_exists($actualMime, PaymentProof::PREVIEW_MIMES), 404);
        $mime = $actualMime;

        return $disk->response($proof->storage_path, 'bukti-pembayaran-'.$proof->id.'.'.PaymentProof::PREVIEW_MIMES[$mime], [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Serve CMS-uploaded QRIS image stored on private disk so it stays untouched
     * and never needs direct symlinks.
     */
    public function qrisImage(string $code): StreamedResponse
    {
        $method = PaymentMethod::query()->where('code', $code)->where('type', PaymentMethod::TYPE_QRIS)->firstOrFail();
        abort_unless($method->qris_image_path, 404);

        if ($method->qris_image_disk === 'local') {
            $disk = Storage::disk('local');
            abort_unless($disk->exists($method->qris_image_path), 404);

            return $disk->response($method->qris_image_path, 'qris-planet-shoes.'.pathinfo($method->qris_image_path, PATHINFO_EXTENSION), [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=3600',
            ]);
        }

        $fullPath = public_path(ltrim($method->qris_image_path, '/'));
        abort_unless(is_file($fullPath), 404);

        return response()->stream(function () use ($fullPath) {
            readfile($fullPath);
        }, 200, [
            'Content-Type' => mime_content_type($fullPath) ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
