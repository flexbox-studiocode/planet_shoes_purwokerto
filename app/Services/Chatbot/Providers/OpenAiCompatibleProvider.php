<?php

namespace App\Services\Chatbot\Providers;

use App\Models\ChatbotSetting;
use Illuminate\Support\Facades\Http;

class OpenAiCompatibleProvider implements ChatbotProviderInterface
{
    public function name(): string
    {
        return 'openai_compatible';
    }

    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null): string
    {
        $url = $this->chatUrl($endpoint);
        $resolvedModel = filled($model) ? (string) $model : ChatbotSetting::defaultModel($this->name());

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->retry(1, 250, throw: false)
            ->post($url, [
                'model' => $resolvedModel,
                'messages' => $messages,
                'temperature' => 0.2,
                'max_tokens' => 600,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('OpenAI Compatible error: HTTP '.$response->status());
        }

        return (string) data_get($response->json(), 'choices.0.message.content', '');
    }

    public function testConnection(string $apiKey, ?string $model = null, ?string $endpoint = null): bool
    {
        try {
            $modelsUrl = $this->modelsUrl($endpoint);

            return Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(15)
                ->get($modelsUrl)
                ->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function chatUrl(?string $endpoint): string
    {
        $base = rtrim(filled($endpoint) ? (string) $endpoint : ChatbotSetting::defaultEndpoint($this->name()), '/');

        if (str_ends_with($base, '/chat/completions')) {
            return $base;
        }

        return $base.'/chat/completions';
    }

    private function modelsUrl(?string $endpoint): string
    {
        $base = rtrim(filled($endpoint) ? (string) $endpoint : ChatbotSetting::defaultEndpoint($this->name()), '/');

        if (str_ends_with($base, '/chat/completions')) {
            $base = substr($base, 0, -strlen('/chat/completions'));
        }

        return $base.'/models';
    }
}
