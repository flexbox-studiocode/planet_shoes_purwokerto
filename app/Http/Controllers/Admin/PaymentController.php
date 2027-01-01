<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentProof;
use App\Services\Branch\BranchScope;
use App\Services\Payment\PaymentService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_map(fn (PaymentStatus $status) => $status->value, PaymentStatus::cases()))],
            'provider' => ['nullable', Rule::in(['manual', 'doit', 'mock'])],
            'method' => ['nullable', 'string', 'max:48'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ]);

        $payments = Payment::query()
            ->with([
                'order',
                'order.customer',
                'branch',
                'proofs.reviewer',
                'proofs.order',
                'proofs.payment',
                'reconciler',
                'notifications' => fn ($query) => $query->where('signature_valid', true)->whereNotNull('processed_at'),
            ])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters) {
                $term = '%'.trim($filters['q']).'%';
                $query->where(fn ($query) => $query
                    ->where('provider_reference', 'like', $term)
                    ->orWhereHas('order', fn ($order) => $order
                        ->where('order_number', 'like', $term)
                        ->orWhere('recipient_name', 'like', $term)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $term))));
            })
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('status', $filters['status']))
            ->when(filled($filters['provider'] ?? null), fn ($q) => $q->where('provider', $filters['provider']))
            ->when(filled($filters['method'] ?? null), fn ($q) => $q->where('method', $filters['method']))
            ->when(filled($filters['from_date'] ?? null), fn ($q) => $q->whereDate('created_at', '>=', $filters['from_date']))
            ->when(filled($filters['to_date'] ?? null), fn ($q) => $q->whereDate('created_at', '<=', $filters['to_date']))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $totals = Payment::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('status, count(*) as total, sum(amount) as amount')
            ->groupBy('status')->get()->keyBy(fn ($payment) => $payment->status->value);

        return view('admin.payments.index', [
            'payments' => $payments,
            'totals' => $totals,
        ]);
    }

    public function show(Request $request, Payment $payment): View
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        $payment->load([
            'order.customer',
            'order.items',
            'order.histories.actor',
            'branch',
            'proofs.reviewer',
            'approver',
            'reconciler',
        ]);

        return view('admin.payments.show', ['payment' => $payment]);
    }

    public function proof(Request $request, Payment $payment): StreamedResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        $filename = 'bukti-'.($payment->order?->order_number ?? $payment->id).'.'.pathinfo($payment->proof_path, PATHINFO_EXTENSION);

        return Storage::disk('local')->download($payment->proof_path, $filename, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function proofItem(Request $request, Payment $payment, PaymentProof $proof): StreamedResponse
    {
        $this->authorizeProof($request, $payment, $proof);

        $disk = Storage::disk($proof->diskName());
        abort_unless($disk->exists($proof->storage_path), 404);

        $filename = $proof->original_filename ?: 'bukti-pembayaran.'.$proof->safeExtension();
        $mime = $this->safeDownloadMime($proof, $disk);

        return $disk->download($proof->storage_path, $filename, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function proofPreview(Request $request, Payment $payment, PaymentProof $proof): StreamedResponse
    {
        $this->authorizeProof($request, $payment, $proof);
        abort_unless($proof->isPreviewable(), 404);

        $disk = Storage::disk($proof->diskName());
        abort_unless($disk->exists($proof->storage_path), 404);

        // Only serve an allow-listed raster image when both the database MIME
        // and the sniffed bytes agree. A tampered row or tampered stored bytes
        // must never be rendered inline in the admin origin.
        $actualMime = $disk->mimeType($proof->storage_path);
        abort_unless(is_string($actualMime) && array_key_exists($actualMime, PaymentProof::PREVIEW_MIMES), 404);
        $mime = $actualMime;

        $extension = PaymentProof::PREVIEW_MIMES[$mime];

        return $disk->response($proof->storage_path, 'bukti-pembayaran-'.$proof->id.'.'.$extension, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="bukti-pembayaran-'.$proof->id.'.'.$extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function safeDownloadMime(PaymentProof $proof, Filesystem $disk): string
    {
        if (! $proof->isPreviewable()) {
            return 'application/octet-stream';
        }

        $actualMime = $disk->mimeType($proof->storage_path);

        return is_string($actualMime) && array_key_exists($actualMime, PaymentProof::PREVIEW_MIMES)
            ? $actualMime
            : 'application/octet-stream';
    }

    /**
     * Branch-scoped proof access guard shared by preview and download. The
     * proof must belong to the payment in the URL and the admin must be
     * allowed to access the payment branch and the proof branch.
     */
    private function authorizeProof(Request $request, Payment $payment, PaymentProof $proof): void
    {
        $paymentBranch = $payment->branch_id ?? $payment->order?->branch_id;
        $this->scope->authorize($request->user(), $paymentBranch);
        if ($proof->branch_id !== null) {
            $this->scope->authorize($request->user(), $proof->branch_id);
        }

        abort_unless(
            (int) $proof->payment_id === (int) $payment->id
            && (int) $proof->order_id === (int) $payment->order_id,
            404
        );
    }

    public function approve(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        try {
            DB::transaction(function () use ($payment, $payments, $request) {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                if ($locked->provider !== 'manual'
                    || ! in_array($locked->status, [PaymentStatus::Pending, PaymentStatus::UnderReview], true)
                    || ! $locked->proof_path
                    || ! Storage::disk('local')->exists($locked->proof_path)) {
                    throw new \DomainException('Pembayaran transfer manual harus menunggu verifikasi dan memiliki bukti yang dapat diperiksa.');
                }
                $payments->approveManual($locked, $request->user());
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return back()->with('success', 'Pembayaran manual disetujui dan stok telah dikomit.');
    }

    public function reject(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            DB::transaction(function () use ($payment, $payments, $request, $data) {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                if ($locked->provider !== 'manual' || ! in_array($locked->status, [PaymentStatus::Pending, PaymentStatus::UnderReview], true)) {
                    throw new \DomainException('Hanya pembayaran transfer manual yang menunggu verifikasi dapat ditolak.');
                }
                $payments->rejectManual($locked, $request->user(), $data['reason']);
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return back()->with('success', 'Pembayaran manual ditolak. Pelanggan diberi waktu 12 jam untuk mengunggah ulang bukti atau mengganti metode.');
    }

    /**
     * Manual reconciliation record for a late manual payment received after an
     * order expired/cancelled. Never auto-reactivates the order.
     */
    public function reconcileManual(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        $data = $request->validate(['reconciliation_note' => ['required', 'string', 'max:500']]);

        try {
            $payments->reconcileLateManual($payment, $request->user(), $data['reconciliation_note']);
        } catch (\DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return back()->with('success', 'Catatan rekonsiliasi pembayaran terlambat disimpan.');
    }

    /**
     * Reconcile a historical DOIT payment against the provider API.
     */
    public function reconcile(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        if ($payment->provider !== 'doit') {
            return back()->withErrors(['payment' => 'Hanya pembayaran DOIT.id yang dapat direkonsiliasi.']);
        }

        try {
            $result = $payments->reconcile($payment->metadata['doit_payment_id'] ?? $payment->provider_reference);
        } catch (\DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return back()->with('success', $result['updated']
            ? 'Status pembayaran diperbarui menjadi '.$result['status'].'.'
            : 'Status pembayaran sudah sesuai dengan DOIT.id ('.$result['status'].').');
    }
}
