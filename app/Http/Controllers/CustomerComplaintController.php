<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Services\Support\ComplaintService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer-facing complaint endpoints, called from the account hub via
 * fetch() (JSON) with the customer session. Every query is scoped to the
 * authenticated customer; a ticket from another account returns 404.
 */
class CustomerComplaintController extends Controller
{
    public function __construct(private ComplaintService $service) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $request->user('customer');

        $complaints = Complaint::query()
            ->with(['messages' => fn ($q) => $q->where('is_internal_note', false)->with('attachments'), 'order'])
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $complaints->map(fn (Complaint $complaint) => $this->present($complaint))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $customer = $request->user('customer');

        $validated = $request->validate([
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(Complaint::CATEGORIES))],
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'order_number' => ['nullable', 'string', 'max:60'],
            'attachments' => ['nullable', 'array', 'max:'.ComplaintService::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'category.required' => 'Pilih topik pengaduan.',
            'category.in' => 'Topik pengaduan tidak dikenal.',
            'subject.required' => 'Subjek pengaduan wajib diisi.',
            'message.required' => 'Ceritakan kendala Anda.',
            'message.min' => 'Ceritakan kendala Anda minimal 10 karakter.',
            'attachments.*.mimes' => 'Lampiran harus berupa JPG, PNG, WEBP, atau PDF.',
            'attachments.*.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        try {
            $complaint = $this->service->create($customer, $validated, $request->file('attachments', []));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['complaint' => $exception->getMessage()]);
        }

        $complaint->load(['messages.attachments', 'order']);

        if (! $request->expectsJson()) {
            return redirect()
                ->route('customer.profile')
                ->withFragment('pengaduan')
                ->with('success', 'Pengaduan berhasil dikirim. Nomor tiket: '.$complaint->ticket_number);
        }

        return response()->json([
            'message' => 'Pengaduan berhasil dikirim. Nomor tiket: '.$complaint->ticket_number,
            'data' => $this->present($complaint),
        ], 201);
    }

    public function show(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorizeOwnership($request, $complaint);

        $complaint->load(['messages' => fn ($q) => $q->where('is_internal_note', false)->with('attachments'), 'order']);

        return response()->json(['data' => $this->present($complaint)]);
    }

    public function reply(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorizeOwnership($request, $complaint);

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.ComplaintService::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'message.required' => 'Tulis balasan Anda.',
        ]);

        try {
            $this->service->customerReply($request->user('customer'), $complaint, $validated['message'], $request->file('attachments', []));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['message' => $exception->getMessage()]);
        }

        $complaint->load(['messages' => fn ($q) => $q->where('is_internal_note', false)->with('attachments'), 'order']);

        if (! $request->expectsJson()) {
            return redirect()
                ->route('customer.profile')
                ->withFragment('pengaduan')
                ->with('success', 'Balasan terkirim.');
        }

        return response()->json([
            'message' => 'Balasan terkirim.',
            'data' => $this->present($complaint),
        ]);
    }

    /**
     * Download an attachment with ownership verified and no public URL.
     */
    public function attachment(Request $request, Complaint $complaint, ComplaintAttachment $attachment): StreamedResponse|RedirectResponse
    {
        $this->authorizeOwnership($request, $complaint);

        if ($attachment->complaint_id !== $complaint->id) {
            abort(404);
        }

        // Never expose an internal/admin attachment to the customer.
        if ($attachment->uploaded_by_type !== ComplaintAttachment::UPLOADER_CUSTOMER
            && $attachment->message?->is_internal_note) {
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

    private function authorizeOwnership(Request $request, Complaint $complaint): void
    {
        if ($complaint->customer_id !== $request->user('customer')->id) {
            abort(404);
        }
    }

    private function present(Complaint $complaint): array
    {
        return [
            'id' => $complaint->id,
            'ticket_number' => $complaint->ticket_number,
            'category' => $complaint->category,
            'category_label' => $complaint->categoryLabel(),
            'subject' => $complaint->subject,
            'status' => $complaint->status,
            'status_label' => $complaint->statusLabel(),
            'priority' => $complaint->priority,
            'order_number' => $complaint->order?->order_number,
            'created_at' => $complaint->created_at?->toIso8601String(),
            'created_label' => $complaint->created_at?->locale('id')->translatedFormat('j F Y H:i'),
            'can_reply' => $complaint->customerCanReply(),
            'attachments' => $complaint->messages
                ->flatMap(fn ($message) => $message->attachments->map(fn ($attachment) => [
                    'id' => $attachment->id,
                    'filename' => $attachment->original_filename,
                    'size' => $attachment->size,
                    'url' => route('customer.complaints.attachment', [$complaint, $attachment]),
                ]))
                ->values()
                ->all(),
            'messages' => $complaint->messages->map(fn ($message) => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'is_admin' => $message->sender_type === 'admin',
                'message' => $message->message,
                'created_at' => $message->created_at?->toIso8601String(),
                'created_label' => $message->created_at?->locale('id')->translatedFormat('j F Y H:i'),
                'attachments' => $message->attachments->map(fn ($attachment) => [
                    'id' => $attachment->id,
                    'filename' => $attachment->original_filename,
                    'size' => $attachment->size,
                    'url' => route('customer.complaints.attachment', [$complaint, $attachment]),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
