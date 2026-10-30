<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_updates', function (Blueprint $table) {
            $table->string('version', 50)->nullable();
            $table->string('previous_version', 50)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('package_name', 255)->nullable();
            $table->string('backup_path', 500)->nullable();
            $table->unsignedBigInteger('installed_by')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->json('metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('system_updates', function (Blueprint $table) {
            $table->dropColumn([
                'version', 'previous_version', 'description', 'package_name',
                'backup_path', 'installed_by', 'installed_at', 'metadata',
            ]);
        });
    }
};