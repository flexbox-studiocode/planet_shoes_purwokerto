<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotConversation;
use App\Models\ChatbotMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiConversationController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $visitorType = (string) $request->query('visitor_type', 'all');

        $conversations = ChatbotConversation::query()
            ->with('customer')
            ->when($visitorType === 'customer', fn ($q) => $q->whereNotNull('customer_id'))
            ->when($visitorType === 'guest', fn ($q) => $q->whereNull('customer_id'))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(fn ($q) => $q
                    ->where('title', 'like', $like)
                    ->orWhere('session_id', 'like', $like)
                    ->orWhere('provider', 'like', $like)
                    ->orWhereHas('customer', fn ($cq) => $cq
                        ->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)));
            })
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.ai.conversations.index', [
            'conversations' => $conversations,
            'stats' => [
                'totalConversations' => ChatbotConversation::query()->count(),
                'totalMessages' => ChatbotMessage::query()->count(),
                'customerConversations' => ChatbotConversation::query()->whereNotNull('customer_id')->count(),
                'todayConversations' => ChatbotConversation::query()->where('last_activity_at', '>=', now()->startOfDay())->count(),
            ],
            'filters' => [
                'q' => $search,
                'visitor_type' => $visitorType,
            ],
        ]);
    }

    public function show(ChatbotConversation $conversation): View
    {
        $conversation->load(['customer', 'messages']);

        return view('admin.ai.conversations.show', [
            'conversation' => $conversation,
        ]);
    }

    public function destroy(ChatbotConversation $conversation): RedirectResponse
    {
        $conversation->delete();

        return redirect()->route('admin.ai.conversations.index')->with('success', 'Riwayat percakapan AI berhasil dihapus.');
    }
}
