<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentNotification;
use App\Models\PaymentProof;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryService;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Member\LoyaltyPointService;
use App\Services\Notifications\CustomerNotificationService;
use App\Services\Shipping\BiteshipShipmentService;
use App\Support\Money;
use App\Support\WhatsAppNumber;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PaymentService
{
    public const PROOF_DISK = 'local';

    public const PROOF_ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public const PROOF_MAX_BYTES = 5 * 1024 * 1024;

    public const PAYMENT_WINDOW_HOURS = 12;

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly OrderEmailNotifier $emails,
    ) {}

    /**
     * Active CMS-managed manual payment methods (QRIS + central bank accounts).
     *
     * @return Collection<int, PaymentMethod>
     */
    public function activeManualMethods(): Collection
    {
        if (! Schema::hasTable('payment_methods')) {
            return collect();
        }

        return PaymentMethod::query()->active()->ordered()->get();
    }

    /**
     * @return array<string, string> method key => label
     */
    public function availableMethods(): array
    {
        $methods = [];

        // CMS-managed central manual payment methods (QRIS + BCA + BNI + BRI 1 + BRI 2).
        foreach ($this->activeManualMethods() as $manualMethod) {
            $methods[$manualMethod->code] = $manualMethod->name;
        }

        // DOIT.id is disabled for all new orders. Only expose when explicitly
        // opted back in via payment.doit.allow_new_payments (default: false).
        if (config('payment.doit.allow_new_payments', false) && config('payment.doit.enabled') && filled(config('payment.doit.api_key'))) {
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

        // Legacy single-account env fallback only when no DB methods are configured.
        if ($this->manualConfigured() && ! $this->hasDbManualMethods()) {
            $methods['manual'] = 'Transfer manual';
        }

        if (app()->environment(['local', 'testing']) && config('payment.mock.enabled', true)) {
            $methods['mock'] = 'Simulasi pembayaran (DEVELOPMENT)';
        }

        return $methods;
    }

    public function hasDbManualMethods(): bool
    {
        return $this->activeManualMethods()->isNotEmpty();
    }

    public function start(Order $order, string $method): Payment
    {
        $available = $this->availableMethods();
        if (! array_key_exists($method, $available)) {
            throw new DomainException('Metode pembayaran tidak tersedia.');
        }

        return DB::transaction(function () use ($order, $method) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($locked->order_status, [OrderStatus::PendingPayment, OrderStatus::PaymentRejected], true)) {
                throw new DomainException('Pesanan ini tidak dapat menerima pembayaran baru.');
            }

            if ($locked->payment_status === PaymentStatus::Paid) {
                throw new DomainException('Pesanan ini sudah lunas.');
            }

            if ($locked->isPaymentDeadlinePassed()) {
                throw new DomainException('Batas waktu pembayaran telah berakhir.');
            }

            // Ensure an active under_review attempt cannot be silently replaced.
            $underReview = $locked->payments()
                ->where('status', PaymentStatus::UnderReview)
                ->lockForUpdate()
                ->first();

            if ($underReview) {
                return $underReview;
            }

            $existingSame = $locked->payments()
                ->where('status', PaymentStatus::Pending)
                ->where('method', $method)
                ->where(function ($query) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

            if ($existingSame) {
                return $existingSame;
            }

            // Enforce single active payment attempt per order: expire any already-past-deadline
            // pending attempts and cancel other active pending attempts so history stays accurate.
            $locked->payments()
                ->where('status', PaymentStatus::Pending)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now())
                ->update(['status' => PaymentStatus::Expired]);

            $locked->payments()
                ->where('status', PaymentStatus::Pending)
                ->update(['status' => PaymentStatus::Cancelled]);

            // Ensure order deadline exists (12h window).
            $deadline = $locked->payment_deadline_at ?: now()->addHours(self::PAYMENT_WINDOW_HOURS);
            if ($locked->payment_deadline_at === null) {
                $locked->update(['payment_deadline_at' => $deadline]);
            }

            // Check CMS-managed manual payment methods first.
            $manualMethod = Schema::hasTable('payment_methods')
                ? PaymentMethod::query()->where('code', $method)->active()->first()
                : null;

            if ($manualMethod) {
                return $this->createManualFromMethod($locked, $manualMethod, $deadline);
            }

            return match ($method) {
                'manual' => $this->createManualLegacy($locked, $deadline),
                'mock' => $this->createGateway($locked, 'mock', $method, app(MockPaymentGateway::class)),
                'doit_qris' => config('payment.doit.allow_new_payments', false)
                    ? $this->createGateway($locked, 'doit', $method, app(DoitPaymentGateway::class))
                    : throw new DomainException('DOIT.id telah dinonaktifkan. Silakan pilih QRIS atau transfer bank manual.'),
                default => str_starts_with($method, 'doit_va_') && config('payment.doit.allow_new_payments', false)
                    ? $this->createGateway($locked, 'doit', $method, app(DoitPaymentGateway::class))
                    : throw new DomainException('Metode pembayaran tidak tersedia.'),
            };
        });
    }

    public function manualConfigured(): bool
    {
        if ($this->hasDbManualMethods()) {
            return true;
        }

        return filled(config('payment.manual.bank_name'))
            && filled(config('payment.manual.account_number'))
            && config('payment.manual.bank_name') !== 'Belum dikonfigurasi';
    }

    private function createManualFromMethod(Order $order, PaymentMethod $method, Carbon $deadline): Payment
    {
        $formatted = Money::rupiah(Money::toCents($order->grand_total));
        $snapshot = $method->toSnapshot();

        $payment = Payment::create([
            'order_id' => $order->id,
            'branch_id' => $order->branch_id,
            'provider' => 'manual',
            'method' => $method->code,
            'payment_method_id' => $method->id,
            'provider_reference' => 'MAN-'.$order->order_number.'-'.strtoupper(Str::random(4)),
            'amount' => $order->grand_total,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
            'instructions' => $method->renderInstructions($formatted),
            'method_snapshot' => $snapshot,
            'expires_at' => $deadline,
            'metadata' => [
                'proof_required' => (bool) $method->requires_proof,
                'method_type' => $method->type,
                'method_name' => $method->name,
            ],
        ]);

        if ($order->order_status === OrderStatus::PaymentRejected) {
            $order->update([
                'order_status' => OrderStatus::PendingPayment,
                'payment_status' => PaymentStatus::Pending,
            ]);
            $order->histories()->create([
                'from_status' => OrderStatus::PaymentRejected->value,
                'to_status' => OrderStatus::PendingPayment->value,
                'note' => 'Pelanggan memilih metode pembayaran baru: '.$method->name,
            ]);
        }

        app(AuditLogService::class)->record(
            action: 'payment.attempt_created',
            auditable: $payment,
            actor: $order->customer,
            branchId: $order->branch_id ? (int) $order->branch_id : null,
            source: 'web',
            newValues: [
                'order_number' => $order->order_number,
                'method' => $method->code,
                'amount' => (string) $payment->amount,
                'expires_at' => $deadline->toIso8601String(),
            ],
        );

        return $payment;
    }

    private function createManualLegacy(Order $order, ?Carbon $deadline = null): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
            'branch_id' => $order->branch_id,
            'provider' => 'manual',
            'method' => 'manual',
            'amount' => $order->grand_total,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
            'expires_at' => $deadline,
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

    /**
     * Store a customer payment proof privately without deleting prior history.
     * Moves the payment to `under_review` and order to `payment_under_review`
     * so the expiry scheduler will not expire the order during verification.
     */
    public function uploadProof(
        Order $order,
        Payment $payment,
        UploadedFile $file,
        string $senderName,
        string $senderProvider,
        ?string $note = null,
        ?int $customerId = null,
        ?string $payerWhatsapp = null,
    ): PaymentProof {
        if (! $file->isValid()) {
            throw new DomainException('File bukti pembayaran tidak valid.');
        }

        if ($file->getSize() > self::PROOF_MAX_BYTES) {
            throw new DomainException('Ukuran bukti pembayaran maksimal 5 MB.');
        }

        $mime = (string) $file->getMimeType();
        if (! array_key_exists($mime, self::PROOF_ALLOWED_MIMES)) {
            throw new DomainException('Format bukti pembayaran harus JPG, PNG, WEBP, atau PDF.');
        }

        $extension = self::PROOF_ALLOWED_MIMES[$mime];
        $filename = Str::uuid()->toString().'.'.$extension;
        $directory = 'payment-proofs/'.$order->id;
        $storedPath = $file->storeAs($directory, $filename, self::PROOF_DISK);

        if ($storedPath === false) {
            throw new DomainException('Gagal menyimpan bukti pembayaran.');
        }

        $safeOriginal = Str::limit(
            preg_replace('/[^\pL\pN._-]+/u', '_', $file->getClientOriginalName() ?: 'bukti-pembayaran') ?: 'bukti-pembayaran',
            200,
            ''
        );

        try {
            return DB::transaction(function () use ($order, $payment, $storedPath, $safeOriginal, $mime, $file, $senderName, $senderProvider, $note, $customerId, $payerWhatsapp) {
                $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
                $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

                if ((int) $lockedPayment->order_id !== (int) $lockedOrder->id || $lockedPayment->provider !== 'manual') {
                    throw new DomainException('Pembayaran tidak valid untuk unggah bukti.');
                }

                if (! in_array($lockedPayment->status, [PaymentStatus::Pending, PaymentStatus::UnderReview], true)) {
                    throw new DomainException('Pembayaran ini tidak dapat menerima bukti baru. Pilih metode pembayaran baru jika ditolak.');
                }

                if (! in_array($lockedOrder->order_status, [OrderStatus::PendingPayment, OrderStatus::PaymentUnderReview, OrderStatus::PaymentRejected], true)) {
                    throw new DomainException('Status pesanan tidak mengizinkan unggah bukti pembayaran.');
                }

                // Never delete prior proof files — preserve complete audit history.
                $proof = PaymentProof::create([
                    'payment_id' => $lockedPayment->id,
                    'order_id' => $lockedOrder->id,
                    'branch_id' => $lockedOrder->branch_id,
                    'uploaded_by_type' => $customerId ? 'customer' : 'guest',
                    'uploaded_by_id' => $customerId,
                    'storage_disk' => self::PROOF_DISK,
                    'storage_path' => $storedPath,
                    'original_filename' => $safeOriginal,
                    'mime_type' => $mime,
                    'size' => (int) $file->getSize(),
                    'status' => PaymentProof::STATUS_SUBMITTED,
                    'customer_note' => $note ? Str::limit(trim($note), 500, '') : null,
                    'sender_name' => $senderName,
                    'sender_provider' => $senderProvider,
                    'payer_whatsapp' => $payerWhatsapp !== null
                        ? WhatsAppNumber::normalizeIndonesian($payerWhatsapp)
                        : null,
                ]);

                $lockedPayment->update([
                    'status' => PaymentStatus::UnderReview,
                    'proof_path' => $storedPath,
                    'metadata' => array_merge($lockedPayment->metadata ?? [], [
                        'proof_uploaded_at' => now()->toIso8601String(),
                        'latest_proof_id' => $proof->id,
                    ]),
                ]);

                $fromOrderStatus = $lockedOrder->order_status;
                $lockedOrder->update([
                    'payment_status' => PaymentStatus::UnderReview,
                    'order_status' => OrderStatus::PaymentUnderReview,
                ]);

                $lockedOrder->histories()->create([
                    'from_status' => $fromOrderStatus->value,
                    'to_status' => OrderStatus::PaymentUnderReview->value,
                    'note' => 'Bukti pembayaran diunggah ('.$safeOriginal.') dan menunggu verifikasi admin.',
                    'changed_by' => null,
                ]);

                app(AuditLogService::class)->record(
                    action: 'payment.proof_uploaded',
                    auditable: $proof,
                    actor: $lockedOrder->customer,
                    branchId: $lockedOrder->branch_id ? (int) $lockedOrder->branch_id : null,
                    source: 'web',
                    newValues: [
                        'order_number' => $lockedOrder->order_number,
                        'payment_id' => $lockedPayment->id,
                        'proof_id' => $proof->id,
                        'mime_type' => $mime,
                        'size' => (int) $file->getSize(),
                    ],
                );

                return $proof;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::PROOF_DISK)->delete($storedPath);
            throw $exception;
        }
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
            throw new DomainException('Hanya pembayaran manual yang dapat disetujui admin.');
        }

        $processed = false;

        DB::transaction(function () use ($payment, $admin, &$processed) {
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            // Idempotency guard: approving an already-paid payment is a safe no-op.
            if ($lockedPayment->status === PaymentStatus::Paid) {
                return;
            }

            if (! in_array($lockedPayment->status, [PaymentStatus::Pending, PaymentStatus::UnderReview], true)) {
                throw new DomainException('Pembayaran tidak berada pada status yang dapat disetujui.');
            }

            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($lockedPayment->order_id);

            // Amount integrity verification.
            if (Money::toCents($lockedPayment->amount) !== Money::toCents($lockedOrder->grand_total)) {
                throw new DomainException('Nominal pembayaran tidak sesuai dengan total pesanan.');
            }

            if ($lockedOrder->order_status === OrderStatus::Cancelled || $lockedOrder->order_status === OrderStatus::Expired) {
                throw new DomainException('Pesanan sudah dibatalkan atau kedaluwarsa. Gunakan rekonsiliasi manual.');
            }

            $lockedPayment->update([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            // Mark latest submitted proof approved (leaving older rejected proofs untouched).
            PaymentProof::query()
                ->where('payment_id', $lockedPayment->id)
                ->where('status', PaymentProof::STATUS_SUBMITTED)
                ->update([
                    'status' => PaymentProof::STATUS_APPROVED,
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                ]);

            $this->markOrderPaid($lockedOrder, $admin, 'Pembayaran manual disetujui oleh '.$admin->name.'.');

            app(AuditLogService::class)->record(
                action: 'payment.approved',
                auditable: $lockedPayment,
                actor: $admin,
                branchId: $lockedOrder->branch_id ? (int) $lockedOrder->branch_id : null,
                source: 'admin',
                oldValues: ['status' => $payment->status->value],
                newValues: ['status' => PaymentStatus::Paid->value, 'amount' => (string) $lockedPayment->amount],
                metadata: ['order_number' => $lockedOrder->order_number, 'method' => $lockedPayment->method],
            );

            $processed = true;
        });

        if (! $processed) {
            return;
        }

        $order = $payment->order()->first()?->fresh();
        if ($order) {
            $this->createShipmentAfterPayment($order);
            $methodLabel = $payment->method_snapshot['name'] ?? 'Transfer Manual';
            $this->emails->paymentSuccess($order, $methodLabel);
        }
    }

    public function rejectManual(Payment $payment, User $admin, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new DomainException('Alasan penolakan wajib diisi.');
        }

        $orderForEmail = null;

        DB::transaction(function () use ($payment, $admin, $reason, &$orderForEmail) {
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status === PaymentStatus::Paid) {
                throw new DomainException('Pembayaran yang sudah lunas tidak dapat ditolak.');
            }

            if (! in_array($lockedPayment->status, [PaymentStatus::Pending, PaymentStatus::UnderReview], true)) {
                throw new DomainException('Hanya pembayaran yang menunggu verifikasi dapat ditolak.');
            }

            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($lockedPayment->order_id);
            $newDeadline = now()->addHours(self::PAYMENT_WINDOW_HOURS);

            $lockedPayment->update([
                'status' => PaymentStatus::Rejected,
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            // Preserve proof history: mark submitted proofs as rejected with reason.
            PaymentProof::query()
                ->where('payment_id', $lockedPayment->id)
                ->where('status', PaymentProof::STATUS_SUBMITTED)
                ->update([
                    'status' => PaymentProof::STATUS_REJECTED,
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => $reason,
                ]);

            // Customer receives a fresh 12-hour window to switch method or re-upload.
            $fromStatus = $lockedOrder->order_status;
            $lockedOrder->update([
                'order_status' => OrderStatus::PaymentRejected,
                'payment_status' => PaymentStatus::Rejected,
                'payment_deadline_at' => $newDeadline,
            ]);

            // Extend active stock reservations to match the new 12h deadline.
            $lockedOrder->stockReservations()
                ->where('status', 'reserved')
                ->update(['expires_at' => $newDeadline]);

            $lockedOrder->histories()->create([
                'from_status' => $fromStatus->value,
                'to_status' => OrderStatus::PaymentRejected->value,
                'note' => 'Bukti pembayaran ditolak: '.$reason.'. Batas waktu unggah ulang 12 jam.',
                'changed_by' => $admin->id,
            ]);

            app(AuditLogService::class)->record(
                action: 'payment.rejected',
                auditable: $lockedPayment,
                actor: $admin,
                branchId: $lockedOrder->branch_id ? (int) $lockedOrder->branch_id : null,
                source: 'admin',
                oldValues: ['status' => $payment->status->value],
                newValues: ['status' => PaymentStatus::Rejected->value, 'new_deadline_at' => $newDeadline->toIso8601String()],
                metadata: ['order_number' => $lockedOrder->order_number, 'reason' => $reason],
            );

            $orderForEmail = $lockedOrder->fresh();
        });

        if ($orderForEmail) {
            $this->emails->paymentFailed($orderForEmail, $reason);
        }
    }

    /**
     * Manual reconciliation record for a late payment received after an order
     * expired or was cancelled. Never auto-reactivates the order or deducts stock.
     */
    public function reconcileLateManual(Payment $payment, User $admin, string $note): void
    {
        $note = trim($note);
        if ($note === '') {
            throw new DomainException('Catatan rekonsiliasi wajib diisi.');
        }

        DB::transaction(function () use ($payment, $admin, $note) {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $locked->update([
                'late_payment_flag' => true,
                'reconciled_by' => $admin->id,
                'reconciled_at' => now(),
                'reconciliation_note' => Str::limit($note, 500, ''),
            ]);

            $order = Order::query()->find($locked->order_id);
            $order?->histories()->create([
                'from_status' => $order->order_status->value,
                'to_status' => $order->order_status->value,
                'note' => 'Rekonsiliasi pembayaran terlambat dicatat oleh '.$admin->name.': '.$note,
                'changed_by' => $admin->id,
            ]);

            app(AuditLogService::class)->record(
                action: 'payment.late_reconciled',
                auditable: $locked,
                actor: $admin,
                branchId: $order?->branch_id ? (int) $order->branch_id : null,
                source: 'admin',
                newValues: ['late_payment_flag' => true, 'reconciliation_note' => $note],
            );
        });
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

        if (($event['status'] ?? '') === 'ignored') {
            $this->recordNotification(null, $event, 'ignored');

            return;
        }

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
            ->whereNull('payment_method_id')
            ->where('provider_reference', $reference)
            ->first();

        if (! $payment) {
            foreach (array_filter([$event['provider_payment_id'] ?? null, $event['event_id'] ?? null]) as $candidate) {
                $payment = Payment::query()
                    ->where('provider', $provider)
                    ->whereNull('payment_method_id')
                    ->where('metadata->doit_payment_id', $candidate)
                    ->first();
                if ($payment) {
                    break;
                }
            }
        }

        if (! $payment && $reference !== '') {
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
                return;
            }

            $incomingStatus = $this->mapProviderStatus($event['status']);

            if ($payment->status === PaymentStatus::Paid && $incomingStatus !== PaymentStatus::Refunded) {
                $notification->update(['processing_status' => 'duplicate', 'processed_at' => now()]);

                return;
            }

            if (in_array($payment->status, [PaymentStatus::Cancelled, PaymentStatus::Expired, PaymentStatus::Failed, PaymentStatus::Refunded], true)
                && $incomingStatus !== PaymentStatus::Paid) {
                $notification->update(['processing_status' => 'stale', 'processed_at' => now()]);

                return;
            }

            if ($event['status'] === 'pending' && $payment->status !== PaymentStatus::Pending) {
                $notification->update(['processing_status' => 'stale', 'processed_at' => now()]);

                return;
            }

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

            $status = $incomingStatus;

            if ($status === PaymentStatus::Paid) {
                $lockedOrder = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
                if (in_array($lockedOrder->order_status, [OrderStatus::Cancelled, OrderStatus::Expired], true)) {
                    $payment->update([
                        'status' => PaymentStatus::Paid,
                        'paid_at' => now(),
                        'late_payment_flag' => true,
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
                    $this->inventory->releaseReservationsForOrder($order, 'Pembayaran di-refund via webhook.');
                    app(LoyaltyPointService::class)->reverseEarnedPoints($order, 'pembayaran di-refund');
                }
            } elseif (in_array($status, [PaymentStatus::Failed, PaymentStatus::Expired], true)) {
                $order = $payment->order;
                if ($order) {
                    $failedStatus = $status;

                    $otherPending = $order->payments()
                        ->where('id', '!=', $payment->id)
                        ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::UnderReview])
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

                    if ($status === PaymentStatus::Expired && ! $otherPending) {
                        $this->inventory->releaseReservationsForOrder($order, 'Pembayaran kedaluwarsa via webhook.', true);
                    }
                }
            }

            $notification->update(['processing_status' => 'processed', 'processed_at' => now()]);
        });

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
            return;
        }

        if (in_array($order->order_status, [OrderStatus::Cancelled, OrderStatus::Expired], true)) {
            throw new DomainException('Pesanan sudah dibatalkan/kedaluwarsa dan tidak dapat ditandai lunas.');
        }

        $before = $order->order_status;

        $nextOrderStatus = in_array($before, [OrderStatus::PendingPayment, OrderStatus::PaymentUnderReview, OrderStatus::PaymentRejected, OrderStatus::Paid], true)
            ? OrderStatus::Processing
            : $before;

        $order->update([
            'payment_status' => PaymentStatus::Paid,
            'order_status' => $nextOrderStatus,
        ]);

        $order->histories()->create([
            'from_status' => $before->value,
            'to_status' => $nextOrderStatus->value,
            'note' => $note,
            'changed_by' => $actor?->id,
        ]);

        $this->inventory->deductForPaidOrder($order, $actor);

        try {
            app(LoyaltyPointService::class)->earnForPaidOrder($order);
        } catch (Throwable $exception) {
            Log::warning('Gagal mencatat poin loyalty', [
                'order_id' => $order->id,
                'error' => class_basename($exception),
            ]);
        }

        app(CustomerNotificationService::class)->notifyPaymentConfirmed($order);
    }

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
     * Reconcile a historical DOIT.id payment against the provider API.
     *
     * @return array{status: string, amount_cents: int, paid_at: ?\DateTimeInterface, hosted_url: ?string, updated: bool}
     */
    public function reconcile(string $providerPaymentId): array
    {
        $payment = Payment::query()
            ->where('provider_reference', $providerPaymentId)
            ->orWhere('metadata->doit_payment_id', $providerPaymentId)
            ->first();

        if (! $payment) {
            throw new DomainException('Pembayaran dengan referensi tersebut tidak ditemukan.');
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

            $order = Order::query()->lockForUpdate()->findOrFail($locked->order_id);
            if ($newStatus === PaymentStatus::Paid && in_array($order->order_status, [OrderStatus::Cancelled, OrderStatus::Expired], true)) {
                $lateCancelled = true;
                $locked->update([
                    'status' => PaymentStatus::Paid,
                    'paid_at' => $result['paid_at'] ? Carbon::parse($result['paid_at']) : now(),
                    'late_payment_flag' => true,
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
                $this->inventory->releaseReservationsForOrder($order, 'Pembayaran di-refund via rekonsiliasi.');
                app(LoyaltyPointService::class)->reverseEarnedPoints($order, 'pembayaran di-refund');
            } elseif (in_array($newStatus, [PaymentStatus::Failed, PaymentStatus::Expired], true)) {
                $before = $order->order_status;
                $otherPending = $order->payments()
                    ->where('id', '!=', $locked->id)
                    ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::UnderReview])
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
                if ($newStatus === PaymentStatus::Expired && ! $otherPending) {
                    $this->inventory->releaseReservationsForOrder($order, 'Pembayaran kedaluwarsa via rekonsiliasi.', true);
                }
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
