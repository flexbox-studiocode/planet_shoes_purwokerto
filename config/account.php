<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Account lifecycle
    |--------------------------------------------------------------------------
    | Days an anonymised, soft-deleted customer row is retained before the
    | scheduled purge command permanently removes it. Financial records
    | (orders, payments, invoices) are never deleted by this process.
    */
    'retention_days' => (int) env('ACCOUNT_DELETION_RETENTION_DAYS', 90),
];
