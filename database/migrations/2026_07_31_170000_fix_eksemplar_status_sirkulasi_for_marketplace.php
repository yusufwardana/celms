<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(
                'ALTER TABLE `eksemplar` '
                .'MODIFY COLUMN `status_sirkulasi` ENUM('
                ."'tersedia','dipesan','dipinjam','weeding',"
                ."'rusak_ringan','rusak_berat','hilang'"
                .") NOT NULL DEFAULT 'tersedia'"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(
                'ALTER TABLE `eksemplar` '
                ."MODIFY COLUMN `status_sirkulasi` ENUM('tersedia','dipinjam','weeding') NOT NULL DEFAULT 'tersedia'"
            );
        }
    }
};
