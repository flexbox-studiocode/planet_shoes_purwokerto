<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Singleton configuration for the AI chatbot (one row per provider).
 * The encrypted_api_key column holds the key encrypted at rest; it is never
 * exposed to the browser (masked in admin UI, absent from JSON responses).
 */
class ChatbotSetting extends Model
{
    public const PROVIDERS = ['openai', 'gemini', 'claude', 'deepseek'];

    protected $fillable = [
        'provider',
        'encrypted_api_key',
        'is_enabled',
    ];

    protected $hidden = ['encrypted_api_key'];

    protected function casts(): array
    {
        return [
            'encrypted_api_key' => 'encrypted',
            'is_enabled' => 'boolean',
        ];
    }
}
