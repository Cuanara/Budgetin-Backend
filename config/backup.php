<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Jadwal Backup Database Otomatis (WIB / Asia/Jakarta)
    |--------------------------------------------------------------------------
    */
    'schedule_time' => env('DB_BACKUP_TIME', '02:00'),

    /*
    |--------------------------------------------------------------------------
    | Lokasi Penyimpanan File Backup
    |--------------------------------------------------------------------------
    */
    'storage_path' => env('DB_BACKUP_PATH', storage_path('app/backups')),

    /*
    |--------------------------------------------------------------------------
    | Format & Kompresi File Backup (.sql.gz jika true, .sql jika false)
    |--------------------------------------------------------------------------
    */
    'compress' => (bool) env('DB_BACKUP_COMPRESS', true),

    /*
    |--------------------------------------------------------------------------
    | Kebijakan Retensi (Hari) & Batas Kapasitas Penyimpanan
    |--------------------------------------------------------------------------
    */
    'retention_days' => (int) env('DB_BACKUP_RETENTION_DAYS', 14),
    'max_storage_mb' => (int) env('DB_BACKUP_MAX_SIZE_MB', 500),
    'max_storage_bytes' => env('DB_BACKUP_MAX_SIZE_BYTES'),

    /*
    |--------------------------------------------------------------------------
    | Koneksi Database & Tabel yang Dikecualikan dari Dump/Restore
    |--------------------------------------------------------------------------
    */
    'connection' => env('DB_BACKUP_CONNECTION'),
    'chunk_size' => 250,
    'excluded_tables' => [
        'database_backups',
    ],
];
