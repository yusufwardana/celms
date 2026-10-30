<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_token', 64)->index();
            $table->date('visited_date')->index();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->unique(['visitor_token', 'visited_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};