<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            MenuPermissionSeeder::class,
            DokumenAdministrasiSeeder::class,
            SystemContentSeeder::class,
            ThemeSettingSeeder::class,
        ]);

        if (! app()->environment('production') && ! config('installer.skip_demo_data', false)) {
            $this->call([
                DummyUserSeeder::class,
                DummyBukuSeeder::class,
                DummyAnggotaSeeder::class,
                DummyDashboardSeeder::class,
            ]);
        }
    }
}
