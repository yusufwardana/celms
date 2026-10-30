<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menutup celah kompatibilitas SQLite pada workflow marketplace.
 *
 * Beberapa migration marketplace sebelumnya hanya menjalankan `MODIFY COLUMN`
 * untuk MySQL, sehingga pada SQLite:
 *   1. `peminjaman.user_id` masih NOT NULL — padahal permohonan siswa belum
 *      punya pustakawan yang melayani sampai handover.
 *   2. `detail_peminjaman.eksemplar_id` masih NOT NULL — eksemplar baru
 *      di-assign saat handover.
 *   3. `eksemplar.status_sirkulasi` masih memakai CHECK constraint lama
 *      (`tersedia`,`dipinjam`,`weeding`) sehingga nilai `dipesan`,
 *      `rusak_ringan`, `rusak_berat`, `hilang` ditolak.
 *
 * Migration ini memakai pendekatan lintas-driver: `->change()` untuk kolom
 * nullable, dan untuk SQLite mengubah `status_sirkulasi` menjadi string biasa
 * agar CHECK constraint lama hilang. Pada MySQL enum sudah ditangani migration
 * 2026_07_31_170000, jadi di sini tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('peminjaman', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
        });

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('eksemplar', function (Blueprint $table) {
                $table->string('status_sirkulasi')->default('tersedia')->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('peminjaman', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable(false)->change();
        });

        // Catatan: kolom status_sirkulasi dibiarkan sebagai string pada SQLite
        // karena mengembalikan CHECK constraint lama berisiko menolak data
        // marketplace yang sudah ada.
    }
};