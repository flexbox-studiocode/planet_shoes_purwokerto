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
     * @throws \RuntimeException on transport/auth/rate-limit error
     */
    public function complete(string $apiKey, array $messages, array $tools, ?string $model = null, ?string $endpoint = null): string;

    /**
     * Cek koneksi/validitas kunci API tanpa memanggil completion penuh.
     * Mengembalikan true jika provider menerima kunci.
     */
    public function testConnection(string $apiKey, ?string $model = null, ?string $endpoint = null): bool;
}
