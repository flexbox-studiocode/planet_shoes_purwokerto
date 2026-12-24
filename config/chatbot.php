<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Provider AI Configuration
    |--------------------------------------------------------------------------
    |
    | Centralized configuration for all supported AI providers. This replaces
    | duplicated hardcoded URLs and model lists scattered across providers,
    | controllers, and the admin UI.
    |
    */

    'providers' => [

        'openai' => [
            'label' => 'OpenAI',
            'base_endpoint' => 'https://api.openai.com/v1',
            'models_path' => '/models',
            'chat_path' => '/chat/completions',
            'default_model' => env('CHATBOT_OPENAI_MODEL', 'gpt-4o-mini'),
            'supports_discovery' => true,
            'chat_model_allowlist' => [
                '/^(gpt-[\w.-]+|o[134][\w.-]*|chatgpt-[\w.-]+)$/i',
            ],
            'blocked_model_patterns' => [
                '/embedding|dall-e|whisper|tts|audio|image|moderation|realtime|search|codex|transcribe|sora/i',
            ],
            'fallback_models' => ['gpt-4o-mini', 'gpt-4.1-mini', 'gpt-4.1-nano', 'gpt-4o'],
        ],

        'gemini' => [
            'label' => 'Google Gemini',
            'base_endpoint' => 'https://generativelanguage.googleapis.com/v1beta',
            'models_path' => '/models',
            'chat_path' => null, // Gemini uses POST /models/{model}:generateContent; discovery GET /models separate
            'supports_discovery' => true,
            'chat_model_allowlist' => [
                '/^gemini-[\w.-]+$/i',
            ],
            'blocked_model_patterns' => [
                '/embedding|imagen|veo|aqa|learnlm|palm|vision|tuned-/i',
            ],
            'fallback_models' => ['gemini-2.5-flash-lite', 'gemini-2.0-flash', 'gemini-2.5-flash'],
        ],

        'claude' => [
            'label' => 'Anthropic Claude',
            'base_endpoint' => 'https://api.anthropic.com/v1',
            'models_path' => '/models',
            'chat_path' => '/messages',
            'default_model' => env('CHATBOT_CLAUDE_MODEL', 'claude-3-5-haiku-latest'),
            'supports_discovery' => true,
            'chat_model_allowlist' => [
                '/^claude-[\w.-]+$/i',
            ],
            'blocked_model_patterns' => [
                '/embedding|artifacts/i',
            ],
            'fallback_models' => ['claude-3-5-haiku-latest', 'claude-haiku-4-5', 'claude-sonnet-4-5', 'claude-opus-4-1'],
        ],

        'deepseek' => [
            'label' => 'DeepSeek',
            'base_endpoint' => 'https://api.deepseek.com/v1',
            'models_path' => '/models',
            'chat_path' => '/chat/completions',
            'default_model' => env('CHATBOT_DEEPSEEK_MODEL', 'deepseek-chat'),
            'supports_discovery' => true,
            'chat_model_allowlist' => [
                '/^deepseek-[\w.-]+$/i',
            ],
            'blocked_model_patterns' => [
                '/embedding|math|codemod|v3.*preview/i',
            ],
            'fallback_models' => ['deepseek-chat', 'deepseek-reasoner'],
        ],

        'openai_compatible' => [
            'label' => 'OpenAI Compatible',
            'base_endpoint' => 'https://openrouter.ai/api/v1',
            'models_path' => '/v1/models',
            'chat_path' => '/chat/completions',
            'default_model' => env('CHATBOT_OPENAI_COMPATIBLE_MODEL', 'gpt-4o-mini'),
            'supports_discovery' => false,
            'chat_model_allowlist' => null, // arbitrary model names accepted behind custom endpoint
            'blocked_model_patterns' => [
                '/embedding|dall-e|whisper|tts|audio|image|moderation/i',
            ],
            'fallback_models' => ['gpt-4o-mini'],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Provider model compatibility filtering
    |--------------------------------------------------------------------------
    |
    | Determines whether a model id is suitable for chat/text generation
    | versus embedding/vision/specialized operations.
    |
    */

    'model_filtering' => [

        'apply_blocklist_always' => true,

        // When endpoint is the provider's default, also enforce allowlist.
        // When a custom endpoint is provided, only blocklist applies (to allow
        // arbitrary models behind custom proxies).
        'allowlist_when_default_endpoint' => true,

    ],

];
