<?php

namespace App\Services\Chatbot\Providers;

use Illuminate\Support\Facades\Http;

class ClaudeProvider implements ChatbotProviderInterface
{
    public function name(): string
    {
        return 'claude';
    }

    public function complete(string $apiKey, array $messages, array $tools): string
    {
        $system = collect($messages)->where('role', 'system')->pluck('content')->implode("\n\n");
        $contents = collect($messages)
            ->where('role', '!=', 'system')
            ->map(fn ($m) => ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => (string) $m['content']])
            ->values()
            ->all();

        $response = Http::baseUrl('https://api.anthropic.com/v1')
            ->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->post('/messages', array_filter([
                'model' => config('services.chatbot.claude_model', 'claude-3-5-haiku-latest'),
                'max_tokens' => 600,
                'system' => $system !== '' ? $system : null,
                'messages' => $contents,
            ]));

        if (! $response->successful()) {
            throw new \RuntimeException('Claude error: HTTP '.$response->status());
        }

        return (string) data_get($response->json(), 'content.0.text', '');
    }

    public function testConnection(string $apiKey): bool
    {
        try {
            return Http::baseUrl('https://api.anthropic.com/v1')
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                ])
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post('/messages', [
                    'model' => config('services.chatbot.claude_model', 'claude-3-5-haiku-latest'),
                    'max_tokens' => 1,
                    'messages' => [['role' => 'user', 'content' => 'ping']],
                ])
                ->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
