<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom penanda data demo untuk idempotensi.
 *
 * `demo_id`  = identitas stabil per baris demo (contoh: demo_book_0001).
 * `demo_source` = nama package, default smangunlib-demo.
 *
 * Kolom nullable: import ulang / rollback tidak menghapus data.
 */
return new class extends Migration
{
    private const TABLES = [
        'users',
        'anggota',
        'buku',
        'eksemplar',
        'kategori',
        'rak_lokasi',
        'penulis',
        'penerbit',
        'peminjaman',
        'detail_peminjaman',
        'denda',
        'reservasi',
        'landing_contents',
        'landing_menus',
        'dokumen_administrasi',
        'inventaris',
        'program_literasi',
        'peserta_literasi',
        'visits',
        'media_assets',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('demo_id', 100)->nullable()->index();
                $table->string('demo_source', 50)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['demo_id', 'demo_source']);
            });
        }
    }
};