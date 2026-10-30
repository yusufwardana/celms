<?php

use App\Models\Menu;
use App\Models\MenuPermission;
use App\Services\PermissionService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $menu = Menu::query()->where('key', 'literasi')->first();

        if ($menu === null) {
            return;
        }

        $labels = PermissionService::actions();

        foreach (['approve', 'export_excel', 'upload'] as $action) {
            MenuPermission::query()->firstOrCreate(
                ['menu_id' => $menu->id, 'action' => $action],
                ['label' => $labels[$action]],
            );
        }

        app(PermissionService::class)->rebuild();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $menu = Menu::query()->where('key', 'literasi')->first();

        if ($menu === null) {
            return;
        }

        MenuPermission::query()
            ->where('menu_id', $menu->id)
            ->whereIn('action', ['approve', 'export_excel', 'upload'])
            ->delete();

        app(PermissionService::class)->clearCache();
    }
};
