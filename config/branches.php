<?php

return [
    /*
     * Default storefront branch when the customer has not chosen one.
     */
    'default' => env('DEFAULT_BRANCH', 'purwokerto'),

    /*
     * Branch codes are used in order numbers (PS-PUR-…). This map is only a
     * last-resort fallback; the branches table `code` column is authoritative.
     */
    'codes' => [
        'purwokerto' => 'PUR',
        'purbalingga' => 'PBG',
    ],
];
