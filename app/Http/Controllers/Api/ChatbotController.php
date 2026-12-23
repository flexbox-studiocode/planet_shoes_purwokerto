<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatbotConversation;
use App\Models\ChatbotMessage;
use App\Models\ChatbotSetting;
use App\Services\Chatbot\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class ChatbotController extends Controller
{
    public function status(): JsonResponse
    {
        $setting = ChatbotSetting::query()->where('is_enabled', true)->first();

        return response()->json([
            'enabled' => $setting !== null,
            'provider' => $setting?->provider,
        ]);
    }

    public function message(Request $request, ChatbotService $chatbot): JsonResponse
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
        $sessionId = 'session-'.substr(hash('sha256', $request->ip().'|'.$request->userAgent()), 0, 16);

        $conversation = ChatbotConversation::firstOrCreate(
            ['customer_id' => $customer?->id, 'session_id' => $sessionId],
            ['last_activity_at' => now(), 'message_count' => 0],
        );

        $conversation->messages()->create([
            'role' => ChatbotMessage::ROLE_USER,
            'content' => $data['message'],
            'metadata' => [],
        ]);
        $conversation->increment('message_count');
        $conversation->update(['last_activity_at' => now()]);

        $reply = $chatbot->reply($conversation, $customer, $data['message']);

        $conversation->messages()->create([
            'role' => ChatbotMessage::ROLE_ASSISTANT,
            'content' => $reply['text'],
            'metadata' => ['provider' => $reply['provider']],
        ]);
        $conversation->increment('message_count');

        return response()->json([
            'text' => $reply['text'],
            'provider' => $reply['provider'],
        ]);
    }
}
