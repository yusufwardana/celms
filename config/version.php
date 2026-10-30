<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Versi Aplikasi
    |--------------------------------------------------------------------------
    | Satu sumber kebenaran (single source of truth) untuk versi aplikasi.
    | Nilai diambil dari env APP_VERSION agar mudah diubah saat build/release.
    | Gunakan config('version.app') di seluruh aplikasi.
    */
    'app' => env('APP_VERSION', '1.1'),
    'build' => env('APP_BUILD', '1000'),
    'release_date' => env('APP_RELEASE_DATE', '2026-09-14'),

    /*
    |--------------------------------------------------------------------------
    | Direktori Root Paket Update & Backup
    |--------------------------------------------------------------------------
    | Semua operasi update berjalan di storage, TIDAK PERNAH di project root.
    */
    'update_root' => storage_path('app/updates'),
    'backup_root' => storage_path('app/updates/backups'),
    'temp_root' => storage_path('app/updates/temp'),
    'update_public_key' => env('UPDATE_PUBLIC_KEY'),
    'database_backup_path' => env('UPDATE_DATABASE_BACKUP_PATH'),
    'database_backup_database' => env('UPDATE_DATABASE_BACKUP_DATABASE'),
    'max_package_bytes' => (int) env('UPDATE_MAX_PACKAGE_BYTES', 50 * 1024 * 1024),
    'max_extracted_bytes' => (int) env('UPDATE_MAX_EXTRACTED_BYTES', 200 * 1024 * 1024),
    'max_entries' => (int) env('UPDATE_MAX_ENTRIES', 5000),
    'application_root' => env('UPDATE_APPLICATION_ROOT'),
    'storage_root' => env('UPDATE_STORAGE_ROOT'),
    'database_path' => env('UPDATE_DATABASE_PATH'),
    'artisan_runner' => null,
    'filesystem_copy' => null,
];
