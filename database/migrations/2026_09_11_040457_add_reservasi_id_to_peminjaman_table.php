<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('peminjaman', function (Blueprint $table): void {
            $table->foreignId('reservasi_id')
                ->nullable()
                ->unique()
                ->after('anggota_id')
                ->constrained('reservasi')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('peminjaman', function (Blueprint $table): void {
            $table->dropForeign(['reservasi_id']);
            $table->dropUnique(['reservasi_id']);
            $table->dropColumn('reservasi_id');
        });
    }
};
