<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Brevo Transactional Email
    |--------------------------------------------------------------------------
    | Central provider for every transactional email. When disabled the
    | messages fall back to the configured Laravel mailer (log/array in dev)
    | so local development and tests never depend on the live API.
    */
    'brevo' => [
        'enabled' => (bool) env('BREVO_ENABLED', false),
        'api_key' => env('BREVO_API_KEY', ''),
        'sender_email' => env('BREVO_SENDER_EMAIL', 'no-reply@planetshoes.id'),
        'sender_name' => env('BREVO_SENDER_NAME', 'Planet Shoes'),
        'api_url' => env('BREVO_API_URL', 'https://api.brevo.com/v3'),
        'timeout' => (int) env('BREVO_TIMEOUT', 15),
        'retries' => (int) env('BREVO_RETRIES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tautan Email
    |--------------------------------------------------------------------------
    | Tautan internal email harus dibuat dari named route memakai APP_URL
    | (bukan host request), agar email dari queue worker selalu mendarat di
    | domain yang benar (lokal / QA / produksi).
    |
    | Tautan eksternal hanya boleh host berikut (beserta subdomainnya).
    | Setiap host di luar daftar otomatis dihapus dari email.
    */
    'email_links' => [
        'allowed_external_hosts' => [
            'planetshoes.id',
            'wa.me',
            'api.whatsapp.com',
            'instagram.com',
            'biteship.com',
            // Domain kurir Indonesia yang umum dipakai link pelacakan resi.
            'jne.co.id',
            'sicepat.com',
            'jnt.co.id',
            'posindonesia.co.id',
            'anteraja.id',
            'ninjaexpress.id',
            'spx.co.id',
            'px.co.id',
            'gosend.com',
            'gojek.com',
            'grab.com',
        ],
    ],

];
