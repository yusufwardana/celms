<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        if ($isSqlite) {
            $columns = collect(Schema::getColumns('detail_peminjaman'))->pluck('name');
        } else {
            $dbName = DB::getDatabaseName();
            $tableName = DB::getTablePrefix().'detail_peminjaman';
            $columns = collect(DB::select(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS '
                .'WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
                [$dbName, $tableName]
            ))->pluck('COLUMN_NAME');
        }

        if (! $columns->contains('buku_id')) {
            Schema::table('detail_peminjaman', function (Blueprint $table) {
                $table->foreignId('buku_id')
                    ->nullable()
                    ->after('eksemplar_id')
                    ->constrained('buku')
                    ->nullOnDelete();
            });
        }

        if (! $columns->contains('requested_eksemplar_id')) {
            Schema::table('detail_peminjaman', function (Blueprint $table) {
                $table->foreignId('requested_eksemplar_id')
                    ->nullable()
                    ->after('buku_id')
                    ->constrained('eksemplar')
                    ->nullOnDelete();
            });
        }

        if (! $columns->contains('handover_at')) {
            Schema::table('detail_peminjaman', function (Blueprint $table) {
                $table->dateTime('handover_at')->nullable()->after('tanggal_kembali');
            });
        }

        if (! $columns->contains('return_processed_by')) {
            Schema::table('detail_peminjaman', function (Blueprint $table) {
                $table->foreignId('return_processed_by')
                    ->nullable()
                    ->after('handover_at')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        Schema::table('detail_peminjaman', function (Blueprint $table) use ($isSqlite) {
            if (! $isSqlite) {
                $table->dropForeign(['buku_id']);
                $table->dropForeign(['requested_eksemplar_id']);
                $table->dropForeign(['return_processed_by']);
            }
            $table->dropColumn([
                'buku_id',
                'requested_eksemplar_id',
                'handover_at',
                'return_processed_by',
            ]);
        });
    }
};
