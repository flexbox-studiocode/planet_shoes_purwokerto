<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatbotConversation;
use App\Models\ChatbotMessage;
use App\Models\ChatbotSetting;
use App\Services\Branch\BranchContext;
use App\Services\Chatbot\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChatbotController extends Controller
{
    public const SESSION_KEY = 'chatbot_session_id';

    public function status(): JsonResponse
    {
        $setting = ChatbotSetting::query()->where('is_enabled', true)->first();
        $config = ChatbotSetting::widgetConfig();

        return response()->json([
            'enabled' => $setting !== null,
            'provider' => $setting?->provider,
            'popup_enabled' => $config['popup_enabled'],
            'display_name' => $config['display_name'],
            'chat_url' => route('ai.chat'),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $sessionId = $request->session()->get(self::SESSION_KEY);
        $conversation = $sessionId ? ChatbotConversation::query()
            ->where('customer_id', $request->user('customer')?->id)
            ->where('session_id', $sessionId)
            ->first() : null;

        $messages = $conversation?->messages()
            ->whereIn('role', [ChatbotMessage::ROLE_USER, ChatbotMessage::ROLE_ASSISTANT])
            ->reorder('id', 'desc')
            ->limit(40)
            ->get(['id', 'role', 'content', 'metadata'])
            ->reverse()
            ->values()
            ->map(fn (ChatbotMessage $message) => [
                'role' => $message->role,
                'text' => $message->content,
                'branch' => data_get($message->metadata, 'branch'),
            ]);

        return response()->json(['messages' => $messages ?? []])
            ->header('Cache-Control', 'private, no-store');
    }

    public function message(Request $request, ChatbotService $chatbot, BranchContext $branches): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'message.required' => 'Pesan wajib diisi.',
            'message.max' => 'Pesan terlalu panjang (maksimal 2000 karakter).',
        ]);

        $key = 'chatbot:'.($request->user('customer')?->id ?? $request->ip());
        if (RateLimiter::tooManyAttempts($key, 20)) {
            throw ValidationException::withMessages([
                'message' => 'Terlalu banyak permintaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }
        RateLimiter::hit($key, 60);

        $customer = $request->user('customer');
        $sessionId = self::resolveSessionId($request);
        // Active branch always comes from server-validated BranchContext, never
        // from unvalidated request payload fields or user message text.
        $activeBranch = $branches->current();

        $conversation = ChatbotConversation::firstOrCreate(
            ['customer_id' => $customer?->id, 'session_id' => $sessionId],
            ['last_activity_at' => now(), 'message_count' => 0],
        );

        $conversation->messages()->create([
            'role' => ChatbotMessage::ROLE_USER,
            'content' => $data['message'],
            'metadata' => array_filter([
                'branch' => $activeBranch?->slug,
            ]),
        ]);
        $conversation->increment('message_count');

        $conversationUpdates = ['last_activity_at' => now()];
        if (blank($conversation->title)) {
            $conversationUpdates['title'] = Str::limit(trim($data['message']), 80);
        }
        $conversation->update($conversationUpdates);

        $reply = $chatbot->reply($conversation, $customer, $data['message'], $activeBranch);

        $conversation->messages()->create([
            'role' => ChatbotMessage::ROLE_ASSISTANT,
            'content' => $reply['text'],
            'metadata' => array_filter([
                'provider' => $reply['provider'],
                'products' => $reply['products'] ?? [],
                'branch' => $activeBranch?->slug,
            ], fn ($value) => $value !== null && $value !== []),
        ]);
        $conversation->increment('message_count');

        return response()->json([
            'text' => $reply['text'],
            'provider' => $reply['provider'],
            'products' => $reply['products'] ?? [],
            'conversation_id' => $conversation->id,
            'source' => $reply['source'] ?? 'ai',
            'branch' => $activeBranch ? [
                'slug' => $activeBranch->slug,
                'name' => $activeBranch->name,
            ] : null,
        ]);
    }

    public function reset(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, 'session-'.Str::random(32));
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('ai.chat');
    }

    public static function resolveSessionId(Request $request): string
    {
        return $request->session()->remember(
            self::SESSION_KEY,
            fn () => 'session-'.Str::random(32),
        );
    }
}
