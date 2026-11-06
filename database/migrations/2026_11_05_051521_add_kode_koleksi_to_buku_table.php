<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('buku', function (Blueprint $table) {
            $table->uuid('kode_koleksi')->nullable()->unique();
        });

        DB::table('buku')->select('id')->whereNull('kode_koleksi')->orderBy('id')->chunkById(500, function ($books): void {
            foreach ($books as $book) {
                DB::table('buku')->where('id', $book->id)->whereNull('kode_koleksi')->update(['kode_koleksi' => (string) Str::uuid()]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('buku', function (Blueprint $table) {
            $table->dropUnique(['kode_koleksi']);
            $table->dropColumn('kode_koleksi');
        });
    }
};
