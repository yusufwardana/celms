<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('peserta_literasi', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_baca_disetujui')->default(0)->after('total_poin')->comment('Jumlah log bacaan disetujui');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('peserta_literasi', function (Blueprint $table) {
            $table->dropColumn('jumlah_baca_disetujui');
        });
    }
};
