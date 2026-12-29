<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\MembershipApplication;
use App\Models\MembershipHistory;
use App\Services\Member\MembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CMS for the manual membership workflow: dashboard, member list,
 * applications, decisions (approve/reject/suspend/reactivate/extend) and
 * the audit trail.
 */
class MembershipController extends Controller
{
    public function __construct(private readonly MembershipService $membership) {}

    /**
     * Membership dashboard: stats + member list (status/search filters) +
     * pending applications + audit trail.
     *
     * The member list keeps the legacy behaviour the admin already relies on:
     *  - status=active (default) → members with an unexpired membership
     *  - status=inactive         → members whose membership_ends_at is in the past
     *  - status=all              → every registered member
     *  - q=#ID / name / email / phone search
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:active,inactive,all,pending,rejected,expired,suspended'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'sort' => ['nullable', 'string', 'in:name,submitted_at,status,membership_starts_at'],
            'direction' => ['nullable', 'string', 'in:asc,desc'],
        ]);

        // Flip due memberships to "expired" before counting/listing so stats
        // and filters never disagree.
        MembershipService::expireDue();

        $status = $validated['status'] ?? 'active';
        $search = trim((string) ($validated['q'] ?? ''));

        $stats = [
            'total' => Customer::query()->whereIn('membership_status', ['active', 'expired', 'suspended'])->count(),
            'active' => Customer::query()->where('membership_status', 'active')
                ->where(fn ($query) => $query->whereNull('membership_ends_at')->orWhere('membership_ends_at', '>=', now()))->count(),
            'pending' => MembershipApplication::query()->where('status', MembershipApplication::STATUS_PENDING)->count(),
            'rejected' => MembershipApplication::query()->where('status', MembershipApplication::STATUS_REJECTED)->count(),
            'expired' => Customer::query()->where('membership_status', 'expired')->count(),
            'suspended' => Customer::query()->where('membership_status', 'suspended')->count(),
        ];

        $registered = Customer::query()->whereNotNull('membership_status')->whereNotIn('membership_status', ['', '0']);

        $membersQuery = match ($status) {
            'all' => $registered,
            'inactive' => (clone $registered)->whereNotNull('membership_ends_at')->where('membership_ends_at', '<', now()),
            'pending' => (clone $registered)->where('membership_status', 'pending'),
            'rejected' => (clone $registered)->where('membership_status', 'rejected'),
            'expired' => (clone $registered)->where('membership_status', 'expired'),
            'suspended' => (clone $registered)->where('membership_status', 'suspended'),
            default => (clone $registered)->where(fn ($query) => $query->whereNull('membership_ends_at')->orWhere('membership_ends_at', '>=', now())),
        };

        $members = $membersQuery
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.$search.'%';
                $id = ltrim($search, '#');
                $query->where(function ($q) use ($term, $id) {
                    $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term);
                    if (ctype_digit($id)) {
                        $q->orWhere('id', $id);
                    }
                });
            })
            ->latest('membership_starts_at')
            ->paginate(20)
            ->withQueryString();

        $applications = MembershipApplication::query()
            ->with(['customer', 'reviewer'])
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.$search.'%';
                $query->where(fn ($sub) => $sub
                    ->where('application_number', 'like', $term)
                    ->orWhere('applicant_name', 'like', $term)
                    ->orWhere('applicant_email', 'like', $term)
                    ->orWhere('applicant_phone', 'like', $term));
            })
            ->when(isset($validated['from']), fn ($query) => $query->whereDate('submitted_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($query) => $query->whereDate('submitted_at', '<=', $validated['to']))
            ->when(in_array($status, ['pending', 'rejected'], true), fn ($query) => $query->where('status', $status))
            ->orderBy($validated['sort'] ?? 'submitted_at', $validated['direction'] ?? 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        $histories = MembershipHistory::query()
            ->with(['customer', 'actor', 'application'])
            ->latest('id')
            ->limit(12)
            ->get();

        return view('admin.membership.index', [
            'stats' => $stats,
            'members' => $members,
            'totalMembers' => $stats['total'],
            'activeMembers' => $stats['active'],
            'status' => $status,
            'applications' => $applications,
            'histories' => $histories,
            'filters' => [
                'q' => $search,
                'status' => $status,
                'from' => $validated['from'] ?? '',
                'to' => $validated['to'] ?? '',
                'sort' => $validated['sort'] ?? 'submitted_at',
                'direction' => $validated['direction'] ?? 'desc',
            ],
        ]);
    }

    public function show(MembershipApplication $application): View
    {
        $application->load(['customer', 'reviewer']);

        $histories = MembershipHistory::query()
            ->with(['actor', 'application'])
            ->where('customer_id', $application->customer_id)
            ->latest('id')
            ->get();

        return view('admin.membership.show', [
            'application' => $application,
            'histories' => $histories,
        ]);
    }

    public function approve(Request $request, MembershipApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'note.max' => 'Catatan maksimal 500 karakter.',
        ]);

        try {
            $this->membership->approveApplication($application, $request->user(), $data['note'] ?? null);
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.members.applications.show', $application)
            ->with('success', 'Permohonan '.$application->application_number.' disetujui. Membership pelanggan aktif selama '.MembershipService::DEFAULT_DURATION_MONTHS.' bulan (3 tahun).');
    }

    public function paymentProof(Request $request, MembershipApplication $application): StreamedResponse
    {
        if (! $application->hasPaymentProof()) {
            abort(404);
        }

        $disk = Storage::disk(MembershipService::PROOF_DISK);
        if (! $disk->exists($application->payment_proof_path)) {
            abort(404);
        }

        $filename = $application->payment_proof_original_name ?: basename($application->payment_proof_path);
        $headers = [
            'Content-Type' => $application->payment_proof_mime ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('download')) {
            return $disk->download($application->payment_proof_path, $filename, $headers);
        }

        return $disk->response($application->payment_proof_path, $filename, $headers);
    }

    public function reject(Request $request, MembershipApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.required' => 'Alasan penolakan wajib diisi.',
            'reason.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        try {
            $this->membership->rejectApplication($application, $request->user(), $data['reason'], $data['note'] ?? null);
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.members.applications.show', $application)
            ->with('success', 'Permohonan '.$application->application_number.' ditolak. Alasan tersimpan dan terlihat oleh pelanggan.');
    }

    public function suspend(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'reason.required' => 'Alasan penangguhan wajib diisi.',
        ]);

        try {
            $this->membership->suspend($customer, $request->user(), $data['reason']);
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Membership '.$customer->name.' ditangguhkan.');
    }

    public function reactivate(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->membership->reactivate($customer, $request->user(), $data['note'] ?? null);
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Membership '.$customer->name.' diaktifkan kembali.');
    }

    public function extend(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'months' => ['required', 'integer', 'min:1', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'months.required' => 'Jumlah bulan perpanjangan wajib diisi.',
            'months.min' => 'Minimal perpanjang 1 bulan.',
            'months.max' => 'Maksimal perpanjang 120 bulan.',
        ]);

        try {
            $this->membership->extend($customer, $request->user(), (int) $data['months'], $data['note'] ?? null);
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Membership '.$customer->name.' diperpanjang '.$data['months'].' bulan.');
    }
}
