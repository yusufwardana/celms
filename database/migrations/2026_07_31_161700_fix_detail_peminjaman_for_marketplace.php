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

        if (! $isSqlite) {
            // 1) Make eksemplar_id nullable: drop FK, modify column, re-add FK.
            $fkName = $this->findForeignKeyName('detail_peminjaman', 'eksemplar_id');
            if ($fkName) {
                Schema::table('detail_peminjaman', function (Blueprint $table) use ($fkName) {
                    $table->dropForeign($fkName);
                });
            }

            DB::statement(
                'ALTER TABLE `detail_peminjaman` MODIFY COLUMN `eksemplar_id` BIGINT UNSIGNED NULL'
            );

            Schema::table('detail_peminjaman', function (Blueprint $table) {
                $table->foreign('eksemplar_id')
                    ->references('id')
                    ->on('eksemplar')
                    ->nullOnDelete();
            });

            // 2) Expand status enum to include marketplace workflow values.
            DB::statement(
                'ALTER TABLE `detail_peminjaman` '
                .'MODIFY COLUMN `status` ENUM('
                ."'requested','dipesan','dipinjam','dikembalikan','hilang'"
                .") NOT NULL DEFAULT 'requested'"
            );
        }
    }

    public function down(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        if (! $isSqlite) {
            // Revert status enum
            DB::statement(
                'ALTER TABLE `detail_peminjaman` '
                ."MODIFY COLUMN `status` ENUM('dipinjam','dikembalikan','hilang') NOT NULL"
            );

            // Revert eksemplar_id to NOT NULL (drop FK, modify, re-add)
            $fkName = $this->findForeignKeyName('detail_peminjaman', 'eksemplar_id');
            if ($fkName) {
                Schema::table('detail_peminjaman', function (Blueprint $table) use ($fkName) {
                    $table->dropForeign($fkName);
                });
            }

            DB::statement(
                'ALTER TABLE `detail_peminjaman` MODIFY COLUMN `eksemplar_id` BIGINT UNSIGNED NOT NULL'
            );

            Schema::table('detail_peminjaman', function (Blueprint $table) {
                $table->foreign('eksemplar_id')
                    ->references('id')
                    ->on('eksemplar')
                    ->restrictOnDelete();
            });
        }
    }

    /**
     * Find the actual foreign-key constraint name for a given column.
     */
    private function findForeignKeyName(string $table, string $column): ?string
    {
        $dbName = DB::getDatabaseName();
        $prefix = DB::getTablePrefix();

        $rows = DB::select(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? '
            .'AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$dbName, $prefix.$table, $column]
        );

        return count($rows) ? $rows[0]->CONSTRAINT_NAME : null;
    }
};
