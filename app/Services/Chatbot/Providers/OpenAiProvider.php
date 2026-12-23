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

    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null, array $config = []): string
    {
        $baseUrl = $this->baseUrl($endpoint);
        $resolvedModel = filled($model) ? (string) $model : ChatbotSetting::defaultModel($this->name());

        $response = Http::baseUrl($baseUrl)
            ->withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(($config['timeout_seconds'] ?? 30))
            ->retry(1, 250, throw: false)
            ->post('/chat/completions', [
                'model' => $resolvedModel,
                'messages' => $messages,
                'temperature' => $config['temperature'] ?? 0.2,
                'max_tokens' => $config['max_tokens'] ?? 600,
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

    public function listModels(string $apiKey, ?string $endpoint = null): array
    {
        try {
            $response = Http::baseUrl($this->baseUrl($endpoint))
                ->withToken($apiKey)
                ->acceptJson()
                ->timeout(15)
                ->get('/models');
        } catch (\Throwable) {
            throw new \RuntimeException('OpenAI tidak dapat dihubungi.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new \RuntimeException('Kunci API OpenAI ditolak oleh provider.');
        }

        if (! $response->successful()) {
            throw new \RuntimeException('Provider OpenAI gagal memuat daftar model (HTTP '.$response->status().').');
        }

        $models = collect((array) data_get($response->json(), 'data', []))
            ->map(fn ($m) => is_array($m) ? ($m['id'] ?? null) : null)
            ->filter(fn ($m) => is_string($m) && $m !== '')
            ->values()
            ->all();

        if ($models === []) {
            throw new \RuntimeException('Provider OpenAI tidak mengembalikan model yang dapat dipakai.');
        }

        return $models;
    }

    private function baseUrl(?string $endpoint): string
    {
        $url = rtrim(filled($endpoint) ? (string) $endpoint : 'https://api.openai.com/v1', '/');

        return str_ends_with($url, '/chat/completions')
            ? substr($url, 0, -strlen('/chat/completions'))
            : $url;
    }
}
