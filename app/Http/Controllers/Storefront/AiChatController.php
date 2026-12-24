<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\ChatbotConversation;
use App\Models\ChatbotSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

class AiChatController extends Controller
{
    use RendersStorefrontPage;

    public function show(Request $request): Response
    {
        $widgetConfig = [
            'display_name' => 'Planet AI',
            'welcome_message' => 'Halo! Saya Planet AI, asisten belanja Planet Shoes. Tanyakan rekomendasi sepatu, ukuran, stok, cabang, atau status pesanan Anda.',
            'system_prompt' => '',
            'popup_enabled' => true,
            'popup_label' => 'Tanya Planet AI',
            'popup_greeting' => 'Butuh rekomendasi sepatu? Tanya Planet AI!',
            'quick_prompts' => ChatbotSetting::defaultQuickPrompts(),
            'active_provider' => null,
            'active_model' => null,
            'is_active' => false,
        ];

        $conversation = null;
        $messages = collect();
        $customer = auth('customer')->user();

        if (Schema::hasTable('chatbot_settings')) {
            $widgetConfig = ChatbotSetting::widgetConfig();
        }

        if (Schema::hasTable('chatbot_conversations') && Schema::hasTable('chatbot_messages')) {
            $sessionId = ChatbotController::resolveSessionId($request);
            $conversation = ChatbotConversation::query()
                ->where('customer_id', $customer?->id)
                ->where('session_id', $sessionId)
                ->first();

            if ($conversation) {
                $messages = $conversation->messages()
                    ->whereIn('role', ['user', 'assistant'])
                    ->latest('id')
                    ->limit(40)
                    ->get()
                    ->reverse()
                    ->values();
            }
        }

        return $this->renderStorefront('ai-chat', 'ai.chat', $request, [
            'aiConfig' => $widgetConfig,
            'conversation' => $conversation,
            'chatMessages' => $messages,
            'customer' => $customer,
            'isReady' => (bool) $widgetConfig['is_active'],
        ]);
    }
}
