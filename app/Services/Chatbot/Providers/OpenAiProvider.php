<?php

namespace App\Services\Chatbot\Providers;

use App\Models\ChatbotSetting;
use Illuminate\Support\Facades\Http;

class OpenAiProvider implements ChatbotProviderInterface
{
    public function name(): string
    {
        return 'openai';
    }

    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null): string
    {
        $baseUrl = $this->baseUrl($endpoint);
        $resolvedModel = filled($model) ? (string) $model : ChatbotSetting::defaultModel($this->name());

        $response = Http::baseUrl($baseUrl)
            ->withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->retry(1, 250, throw: false)
            ->post('/chat/completions', [
                'model' => $resolvedModel,
                'messages' => $messages,
                'temperature' => 0.2,
                'max_tokens' => 600,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('OpenAI error: HTTP '.$response->status());
        }

        return (string) data_get($response->json(), 'choices.0.message.content', '');
    }

    public function testConnection(string $apiKey, ?string $model = null, ?string $endpoint = null): bool
    {
        try {
            return Http::baseUrl($this->baseUrl($endpoint))
                ->withToken($apiKey)
                ->acceptJson()
                ->timeout(15)
                ->get('/models')
                ->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function baseUrl(?string $endpoint): string
    {
        $url = rtrim(filled($endpoint) ? (string) $endpoint : 'https://api.openai.com/v1', '/');

        return str_ends_with($url, '/chat/completions')
            ? substr($url, 0, -strlen('/chat/completions'))
            : $url;
    }
}
