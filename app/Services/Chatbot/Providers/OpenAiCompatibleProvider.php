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

    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null, array $config = []): string
    {
        $url = $this->chatUrl($endpoint);
        $resolvedModel = filled($model) ? (string) $model : ChatbotSetting::defaultModel($this->name());

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout($config['timeout_seconds'] ?? 30)
            ->retry(1, 250, throw: false)
            ->post($url, [
                'model' => $resolvedModel,
                'messages' => $messages,
                'temperature' => $config['temperature'] ?? 0.2,
                'max_tokens' => $config['max_tokens'] ?? 600,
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

    public function listModels(string $apiKey, ?string $endpoint = null): array
    {
        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(15)
                ->get($this->modelsUrl($endpoint));
        } catch (\Throwable) {
            throw new \RuntimeException('Endpoint OpenAI Compatible tidak dapat dihubungi.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new \RuntimeException('Kunci API ditolak oleh endpoint OpenAI Compatible.');
        }

        if (! $response->successful()) {
            throw new \RuntimeException('Endpoint OpenAI Compatible gagal memuat daftar model (HTTP '.$response->status().').');
        }

        $models = collect((array) data_get($response->json(), 'data', []))
            ->map(fn ($m) => is_array($m) ? ($m['id'] ?? null) : null)
            ->filter(fn ($m) => is_string($m) && $m !== '')
            ->values()
            ->all();

        if ($models === []) {
            throw new \RuntimeException('Endpoint OpenAI Compatible tidak mengembalikan model yang dapat dipakai.');
        }

        return $models;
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
