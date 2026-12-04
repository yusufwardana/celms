<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Seed Password
    |--------------------------------------------------------------------------
    |
    | Password awal untuk akun dummy dari seeder. Nilai ini WAJIB diisi
    | lewat variabel lingkungan DEFAULT_SEED_PASSWORD — tidak ada nilai
    | default di dalam kode. Seeder dummy hanya untuk lingkungan
    | non-production (lihat DatabaseSeeder).
    |
    */

    'default_password' => env('DEFAULT_SEED_PASSWORD'),
];
