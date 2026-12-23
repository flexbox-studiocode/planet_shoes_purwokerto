<?php

namespace App\Services\Chatbot\Providers;

/**
 * Adapter seragam untuk semua provider AI (OpenAI, Gemini, Claude, DeepSeek,
 * dan endpoint OpenAI-compatible kustom).
 *
 * Semua provider memakai pola prompt-based JSON tool-calling yang sama:
 * 1. Kirim system prompt + tool definitions + riwayat ke model.
 * 2. Model menjawab JSON: {"tool": "...", "args": {...}} atau {"answer": "..."}.
 * 3. Server menjalankan tool lalu mengirim hasilnya balik ke model sampai
 *    model mengembalikan {"answer": "..."}.
 */
interface ChatbotProviderInterface
{
    /** Nama provider: openai | gemini | claude | deepseek | openai_compatible */
    public function name(): string;

    /**
     * Kirim prompt ke model. Mengembalikan konten teks mentah dari model.
     *
     *
     * @param  array  $config  Konfigurasi generasi: temperature, max_tokens, timeout_seconds
     *
     * @throws \RuntimeException on transport/auth/rate-limit error
     */
    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null, array $config = []): string;

    /**
     * Cek koneksi/validitas kunci API tanpa memanggil completion penuh.
     * Mengembalikan true jika provider menerima kunci.
     */
    public function testConnection(string $apiKey, ?string $model = null, ?string $endpoint = null): bool;

    /**
     * Ambil daftar model yang tersedia dari provider (endpoint resmi /models
     * bila ada). Mengembalikan daftar id model; melempar RuntimeException bila
     * kunci API ditolak atau provider tidak dapat dihubungi.
     *
     * @return list<string>
     *
     * @throws \RuntimeException
     */
    public function listModels(string $apiKey, ?string $endpoint = null): array;
}
