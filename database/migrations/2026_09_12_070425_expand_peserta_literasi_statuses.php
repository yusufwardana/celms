<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE peserta_literasi MODIFY status ENUM('pending', 'disetujui', 'ditolak', 'aktif', 'lulus', 'gagal') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::statement("UPDATE peserta_literasi SET status = 'aktif' WHERE status IN ('pending', 'disetujui', 'ditolak')");
        DB::statement("ALTER TABLE peserta_literasi MODIFY status ENUM('aktif', 'lulus', 'gagal') NOT NULL DEFAULT 'aktif'");
    }
};
