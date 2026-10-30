<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::table('peminjaman')->where('status', 'aktif')->update(['status' => 'dipinjam']);
            DB::table('peminjaman')->where('status', 'selesai')->update(['status' => 'dikembalikan']);

            return;
        }

        DB::statement("ALTER TABLE `peminjaman` MODIFY COLUMN `status` ENUM('aktif', 'selesai', 'terlambat', 'dipinjam', 'dikembalikan') NOT NULL");
        DB::table('peminjaman')->where('status', 'aktif')->update(['status' => 'dipinjam']);
        DB::table('peminjaman')->where('status', 'selesai')->update(['status' => 'dikembalikan']);
        DB::statement("ALTER TABLE `peminjaman` MODIFY COLUMN `status` ENUM('dipinjam', 'dikembalikan', 'terlambat') NOT NULL");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::table('peminjaman')->where('status', 'dipinjam')->update(['status' => 'aktif']);
            DB::table('peminjaman')->where('status', 'dikembalikan')->update(['status' => 'selesai']);

            return;
        }

        DB::statement("ALTER TABLE `peminjaman` MODIFY COLUMN `status` ENUM('aktif', 'selesai', 'terlambat', 'dipinjam', 'dikembalikan') NOT NULL");
        DB::table('peminjaman')->where('status', 'dipinjam')->update(['status' => 'aktif']);
        DB::table('peminjaman')->where('status', 'dikembalikan')->update(['status' => 'selesai']);
        DB::statement("ALTER TABLE `peminjaman` MODIFY COLUMN `status` ENUM('aktif', 'selesai', 'terlambat') NOT NULL");
    }
};
