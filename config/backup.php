<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Planet Shoes Backup Archive Format
    |--------------------------------------------------------------------------
    */
    'format_version' => '1.0',
    'compatible_versions' => ['1.0'],
    'app_source' => 'planet-shoes',
    'storage_disk' => 'local',
    'storage_directory' => 'backups',
    'staging_directory' => 'backups/staging',

    /*
    |--------------------------------------------------------------------------
    | Retention & Expiration
    |--------------------------------------------------------------------------
    */
    'archive_expiration_days' => (int) env('BACKUP_ARCHIVE_EXPIRATION_DAYS', 30),
    'staging_expiration_hours' => (int) env('BACKUP_STAGING_EXPIRATION_HOURS', 24),
    'min_retention_days_before_delete' => (int) env('BACKUP_MIN_RETENTION_DAYS', 0),

    /*
    |--------------------------------------------------------------------------
    | Security & Size Limits (Anti ZIP-Bomb / Upload Hardening)
    |--------------------------------------------------------------------------
    */
    'max_upload_bytes' => (int) env('BACKUP_MAX_UPLOAD_BYTES', 100 * 1024 * 1024), // 100 MB
    'max_extracted_bytes' => (int) env('BACKUP_MAX_EXTRACTED_BYTES', 500 * 1024 * 1024), // 500 MB
    'max_single_file_bytes' => (int) env('BACKUP_MAX_SINGLE_FILE_BYTES', 25 * 1024 * 1024), // 25 MB
    'max_file_count' => (int) env('BACKUP_MAX_FILE_COUNT', 10000),
    'max_compression_ratio' => (float) env('BACKUP_MAX_COMPRESSION_RATIO', 100.0),

    /*
    |--------------------------------------------------------------------------
    | Allowed Media Extensions & MIME Types
    |--------------------------------------------------------------------------
    */
    'allowed_media_mimes' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/svg+xml',
        'image/avif',
        'application/pdf',
    ],

    'allowed_media_extensions' => [
        'jpg',
        'jpeg',
        'png',
        'webp',
        'gif',
        'svg',
        'avif',
        'pdf',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sensitive Store Settings Keys Never Exported
    |--------------------------------------------------------------------------
    */
    'blocked_setting_patterns' => [
        'secret',
        'token',
        'password',
        'api_key',
        'apikey',
        'credential',
        'private_key',
        'webhook_secret',
        'doit_enabled',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sensitive Record Fields Redacted or Excluded
    |--------------------------------------------------------------------------
    */
    'excluded_fields' => [
        'customers' => ['password', 'remember_token'],
        'users' => ['password', 'remember_token'],
        'payment_notifications' => ['payload'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'export_per_minute' => 10,
        'upload_per_minute' => 10,
        'import_per_minute' => 5,
        'download_per_minute' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Execution
    |--------------------------------------------------------------------------
    | When true and QUEUE_CONNECTION is not sync, heavy exports/imports are
    | dispatched to the background queue.
    */
    'use_queue' => (bool) env('BACKUP_USE_QUEUE', true),
    'queue_name' => env('BACKUP_QUEUE_NAME', 'backups'),
    'sync_max_estimated_bytes' => (int) env('BACKUP_SYNC_MAX_ESTIMATED_BYTES', 50 * 1024 * 1024),
    'progress_media_batch' => (int) env('BACKUP_PROGRESS_MEDIA_BATCH', 50),
];
