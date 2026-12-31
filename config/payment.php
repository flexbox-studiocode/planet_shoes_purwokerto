<?php

return [
    'doit' => [
        // DOIT.id is permanently disabled for new checkout orders. Historical
        // DOIT payments remain readable in admin for audit purposes.
        'enabled' => (bool) env('DOIT_ENABLED', false),
        'allow_new_payments' => (bool) env('DOIT_ALLOW_NEW_PAYMENTS', false),
        'api_key' => env('DOIT_API_KEY', ''),
        'base_url' => env('DOIT_BASE_URL', 'https://pay.doit.id'),
        /*
         * DOIT webhook signing secret ("Signing secret" in portal → Developer).
         * Used to verify the PayBridge-Signature header:
         *   v1 = HMAC-SHA256(secret, t + "." + raw body)
         */
        'webhook_secret' => env('DOIT_WEBHOOK_SECRET', ''),
        /* Tolerance for the `t=` timestamp in the signature header (seconds). */
        'webhook_tolerance_seconds' => (int) env('DOIT_WEBHOOK_TOLERANCE', 300),
    ],

    'manual' => [
        'bank_name' => env('MANUAL_BANK_NAME', 'Belum dikonfigurasi'),
        'account_number' => env('MANUAL_ACCOUNT_NUMBER', 'Belum dikonfigurasi'),
        'account_holder' => env('MANUAL_ACCOUNT_HOLDER', 'Belum dikonfigurasi'),
        'instructions' => env('MANUAL_PAYMENT_INSTRUCTIONS', 'Transfer ke rekening resmi Planet Shoes lalu unggah bukti transfer.'),
    ],

    'mock' => [
        'enabled' => (bool) env('PAYMENT_MOCK_ENABLED', true),
        'qris_reference' => env('MOCK_QRIS_REFERENCE', '0000'),
        'bank_name' => env('MOCK_BANK_NAME', 'MOCK BANK'),
        'account_number' => env('MOCK_ACCOUNT_NUMBER', '0000000000'),
        'account_holder' => env('MOCK_ACCOUNT_HOLDER', 'MOCK HOLDER'),
    ],
];
