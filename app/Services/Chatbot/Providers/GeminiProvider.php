<?php

namespace App\Services\Chatbot\Providers;

use Illuminate\Support\Facades\Http;

class GeminiProvider implements ChatbotProviderInterface
{
    public function name(): string
    {
        return 'gemini';
    }

    public function complete(string $apiKey, array $messages, array $tools): string
    {
        $model = config('services.chatbot.gemini_model', 'gemini-1.5-flash');
        $system = collect($messages)->where('role', 'system')->pluck('content')->implode("\n\n");
        $contents = collect($messages)
            ->where('role', '!=', 'system')
            ->map(fn ($m) => [
                'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) $m['content']]],
            ])
            ->values()
            ->all();

        $response = Http::baseUrl('https://generativelanguage.googleapis.com/v1beta')
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->post('/models/'.$model.':generateContent?key='.urlencode($apiKey), array_filter([
                'systemInstruction' => $system !== '' ? ['parts' => [['text' => $system]]] : null,
                'contents' => $contents,
                'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 600],
            ]));

        if (! $response->successful()) {
            throw new \RuntimeException('Gemini error: HTTP '.$response->status());
        }

        return (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
    }

    public function testConnection(string $apiKey): bool
    {
        try {
            return Http::baseUrl('https://generativelanguage.googleapis.com/v1beta')
                ->acceptJson()
                ->timeout(15)
                ->get('/models?key='.urlencode($apiKey))
                ->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
