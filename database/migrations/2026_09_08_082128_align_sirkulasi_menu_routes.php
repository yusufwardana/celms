<?php

use App\Models\Menu;
use App\Services\PermissionService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Menu::query()->where('key', 'sirkulasi.peminjaman')
            ->update(['route' => 'permohonan.admin.index']);

        Menu::query()->where('key', 'sirkulasi.pengembalian')
            ->update(['route' => 'permohonan.admin.pengembalian.form']);

        app(PermissionService::class)->clearCache();
    }

    public function down(): void
    {
        Menu::query()->where('key', 'sirkulasi.peminjaman')
            ->update(['route' => 'sirkulasi.peminjaman.form']);

        Menu::query()->where('key', 'sirkulasi.pengembalian')
            ->update(['route' => 'sirkulasi.pengembalian.form']);

        app(PermissionService::class)->clearCache();
    }
};
