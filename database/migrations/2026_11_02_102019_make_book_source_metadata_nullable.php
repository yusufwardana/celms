<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('buku', function (Blueprint $table) {
            $table->string('pengarang', 255)->nullable()->change();
            $table->string('penerbit', 150)->nullable()->change();
            $table->year('tahun_terbit')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('buku')->whereNull('pengarang')->orWhereNull('penerbit')->orWhereNull('tahun_terbit')->exists()) {
            throw new RuntimeException('Lengkapi metadata buku yang kosong sebelum membatalkan migrasi ini.');
        }

        Schema::table('buku', function (Blueprint $table) {
            $table->string('pengarang', 255)->nullable(false)->change();
            $table->string('penerbit', 150)->nullable(false)->change();
            $table->year('tahun_terbit')->nullable(false)->change();
        });
    }
};
