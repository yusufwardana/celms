<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Seed Password
    |--------------------------------------------------------------------------
    |
    | This value is used as the default password for seeded users when the
    | config('seed.default_password') is called in seeders.
    |
    */

    'default_password' => env('DEFAULT_SEED_PASSWORD', 'password'),
];