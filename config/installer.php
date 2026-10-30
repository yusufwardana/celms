<?php

return [
    'marker_path' => env('INSTALLER_MARKER_PATH', storage_path('.installed')),
    'env_path' => env('INSTALLER_ENV_PATH', base_path('.env')),
    'storage_target_path' => env('INSTALLER_STORAGE_TARGET_PATH', storage_path('app/public')),
    'storage_link_path' => env('INSTALLER_STORAGE_LINK_PATH', public_path('storage')),
    'lock_path' => env('INSTALLER_LOCK_PATH', storage_path('framework/installer.lock')),
    'owner_path' => env('INSTALLER_OWNER_PATH', storage_path('framework/installer.owner')),
    'skip_demo_data' => false,
];
