<?php

return [
    'doit' => [
        'enabled' => (bool) env('DOIT_ENABLED', false),
        'api_key' => env('DOIT_API_KEY', ''),
        'merchant_id' => env('DOIT_MERCHANT_ID', ''),
        'base_url' => env('DOIT_BASE_URL', 'https://pay.doit.id'),
        'webhook_secret' => env('DOIT_WEBHOOK_SECRET', ''),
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
