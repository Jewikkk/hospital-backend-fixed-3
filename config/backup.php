<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backup Encryption (local-encrypted per hospital policy)
    |--------------------------------------------------------------------------
    | AES-256 ZIP encryption via BACKUP_ENCRYPTION_KEY (base64 32 bytes,
    | stored in the server vault — never commit). Distinct from APP_KEY so
    | app-key rotation does not orphan existing backups.
    */
    'key' => env('BACKUP_ENCRYPTION_KEY'),

    'dir' => env('BACKUP_DIR', storage_path('backups')),

    // Default expiry when no BackupSchedule row matches (days).
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),

    'algorithm' => 'zip-aes-256',

];
