<?php

namespace App\Services\Chatbot\Providers;

use App\Models\ChatbotSetting;
use Illuminate\Support\Facades\Http;

class ClaudeProvider implements ChatbotProviderInterface
{
    public function name(): string
    {
        return 'claude';
    }

    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null, array $config = []): string
    {
        $resolvedModel = filled($model) ? (string) $model : ChatbotSetting::defaultModel($this->name());
        $system = collect($messages)->where('role', 'system')->pluck('content')->implode("\n\n");
        $contents = collect($messages)
            ->where('role', '!=', 'system')
            ->map(fn ($m) => ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => (string) $m['content']])
            ->values()
            ->all();

        $response = Http::baseUrl($this->baseUrl($endpoint))
            ->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->acceptJson()
            ->asJson()
            ->timeout($config['timeout_seconds'] ?? 30)
            ->post('/messages', array_filter([
                'model' => $resolvedModel,
                'max_tokens' => $config['max_tokens'] ?? 600,
                'temperature' => $config['temperature'] ?? 0.2,
                'system' => $system !== '' ? $system : null,
                'messages' => $contents,
            ]));

        if (! $response->successful()) {
            throw new \RuntimeException('Claude error: HTTP '.$response->status());
        }

        return (string) data_get($response->json(), 'content.0.text', '');
    }

    public function testConnection(string $apiKey, ?string $model = null, ?string $endpoint = null): bool
    {
        $resolvedModel = filled($model) ? (string) $model : ChatbotSetting::defaultModel($this->name());

        try {
            return Http::baseUrl($this->baseUrl($endpoint))
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                ])
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post('/messages', [
                    'model' => $resolvedModel,
                    'max_tokens' => 1,
                    'messages' => [['role' => 'user', 'content' => 'ping']],
                ])
                ->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    public function listModels(string $apiKey, ?string $endpoint = null): array
    {
        try {
            $response = Http::baseUrl($this->baseUrl($endpoint))
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                ])
                ->acceptJson()
                ->timeout(15)
                ->get('/models');
        } catch (\Throwable) {
            throw new \RuntimeException('Anthropic Claude tidak dapat dihubungi.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new \RuntimeException('Kunci API Anthropic Claude ditolak oleh provider.');
        }

        if (! $response->successful()) {
            throw new \RuntimeException('Provider Anthropic Claude gagal memuat daftar model (HTTP '.$response->status().').');
        }

        $models = collect((array) data_get($response->json(), 'data', []))
            ->map(fn ($m) => is_array($m) ? ($m['id'] ?? null) : null)
            ->filter(fn ($m) => is_string($m) && $m !== '')
            ->values()
            ->all();

        if ($models === []) {
            throw new \RuntimeException('Provider Anthropic Claude tidak mengembalikan model yang dapat dipakai.');
        }

        return $models;
    }

    private function baseUrl(?string $endpoint): string
    {
        $url = rtrim(filled($endpoint) ? (string) $endpoint : 'https://api.anthropic.com/v1', '/');

        return str_ends_with($url, '/messages')
            ? substr($url, 0, -strlen('/messages'))
            : $url;
    }
}
