<?php

namespace App\Services\Chatbot\Providers;

use App\Models\ChatbotSetting;
use Illuminate\Support\Facades\Http;

class GeminiProvider implements ChatbotProviderInterface
{
    public function name(): string
    {
        return 'gemini';
    }

    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null): string
    {
        $resolvedModel = filled($model) ? (string) $model : ChatbotSetting::defaultModel($this->name());
        $system = collect($messages)->where('role', 'system')->pluck('content')->implode("\n\n");
        $contents = collect($messages)
            ->where('role', '!=', 'system')
            ->map(fn ($m) => [
                'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) $m['content']]],
            ])
            ->values()
            ->all();

        $response = Http::baseUrl($this->baseUrl($endpoint))
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->post('/models/'.rawurlencode($resolvedModel).':generateContent', array_filter([
                'systemInstruction' => $system !== '' ? ['parts' => [['text' => $system]]] : null,
                'contents' => $contents,
                'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 600],
            ]));

        if (! $response->successful()) {
            throw new \RuntimeException('Gemini error: HTTP '.$response->status());
        }

        return (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
    }

    public function testConnection(string $apiKey, ?string $model = null, ?string $endpoint = null): bool
    {
        try {
            return Http::baseUrl($this->baseUrl($endpoint))
                ->withHeaders(['x-goog-api-key' => $apiKey])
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
        $url = rtrim(filled($endpoint) ? (string) $endpoint : 'https://generativelanguage.googleapis.com/v1beta', '/');

        return str_ends_with($url, '/models')
            ? substr($url, 0, -strlen('/models'))
            : $url;
    }
}
