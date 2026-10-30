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
        Schema::table('program_literasi', function (Blueprint $table) {
            $table->unsignedInteger('poin_per_buku')->default(10)->after('target_baca')->comment('Poin diberikan per buku disetujui');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('program_literasi', function (Blueprint $table) {
            $table->dropColumn('poin_per_buku');
        });
    }
};
