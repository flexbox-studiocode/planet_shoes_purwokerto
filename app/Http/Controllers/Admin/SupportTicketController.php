<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function index(Request $request): View
    {
        $tickets = SupportTicket::query()
            ->with(['customer', 'assignee'])
            ->withCount('messages')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('ticket_number', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.operations.tickets', [
            'tickets' => $tickets,
            'counts' => SupportTicket::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['customer', 'order', 'assignee', 'messages' => fn ($q) => $q->with(['author', 'customer'])->oldest()]);

        return view('admin.operations.ticket-show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'is_internal' => ['nullable', 'boolean'],
        ]);

        if ($ticket->isClosed()) {
            return back()->withErrors(['body' => 'Tiket sudah selesai atau ditutup.']);
        }

        SupportTicketMessage::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_internal' => (bool) ($data['is_internal'] ?? false),
        ]);

        if (! ($data['is_internal'] ?? false)) {
            $ticket->update(['status' => SupportTicket::STATUS_WAITING_CUSTOMER]);
        }

        return back()->with('success', 'Balasan disimpan.');
    }

    public function updateStatus(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', SupportTicket::STATUSES)],
            'assigned_to' => ['nullable', 'exists:users,id'],
        ]);

        $ticket->update([
            'status' => $data['status'],
            'assigned_to' => $data['assigned_to'] ?? $ticket->assigned_to,
            'closed_at' => in_array($data['status'], [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED], true)
                ? ($ticket->closed_at ?? now())
                : null,
        ]);

        return back()->with('success', 'Status tiket diperbarui.');
    }
}
