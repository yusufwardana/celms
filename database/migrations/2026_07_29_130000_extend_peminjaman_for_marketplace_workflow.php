<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Expand status enum with new marketplace workflow values (MySQL only).
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(
                'ALTER TABLE `peminjaman` '
                .'MODIFY COLUMN `status` ENUM('
                ."'draft','waiting_approval','approved','ready_for_pickup',"
                ."'borrowed','returned','overdue','rejected','cancelled',"
                ."'dipinjam','dikembalikan','terlambat'"
                .') NOT NULL'
            );

            // 2) Allow user_id to be NULL for siswa-initiated requests.
            DB::statement('ALTER TABLE `peminjaman` MODIFY COLUMN `user_id` BIGINT UNSIGNED NULL');
        }

        // Idempotent column additions via Schema introspection (works
        // for both MySQL and SQLite).
        $columns = collect(Schema::getColumns('peminjaman'))
            ->pluck('name')
            ->flip();

        if (! $columns->has('requested_by')) {
            Schema::table('peminjaman', function (Blueprint $table) {
                $table->foreignId('requested_by')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        foreach (['requested_at', 'approved_at', 'ready_at', 'borrowed_at', 'rejected_at'] as $col) {
            if (! $columns->has($col)) {
                Schema::table('peminjaman', function (Blueprint $table) use ($col) {
                    $table->dateTime($col)->nullable()->after('keterangan');
                });
            }
        }

        if (! $columns->has('rejected_reason')) {
            Schema::table('peminjaman', function (Blueprint $table) {
                $table->string('rejected_reason', 255)->nullable()->after('rejected_at');
            });
        }

        if (! $columns->has('processed_by')) {
            Schema::table('peminjaman', function (Blueprint $table) {
                $table->foreignId('processed_by')
                    ->nullable()
                    ->after('rejected_reason')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        $hasIndex = collect(Schema::getIndexes('peminjaman'))
            ->contains(fn ($idx) => $idx['name'] === 'peminjaman_requested_at_index');

        if (! $hasIndex) {
            Schema::table('peminjaman', function (Blueprint $table) {
                $table->index('requested_at');
            });
        }
    }

    public function down(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        Schema::table('peminjaman', function (Blueprint $table) use ($isSqlite) {
            if (! $isSqlite) {
                $table->dropForeign(['requested_by']);
                $table->dropForeign(['processed_by']);
            }
            $table->dropIndex(['status']);
            $table->dropIndex(['requested_at']);

            $table->dropColumn([
                'requested_by',
                'requested_at',
                'approved_at',
                'ready_at',
                'borrowed_at',
                'rejected_at',
                'rejected_reason',
                'processed_by',
            ]);
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE `peminjaman` MODIFY COLUMN `user_id` BIGINT UNSIGNED NOT NULL');
            DB::statement(
                'ALTER TABLE `peminjaman` '
                ."MODIFY COLUMN `status` ENUM('dipinjam','dikembalikan','terlambat') NOT NULL"
            );
        }
    }
};
