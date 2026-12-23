<?php

namespace App\Services\Chatbot\Providers;

use Illuminate\Support\Facades\Http;

class OpenAiProvider implements ChatbotProviderInterface
{
    public function name(): string
    {
        return 'openai';
    }

    public function complete(string $apiKey, array $messages, array $tools): string
    {
        $response = Http::baseUrl('https://api.openai.com/v1')
            ->withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->retry(1, 250, throw: false)
            ->post('/chat/completions', [
                'model' => config('services.chatbot.openai_model', 'gpt-4o-mini'),
                'messages' => $messages,
                'temperature' => 0.2,
                'max_tokens' => 600,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('OpenAI error: HTTP '.$response->status());
        }

        return (string) data_get($response->json(), 'choices.0.message.content', '');
    }

    public function testConnection(string $apiKey): bool
    {
        try {
            return Http::baseUrl('https://api.openai.com/v1')
                ->withToken($apiKey)
                ->acceptJson()
                ->timeout(15)
                ->get('/models')
                ->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
