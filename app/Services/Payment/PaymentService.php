<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Member\LoyaltyPointService;
use App\Services\Shipping\BiteshipShipmentService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly OrderEmailNotifier $emails,
    ) {}

    /**
     * @return array<string, string> method key => label
     */
    public function availableMethods(): array
    {
        $methods = [];

        if (config('payment.doit.enabled') && filled(config('payment.doit.api_key'))) {
            try {
                foreach (app(DoitPaymentGateway::class)->methods() as $method) {
                    if (($method['within_limits'] ?? true) !== true) {
                        continue;
                    }
                    $key = ($method['rail'] ?? '') === 'va'
                        ? 'doit_va_'.($method['bank'] ?? $method['code'] ?? 'default')
                        : 'doit_qris';
                    $methods[$key] = (string) ($method['label'] ?? $method['code'] ?? (($method['rail'] ?? '') === 'va' ? 'Virtual Account' : 'QRIS'));
                }
            } catch (Throwable) {
                // Hide unavailable provider methods; never invent active methods.
            }
        }

        if ($this->manualConfigured()) {
            $methods['manual'] = 'Transfer manual';
        }

        if (app()->environment(['local', 'testing']) && config('payment.mock.enabled', true)) {
            $methods['mock'] = 'Simulasi pembayaran (DEVELOPMENT)';
        }

        return $methods;
    }

    public function start(Order $order, string $method): Payment
    {
        if (! array_key_exists($method, $this->availableMethods())) {
            throw new \DomainException('Metode pembayaran tidak tersedia.');
        }

        return DB::transaction(function () use ($order, $method) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->order_status !== OrderStatus::PendingPayment) {
                throw new \DomainException('Pesanan ini tidak dapat menerima pembayaran.');
            }

            if ($locked->payment_status === PaymentStatus::Paid) {
                throw new \DomainException('Pesanan ini sudah lunas.');
            }

            $existing = $locked->payments()
                ->where('status', PaymentStatus::Pending)
                ->where('method', $method)
                ->where(function ($query) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            // Any other pending attempt of the same method is now stale (expired
            // hosted URL, or a fresh method chosen). Mark it expired so it can't
            // be reused and so the CMS reflects reality. History is preserved.
            $locked->payments()
                ->where('status', PaymentStatus::Pending)
                ->where('method', $method)
                ->update(['status' => PaymentStatus::Expired]);

            return match ($method) {
                'manual' => $this->createManual($locked),
                'mock' => $this->createGateway($locked, 'mock', $method, app(MockPaymentGateway::class)),
                'doit_qris' => $this->createGateway($locked, 'doit', $method, app(DoitPaymentGateway::class)),
                default => str_starts_with($method, 'doit_va_')
                    ? $this->createGateway($locked, 'doit', $method, app(DoitPaymentGateway::class))
                    : throw new \DomainException('Metode pembayaran tidak tersedia.'),
            };
        });
    }

    public function manualConfigured(): bool
    {
        return filled(config('payment.manual.bank_name'))
            && filled(config('payment.manual.account_number'))
            && config('payment.manual.bank_name') !== 'Belum dikonfigurasi';
    }

    private function createManual(Order $order): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
            'branch_id' => $order->branch_id,
            'provider' => 'manual',
            'method' => 'manual',
            'amount' => $order->grand_total,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
            'instructions' => sprintf(
                "Transfer tepat %s ke:\n%s\nNo. rekening: %s\na.n. %s\n\nUnggah bukti transfer pada halaman ini. Pesanan diproses setelah admin memverifikasi bukti.",
                Money::rupiah(Money::toCents($order->grand_total)),
                config('payment.manual.bank_name'),
                config('payment.manual.account_number'),
                config('payment.manual.account_holder')
            ),
            'metadata' => ['proof_required' => true],
        ]);
    }

    private function createGateway(Order $order, string $provider, string $method, PaymentGateway $gateway): Payment
    {
        $payment = Payment::create([
            'order_id' => $order->id,
            'branch_id' => $order->branch_id,
            'provider' => $provider,
            'method' => $method,
            'amount' => $order->grand_total,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
            'metadata' => [],
        ]);

        try {
            $result = $gateway->create($payment);
        } catch (\RuntimeException $exception) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'rejection_reason' => app()->environment(['local', 'testing'])
                    ? $exception->getMessage()
                    : 'Pembayaran gagal diproses oleh gateway.',
            ]);
            throw $exception;
        }

        $payment->update([
            'provider_reference' => $result['provider_reference'],
            'instructions' => $result['instructions'] ?? null,
            'expires_at' => $result['expires_at'] ?? null,
            'metadata' => $result['metadata'] ?? [],
        ]);

        return $payment;
    }

    public function approveManual(Payment $payment, User $admin): void
    {
        if ($payment->provider !== 'manual') {
            throw new \DomainException('Hanya pembayaran transfer manual yang dapat disetujui manual.');
        }

        if ($payment->status === PaymentStatus::Paid) {
            return;
        }

        DB::transaction(function () use ($payment, $admin) {
            $payment->update([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            $this->markOrderPaid($payment->order, $admin, 'Pembayaran transfer manual disetujui admin.');
        });

        $order = $payment->order->fresh();
        $this->createShipmentAfterPayment($order);

        // Email setelah transaksi sukses; kegagalan email tidak membatalkan pembayaran.
        $this->emails->paymentSuccess($order, 'Transfer Manual');
    }

    public function rejectManual(Payment $payment, User $admin, string $reason): void
    {
        if ($payment->status === PaymentStatus::Paid) {
            throw new \DomainException('Pembayaran yang sudah lunas tidak dapat ditolak.');
        }

        $payment->update([
            'status' => PaymentStatus::Failed,
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'rejection_reason' => $reason,
        ]);

        if ($payment->order) {
            $this->emails->paymentFailed($payment->order->fresh(), $reason ?: 'Pembayaran ditolak admin.');
        }
    }

    /**
     * Handle a payment provider webhook. Verifies signature, deduplicates on
     * the provider event id, checks the amount, and applies the status.
     */
    public function handleWebhook(string $provider, Request $request): void
    {
        $gateway = match ($provider) {
            'mock' => app()->environment(['local', 'testing']) ? app(MockPaymentGateway::class) : null,
            'doit' => config('payment.doit.enabled') ? app(DoitPaymentGateway::class) : null,
            default => null,
        };

        if (! $gateway) {
            abort(404);
        }

        $event = $gateway->verifyWebhook($request);

        // Non-status events (webhook.test, payment.proof_uploaded, refund.*)
        // are acknowledged with 2xx but never change payment state.
        if (($event['status'] ?? '') === 'ignored') {
            $this->recordNotification(null, $event, 'ignored');

            return;
        }

        // An event type we don't recognise (unknown provider event) is
        // acknowledged safely and logged without touching order state.
        $knownStatuses = ['paid', 'success', 'settlement', 'failed', 'deny', 'expired', 'cancelled', 'cancel', 'refunded', 'pending'];
        if (! in_array(strtolower((string) ($event['status'] ?? '')), $knownStatuses, true)) {
            Log::warning('Webhook pembayaran: status tidak dikenal diabaikan', [
                'provider' => $provider,
                'event_type' => $event['event_type'] ?? null,
                'status' => $event['status'] ?? null,
            ]);
            $this->recordNotification(null, $event, 'unknown_event');

            return;
        }

        // Currency must match what we charged. DOIT only charges IDR, but a
        // webhook that reports another currency is a red flag — record it and
        // never mark paid.
        if (strtoupper((string) ($event['currency'] ?? 'IDR')) !== 'IDR') {
            Log::warning('Webhook pembayaran: mata uang tidak sesuai', [
                'provider' => $provider,
                'currency' => $event['currency'] ?? null,
            ]);
            $this->recordNotification(null, $event, 'currency_mismatch');

            return;
        }

        $reference = $event['reference'] ?: '';

        $payment = Payment::query()
            ->where('provider', $provider)
            ->where('provider_reference', $reference)
            ->first();

        if (! $payment) {
            // Fall back to the DOIT payment id stored in metadata. Cheap
            // lookups only — never scan by a provider-generated event id.
            foreach (array_filter([$event['provider_payment_id'] ?? null, $event['event_id'] ?? null]) as $candidate) {
                $payment = Payment::query()
                    ->where('provider', $provider)
                    ->where('metadata->doit_payment_id', $candidate)
                    ->first();
                if ($payment) {
                    break;
                }
            }
        }

        if (! $payment && $reference !== '') {
            // Last resort: the reference we put in `metadata.order_number` is
            // "<order_number>-<payment_id>". Require matching provider and order_number.
            if (preg_match('/^(.+)-(\d+)$/', $reference, $matches)) {
                $candidatePayment = Payment::query()
                    ->with('order')
                    ->where('provider', $provider)
                    ->find((int) $matches[2]);
                if ($candidatePayment?->order?->order_number === $matches[1]) {
                    $payment = $candidatePayment;
                }
            }
        }

        if (! $payment) {
            Log::warning('Webhook pembayaran dengan reference tidak dikenal', ['reference' => $reference, 'provider' => $provider]);
            $this->recordNotification(null, $event, 'unmatched');

            return;
        }

        $becamePaid = false;
        $failedStatus = null;

        DB::transaction(function () use ($payment, $event, $provider, &$becamePaid, &$failedStatus) {
            $payment = Payment::query()->lockForUpdate()->find($payment->id);

            $notification = $this->recordNotification($payment, $event, 'received');

            if ($notification === null) {
                return; // duplicate event id — already processed, return 2xx
            }

            $incomingStatus = $this->mapProviderStatus($event['status']);

            if ($payment->status === PaymentStatus::Paid && $incomingStatus !== PaymentStatus::Refunded) {
                $notification->update(['processing_status' => 'duplicate', 'processed_at' => now()]);

                return;
            }

            // A payment we already cancelled locally (admin/customer cancel flow)
            // may still receive the provider's terminal webhook — e.g. DOIT maps
            // its cancel endpoint to `expired`. Nothing new to learn: record it
            // as stale and never downgrade the local Cancelled status or email
            // the customer about an expiry they chose themselves. A late `paid`
            // still passes through to the late-paid reconciliation below.
            if (in_array($payment->status, [PaymentStatus::Cancelled, PaymentStatus::Expired, PaymentStatus::Failed, PaymentStatus::Refunded], true)
                && $this->mapProviderStatus($event['status']) !== PaymentStatus::Paid) {
                $notification->update(['processing_status' => 'stale', 'processed_at' => now()]);

                return;
            }

            // Provider retries can arrive out of order. Never roll a terminal status
            // back to pending; a late paid event is still reconciled below.
            if ($event['status'] === 'pending' && $payment->status !== PaymentStatus::Pending) {
                $notification->update(['processing_status' => 'stale', 'processed_at' => now()]);

                return;
            }

            // Amount mismatch: record but do NOT mark paid. A webhook that reports
            // a different amount could be a forgery or a bad event.
            if (Money::toCents($payment->amount) !== (int) $event['amount_cents']) {
                $notification->update([
                    'processing_status' => 'amount_mismatch',
                    'processed_at' => now(),
                ]);

                Log::warning('Webhook pembayaran: nominal tidak cocok', [
                    'payment_id' => $payment->id,
                    'expected_cents' => Money::toCents($payment->amount),
                    'event_cents' => (int) $event['amount_cents'],
                ]);

                return;
            }

            $status = $this->mapProviderStatus($event['status']);

            // A late "paid" webhook for a cancelled order must not resurrect the
            // order or deduct inventory. Record it for manual reconciliation.
            if ($status === PaymentStatus::Paid) {
                $lockedOrder = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
                if ($lockedOrder->order_status === OrderStatus::Cancelled) {
                    // Still record the provider truth on the payment so finance can
                    // refund or fulfil manually, but never auto-fulfil.
                    $payment->update([
                        'status' => PaymentStatus::Paid,
                        'paid_at' => now(),
                        'metadata' => array_merge($payment->metadata ?? [], array_filter([
                            'doit_payment_id' => $event['provider_payment_id'] ?? null,
                            'late_paid' => true,
                            'late_paid_flags' => $event['flags'] ?? [],
                            'last_webhook_event' => $event['event_type'] ?? $event['status'] ?? null,
                            'last_webhook_at' => now()->toIso8601String(),
                        ])),
                    ]);

                    $notification->update([
                        'processing_status' => 'late_paid_cancelled',
                        'processed_at' => now(),
                    ]);

                    Log::warning('Webhook pembayaran lunas diterima untuk order yang sudah dibatalkan', [
                        'order_id' => $lockedOrder->id,
                        'payment_id' => $payment->id,
                        'provider' => $provider,
                        'flags' => $event['flags'] ?? [],
                    ]);

                    return;
                }
            }

            $payment->update([
                'status' => $status,
                'paid_at' => $status === PaymentStatus::Paid ? now() : null,
                'metadata' => array_merge($payment->metadata ?? [], array_filter([
                    'doit_payment_id' => $event['provider_payment_id'] ?? null,
                    'last_webhook_event' => $event['event_type'] ?? $event['status'] ?? null,
                    'last_webhook_at' => now()->toIso8601String(),
                    'last_webhook_flags' => $event['flags'] ?? [],
                ], fn ($value) => $value !== [] && $value !== null)),
            ]);

            if ($status === PaymentStatus::Paid) {
                $this->markOrderPaid($payment->order, null, 'Pembayaran terverifikasi via webhook '.$provider.'.');
                $becamePaid = true;
            } elseif ($status === PaymentStatus::Refunded) {
                $order = $payment->order;
                if ($order) {
                    $before = $order->order_status;
                    $order->update([
                        'payment_status' => PaymentStatus::Refunded,
                        'order_status' => OrderStatus::Cancelled,
                    ]);
                    $order->histories()->create([
                        'from_status' => $before?->value,
                        'to_status' => OrderStatus::Cancelled->value,
                        'note' => 'Pembayaran di-refund via webhook '.$provider.'.',
                        'changed_by' => null,
                    ]);
                    app(LoyaltyPointService::class)->reverseEarnedPoints($order, 'pembayaran di-refund');
                }
            } elseif (in_array($status, [PaymentStatus::Failed, PaymentStatus::Expired], true)) {
                $order = $payment->order;
                if ($order) {
                    $failedStatus = $status;

                    // If the order still has another live pending attempt (e.g.
                    // customer switched methods), don't cancel it — just reflect
                    // the payment-level state.
                    $otherPending = $order->payments()
                        ->where('id', '!=', $payment->id)
                        ->where('status', PaymentStatus::Pending)
                        ->exists();

                    $before = $order->order_status;
                    $order->update([
                        'payment_status' => $status,
                        'order_status' => ($status === PaymentStatus::Expired && ! $otherPending)
                            ? OrderStatus::Cancelled
                            : $before,
                    ]);
                    $order->histories()->create([
                        'from_status' => $before?->value,
                        'to_status' => $order->order_status?->value,
                        'note' => 'Pembayaran '.($status === PaymentStatus::Expired ? 'kedaluwarsa' : 'gagal').' via webhook '.$provider.'.',
                        'changed_by' => null,
                    ]);
                }
            }

            $notification->update(['processing_status' => 'processed', 'processed_at' => now()]);
        });

        // Shipment creation must happen after the transaction commits so a slow
        // Biteship call cannot hold row locks. Failures here never roll back
        // the payment, which is already recorded as Paid.
        if (! empty($becamePaid)) {
            $order = $payment->order->fresh();
            $this->createShipmentAfterPayment($order);
            $this->emails->paymentSuccess($order);
        }

        if ($failedStatus !== null && $payment->order) {
            $this->emails->paymentFailed(
                $payment->order->fresh(),
                $failedStatus === PaymentStatus::Expired ? 'Pembayaran kedaluwarsa.' : 'Pembayaran gagal.',
            );
        }
    }

    /**
     * Map a DOIT/provider status string to our PaymentStatus enum.
     */
    private function mapProviderStatus(string $status): PaymentStatus
    {
        return match (strtolower(trim($status))) {
            'paid', 'success', 'settlement' => PaymentStatus::Paid,
            'failed', 'deny' => PaymentStatus::Failed,
            'expired' => PaymentStatus::Expired,
            'cancelled', 'cancel' => PaymentStatus::Cancelled,
            'refunded' => PaymentStatus::Refunded,
            default => PaymentStatus::Pending,
        };
    }

    private function recordNotification(?Payment $payment, array $event, string $status): ?PaymentNotification
    {
        if (! empty($event['event_id']) && PaymentNotification::query()->where('provider_event_id', $event['event_id'])->exists()) {
            return null;
        }

        return PaymentNotification::create([
            'payment_id' => $payment?->id,
            'provider_event_id' => $event['event_id'] ?: null,
            'provider_reference' => $event['reference'] ?? null,
            'event_type' => $event['event_type'] ?? $event['status'] ?? null,
            'payload_redacted' => $this->redact($event['payload'] ?? []),
            'signature_valid' => true,
            'processing_status' => $status,
        ]);
    }

    private function redact(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (in_array(strtolower((string) $key), ['token', 'secret', 'signature', 'api_key', 'authorization', 'card', 'cvv'], true)) {
                $payload[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $payload[$key] = $this->redact($value);
            }
        }

        return $payload;
    }

    private function markOrderPaid(Order $order, ?User $actor, string $note): void
    {
        $order = Order::query()->lockForUpdate()->findOrFail($order->id);

        if ($order->payment_status === PaymentStatus::Paid) {
            return; // already applied; idempotent
        }

        if ($order->order_status === OrderStatus::Cancelled) {
            throw new \DomainException('Pesanan sudah dibatalkan dan tidak dapat ditandai lunas.');
        }

        $before = $order->order_status;

        $order->update([
            'payment_status' => PaymentStatus::Paid,
            'order_status' => $before === OrderStatus::PendingPayment ? OrderStatus::Processing : $before,
        ]);

        $order->histories()->create([
            'from_status' => $before->value,
            'to_status' => $order->order_status->value,
            'note' => $note,
            'changed_by' => $actor?->id,
        ]);

        $this->inventory->deductForPaidOrder($order);

        // Loyalty points are earned once, when the order is confirmed paid.
        // Idempotent (UNIQUE customer/order/type) and never blocks payment.
        try {
            app(LoyaltyPointService::class)->earnForPaidOrder($order);
        } catch (Throwable $exception) {
            Log::warning('Gagal mencatat poin loyalty', [
                'order_id' => $order->id,
                'error' => class_basename($exception),
            ]);
        }
    }

    /**
     * After an order is confirmed paid, try to create a Biteship shipment.
     * Failures NEVER change payment state: the payment stays Paid and the
     * shipment is marked for admin retry.
     */
    public function createShipmentAfterPayment(Order $order): void
    {
        if (! $order->isPaid()) {
            return;
        }

        try {
            app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);
        } catch (Throwable $exception) {
            Log::error('Gagal membuat shipment setelah pembayaran lunas', [
                'order_id' => $order->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Reconcile a payment against the provider API (GET /v1/payments/{id}).
     * Used when the webhook was lost or delayed. Updates the stored payment and,
     * when the provider reports it paid, marks the order paid idempotently.
     *
     * @param  string  $providerPaymentId  The DOIT payment id (pay_...) or the payment's provider_reference
     * @return array{status: string, amount_cents: int, paid_at: ?\DateTimeInterface, hosted_url: ?string, updated: bool}
     */
    public function reconcile(string $providerPaymentId): array
    {
        $payment = Payment::query()
            ->where('provider_reference', $providerPaymentId)
            ->orWhere('metadata->doit_payment_id', $providerPaymentId)
            ->first();

        if (! $payment) {
            throw new \DomainException('Pembayaran dengan referensi tersebut tidak ditemukan.');
        }

        if ($payment->provider !== 'doit') {
            return [
                'status' => $payment->status->value,
                'amount_cents' => Money::toCents($payment->amount),
                'paid_at' => $payment->paid_at,
                'hosted_url' => $payment->metadata['hosted_url'] ?? null,
                'updated' => false,
            ];
        }

        $doitId = $payment->metadata['doit_payment_id'] ?? $providerPaymentId;

        try {
            $result = app(DoitPaymentGateway::class)->retrieve($doitId);
        } catch (Throwable $exception) {
            Log::warning('Rekonsiliasi DOIT gagal memanggil API', [
                'payment_id' => $payment->id,
                'error' => $exception->getMessage(),
            ]);

            return [
                'status' => $payment->status->value,
                'amount_cents' => Money::toCents($payment->amount),
                'paid_at' => $payment->paid_at,
                'hosted_url' => $payment->metadata['hosted_url'] ?? null,
                'updated' => false,
            ];
        }

        // Never accept a paid/mismatched state without an amount match.
        $storedCents = Money::toCents($payment->amount);
        if ($result['amount_cents'] !== $storedCents) {
            Log::warning('Rekonsiliasi DOIT: nominal API tidak cocok dengan catatan', [
                'payment_id' => $payment->id,
                'api_amount' => $result['amount_cents'],
                'stored_amount' => $storedCents,
            ]);

            return [
                'status' => $payment->status->value,
                'amount_cents' => $storedCents,
                'paid_at' => $payment->paid_at,
                'hosted_url' => $payment->metadata['hosted_url'] ?? null,
                'updated' => false,
            ];
        }

        $newStatus = $this->mapProviderStatus((string) $result['status']);
        $updated = false;
        $becamePaid = false;
        $lateCancelled = false;

        DB::transaction(function () use ($payment, $newStatus, $result, &$updated, &$becamePaid, &$lateCancelled) {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status === PaymentStatus::Paid && $newStatus !== PaymentStatus::Refunded) {
                return;
            }

            if ($newStatus === PaymentStatus::Pending && $locked->status !== PaymentStatus::Pending) {
                return;
            }

            if ($newStatus === $locked->status) {
                return;
            }

            // A late paid for a cancelled order: record the payment truth but do
            // not resurrect the order (finance reconciles manually).
            $order = Order::query()->lockForUpdate()->findOrFail($locked->order_id);
            if ($newStatus === PaymentStatus::Paid && $order->order_status === OrderStatus::Cancelled) {
                $lateCancelled = true;
                $locked->update([
                    'status' => PaymentStatus::Paid,
                    'paid_at' => $result['paid_at'] ? Carbon::parse($result['paid_at']) : now(),
                    'metadata' => array_merge($locked->metadata ?? [], [
                        'late_paid' => true,
                        'reconciled_at' => now()->toIso8601String(),
                    ]),
                ]);
                $updated = true;

                return;
            }

            $locked->update([
                'status' => $newStatus,
                'paid_at' => $newStatus === PaymentStatus::Paid ? ($result['paid_at'] ? Carbon::parse($result['paid_at']) : now()) : $locked->paid_at,
                'expires_at' => $locked->expires_at,
                'metadata' => array_merge($locked->metadata ?? [], array_filter([
                    'hosted_url' => $result['hosted_url'] ?? ($locked->metadata['hosted_url'] ?? null),
                    'qr_content' => $result['qr_content'] ?? ($locked->metadata['qr_content'] ?? null),
                    'va_number' => $result['va_number'] ?? ($locked->metadata['va_number'] ?? null),
                    'reconciled_at' => now()->toIso8601String(),
                ], fn ($value) => $value !== null)),
            ]);

            if ($newStatus === PaymentStatus::Paid) {
                $this->markOrderPaid($locked->order, null, 'Pembayaran terverifikasi via rekonsiliasi DOIT.id.');
                $becamePaid = true;
            } elseif ($newStatus === PaymentStatus::Refunded) {
                $before = $order->order_status;
                $order->update([
                    'payment_status' => PaymentStatus::Refunded,
                    'order_status' => OrderStatus::Cancelled,
                ]);
                $order->histories()->create([
                    'from_status' => $before?->value,
                    'to_status' => OrderStatus::Cancelled->value,
                    'note' => 'Pembayaran di-refund via rekonsiliasi DOIT.id.',
                    'changed_by' => null,
                ]);
                app(LoyaltyPointService::class)->reverseEarnedPoints($order, 'pembayaran di-refund');
            } elseif (in_array($newStatus, [PaymentStatus::Failed, PaymentStatus::Expired], true)) {
                $before = $order->order_status;
                $otherPending = $order->payments()
                    ->where('id', '!=', $locked->id)
                    ->where('status', PaymentStatus::Pending)
                    ->exists();
                $order->update([
                    'payment_status' => $newStatus,
                    'order_status' => ($newStatus === PaymentStatus::Expired && ! $otherPending)
                        ? OrderStatus::Cancelled
                        : $before,
                ]);
                $order->histories()->create([
                    'from_status' => $before?->value,
                    'to_status' => $order->order_status?->value,
                    'note' => 'Pembayaran '.($newStatus === PaymentStatus::Expired ? 'kedaluwarsa' : 'gagal').' via rekonsiliasi DOIT.id.',
                    'changed_by' => null,
                ]);
            }

            $updated = true;
        });

        $fresh = $payment->fresh();

        if ($becamePaid) {
            $this->createShipmentAfterPayment($fresh->order->fresh());
        }

        return [
            'status' => $fresh->status->value,
            'amount_cents' => $result['amount_cents'],
            'paid_at' => $fresh->paid_at,
            'hosted_url' => $result['hosted_url'] ?? ($fresh->metadata['hosted_url'] ?? null),
            'updated' => $updated,
            'late_cancelled' => $lateCancelled,
        ];
    }
}
