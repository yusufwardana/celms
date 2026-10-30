<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE system_updates MODIFY status ENUM('pending','installing','extracting','success','failed','rolled_back') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE system_updates MODIFY status ENUM('pending','extracting','success','failed','rolled_back') NOT NULL DEFAULT 'pending'");
        }
    }
};