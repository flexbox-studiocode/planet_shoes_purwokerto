<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Branch\BranchScope;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());

        $payments = Payment::query()
            ->with(['order', 'branch', 'notifications' => fn ($query) => $query->where('signature_valid', true)->whereNotNull('processed_at')])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($query) => $query->where('provider_reference', 'like', $term)->orWhereHas('order', fn ($order) => $order->where('order_number', 'like', $term)));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('provider'), fn ($q) => $q->where('provider', $request->string('provider')))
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

    public function proof(Request $request, Payment $payment): StreamedResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        return Storage::disk('local')->download($payment->proof_path, 'bukti-'.$payment->order->order_number.'.'.pathinfo($payment->proof_path, PATHINFO_EXTENSION));
    }

    public function approve(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        try {
            DB::transaction(function () use ($payment, $payments, $request) {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                if ($locked->provider !== 'manual' || $locked->status !== PaymentStatus::Pending || ! $locked->proof_path || ! Storage::disk('local')->exists($locked->proof_path)) {
                    throw new \DomainException('Pembayaran transfer manual harus menunggu verifikasi dan memiliki bukti yang dapat diperiksa.');
                }
                $payments->approveManual($locked, $request->user());
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return back()->with('success', 'Pembayaran manual disetujui.');
    }

    public function reject(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->scope->authorize($request->user(), $payment->branch_id ?? $payment->order?->branch_id);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            DB::transaction(function () use ($payment, $payments, $request, $data) {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                if ($locked->provider !== 'manual' || $locked->status !== PaymentStatus::Pending) {
                    throw new \DomainException('Hanya pembayaran transfer manual yang menunggu verifikasi dapat ditolak.');
                }
                $payments->rejectManual($locked, $request->user(), $data['reason']);
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return back()->with('success', 'Pembayaran manual ditolak.');
    }

    /**
     * Reconcile a DOIT payment against the provider API (GET /v1/payments/{id})
     * when a webhook was lost or delayed. Safe to run repeatedly — it is
     * idempotent and only changes state when the provider's state differs.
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
