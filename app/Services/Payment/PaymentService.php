<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentService
{
    public function __construct(private readonly InventoryService $inventory) {}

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
                    $methods[$key] = ($method['label'] ?? $method['code'] ?? 'DOIT.id').' (DOIT.id)';
                }
            } catch (\Throwable) {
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

        if ($order->payment_status === PaymentStatus::Paid) {
            throw new \DomainException('Pesanan ini sudah lunas.');
        }

        $existing = $order->payments()->whereIn('status', [PaymentStatus::Pending])->where('method', $method)->first();
        if ($existing) {
            return $existing;
        }

        return match ($method) {
            'manual' => $this->createManual($order),
            'mock' => $this->createGateway($order, 'mock', $method, app(MockPaymentGateway::class)),
            'doit_qris' => $this->createGateway($order, 'doit', $method, app(DoitPaymentGateway::class)),
            default => str_starts_with($method, 'doit_va_')
                ? $this->createGateway($order, 'doit', $method, app(DoitPaymentGateway::class))
                : throw new \DomainException('Metode pembayaran tidak tersedia.'),
        };
    }

    private function manualConfigured(): bool
    {
        return filled(config('payment.manual.bank_name'))
            && filled(config('payment.manual.account_number'))
            && config('payment.manual.bank_name') !== 'Belum dikonfigurasi';
    }

    private function createManual(Order $order): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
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
    }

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
        $reference = $event['reference'] ?: '';

        $payment = Payment::query()->where('provider_reference', $reference)->first();

        if (! $payment) {
            Log::warning('Webhook pembayaran dengan reference tidak dikenal', ['reference' => $reference, 'provider' => $provider]);
            $this->recordNotification(null, $event, 'unmatched');

            return;
        }

        DB::transaction(function () use ($payment, $event, $provider, $gateway) {
            $payment = Payment::query()->lockForUpdate()->find($payment->id);

            $notification = $this->recordNotification($payment, $event, 'received');

            if ($notification === null) {
                return; // duplicate event id
            }

            if ($payment->status === PaymentStatus::Paid) {
                $notification->update(['processing_status' => 'duplicate', 'processed_at' => now()]);

                return;
            }

            // Provider retries can arrive out of order. Never roll a terminal status
            // back to pending; a late paid event is still reconciled below.
            if ($event['status'] === 'pending' && $payment->status !== PaymentStatus::Pending) {
                $notification->update(['processing_status' => 'stale', 'processed_at' => now()]);

                return;
            }

            if (Money::toCents($payment->amount) !== (int) $event['amount_cents']) {
                $payment->update(['status' => PaymentStatus::Failed, 'rejection_reason' => 'Nominal webhook tidak cocok.']);
                $notification->update(['processing_status' => 'amount_mismatch', 'processed_at' => now()]);

                return;
            }

            $status = match ($event['status']) {
                'paid', 'success', 'settlement' => PaymentStatus::Paid,
                'failed', 'deny' => PaymentStatus::Failed,
                'expired' => PaymentStatus::Expired,
                'cancelled', 'cancel' => PaymentStatus::Cancelled,
                default => PaymentStatus::Pending,
            };

            $payment->update([
                'status' => $status,
                'paid_at' => $status === PaymentStatus::Paid ? now() : null,
            ]);

            if ($status === PaymentStatus::Paid) {
                $this->markOrderPaid($payment->order, null, 'Pembayaran terverifikasi via webhook '.$provider.'.');
            }

            $notification->update(['processing_status' => 'processed', 'processed_at' => now()]);
        });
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
            'event_type' => $event['status'] ?? null,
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
                'status' => $payment->status,
                'amount_cents' => Money::toCents($payment->amount),
                'paid_at' => $payment->paid_at,
                'hosted_url' => $payment->metadata['hosted_url'] ?? null,
                'updated' => false,
            ];
        }

        $doitId = $payment->metadata['doit_payment_id'] ?? $providerPaymentId;

        try {
            $result = app(DoitPaymentGateway::class)->retrieve($doitId);
        } catch (\Throwable $exception) {
            Log::warning('Rekonsiliasi DOIT gagal memanggil API', [
                'payment_id' => $payment->id,
                'error' => $exception->getMessage(),
            ]);

            return [
                'status' => $payment->status,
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
                'status' => $payment->status,
                'amount_cents' => $storedCents,
                'paid_at' => $payment->paid_at,
                'hosted_url' => $payment->metadata['hosted_url'] ?? null,
                'updated' => false,
            ];
        }

        $newStatus = match ($result['status']) {
            'paid', 'success', 'settlement' => PaymentStatus::Paid,
            'failed', 'deny' => PaymentStatus::Failed,
            'expired' => PaymentStatus::Expired,
            'cancelled', 'cancel' => PaymentStatus::Cancelled,
            default => PaymentStatus::Pending,
        };

        $updated = false;

        if ($newStatus !== $payment->status) {
            DB::transaction(function () use ($payment, $newStatus, $result) {
                $payment = Payment::query()->lockForUpdate()->find($payment->id);

                $payment->update([
                    'status' => $newStatus,
                    'paid_at' => $newStatus === PaymentStatus::Paid ? ($result['paid_at'] ? now()->parse($result['paid_at']) : now()) : $payment->paid_at,
                    'metadata' => array_merge($payment->metadata ?? [], [
                        'hosted_url' => $result['hosted_url'] ?? ($payment->metadata['hosted_url'] ?? null),
                        'qr_content' => $result['qr_content'] ?? ($payment->metadata['qr_content'] ?? null),
                        'va_number' => $result['va_number'] ?? ($payment->metadata['va_number'] ?? null),
                        'reconciled_at' => now()->toIso8601String(),
                    ]),
                ]);

                if ($newStatus === PaymentStatus::Paid) {
                    $this->markOrderPaid($payment->order, null, 'Pembayaran terverifikasi via rekonsiliasi DOIT.id.');
                }
            });

            $updated = true;
        }

        return [
            'status' => $newStatus,
            'amount_cents' => $result['amount_cents'],
            'paid_at' => $payment->fresh()->paid_at,
            'hosted_url' => $result['hosted_url'] ?? ($payment->metadata['hosted_url'] ?? null),
            'updated' => $updated,
        ];
    }}
