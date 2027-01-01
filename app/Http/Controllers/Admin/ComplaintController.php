<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\User;
use App\Services\Branch\BranchScope;
use App\Services\Support\ComplaintService;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin CMS complaint management: list with search/filters/pagination,
 * detail with conversation + internal notes, reply, status/priority/assignee.
 */
class ComplaintController extends Controller
{
    public function __construct(
        private ComplaintService $service,
        private readonly BranchScope $scope,
    ) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());

        $scoped = fn () => Complaint::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));

        $query = $scoped()->with([
            'customer:id,name,email,phone',
            'order:id,access_token,order_number,recipient_phone',
            'assignee:id,name',
        ]);

        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->trim().'%';
            $query->where(function ($q) use ($term) {
                $q->where('ticket_number', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }

        if ($request->filled('status') && array_key_exists($request->status, Complaint::STATUSES)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('priority') && array_key_exists($request->priority, Complaint::PRIORITIES)) {
            $query->where('priority', $request->priority);
        }

        if ($request->filled('category') && array_key_exists($request->category, Complaint::CATEGORIES)) {
            $query->where('category', $request->category);
        }

        if ($request->filled('assigned')) {
            if ($request->assigned === 'unassigned') {
                $query->whereNull('assigned_to');
            } elseif (ctype_digit((string) $request->assigned)) {
                $query->where('assigned_to', (int) $request->assigned);
            }
        }

        $complaints = $query->latest('id')->paginate(20)->withQueryString();

        $stats = [
            'total' => $scoped()->count(),
            'open' => $scoped()->where('status', 'open')->count(),
            'in_progress' => $scoped()->where('status', 'in_progress')->count(),
            'waiting_customer' => $scoped()->where('status', 'waiting_customer')->count(),
            'resolved' => $scoped()->where('status', 'resolved')->count(),
            'urgent' => $scoped()->where('priority', 'urgent')->count(),
        ];

        return view('admin.operations.complaints', [
            'complaints' => $complaints,
            'supportUsers' => $this->supportUsers($branchId),
            'stats' => $stats,
            'openCount' => $stats['open'] + $stats['in_progress'] + $stats['waiting_customer'],
        ]);
    }

    public function show(Complaint $complaint): View
    {
        $this->scope->authorize(request()->user(), $complaint->branch_id);

        $complaint->load([
            'customer',
            'order',
            'orderItem',
            'returnRequests',
            'assignee',
            'messages' => fn ($q) => $q->with('attachments')->orderBy('created_at'),
            'attachments',
        ]);

        return view('admin.operations.ticket-editor', [
            'complaint' => $complaint,
            'supportUsers' => $this->supportUsers($complaint->branch_id),
        ]);
    }

    public function reply(Request $request, Complaint $complaint): RedirectResponse
    {
        $this->scope->authorize($request->user(), $complaint->branch_id);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'is_internal_note' => ['nullable', 'boolean'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(Complaint::STATUSES))],
            'attachments' => ['nullable', 'array', 'max:'.ComplaintService::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'message.required' => 'Tulis balasan atau catatan internal.',
        ]);

        try {
            $this->service->adminReply(
                $request->user(),
                $complaint,
                [
                    'message' => $validated['message'],
                    'is_internal_note' => (bool) ($validated['is_internal_note'] ?? false),
                    'status' => $validated['status'] ?? null,
                ],
                $request->file('attachments', [])
            );
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.complaints.editor', $complaint)
            ->with('success', ($validated['is_internal_note'] ?? false) ? 'Catatan internal disimpan.' : 'Balasan terkirim ke pelanggan.');
    }

    public function update(Request $request, Complaint $complaint): RedirectResponse
    {
        $this->scope->authorize($request->user(), $complaint->branch_id);

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(Complaint::STATUSES))],
            'priority' => ['nullable', 'string', 'in:'.implode(',', array_keys(Complaint::PRIORITIES))],
            'assigned_to' => ['nullable', 'integer'],
            'whatsapp_consultation_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->service->updateComplaint($complaint, $validated);

        return back()->with('success', 'Tiket diperbarui.');
    }

    public function attachment(Complaint $complaint, ComplaintAttachment $attachment): StreamedResponse
    {
        $this->scope->authorize(request()->user(), $complaint->branch_id);

        if ($attachment->complaint_id !== $complaint->id) {
            abort(404);
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($attachment->stored_path)) {
            abort(404);
        }

        return $disk->download($attachment->stored_path, $attachment->original_filename, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Branch-scoped assignable support users (Super Admins + users of the same branch).
     *
     * @return Collection<int, User>
     */
    private function supportUsers(?int $branchId = null)
    {
        return User::query()
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_SERVICE])
            ->where('is_active', true)
            ->when($branchId !== null, function ($q) use ($branchId) {
                $q->where(fn ($inner) => $inner->whereNull('branch_id')->orWhere('branch_id', $branchId));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'branch_id']);
    }
}
