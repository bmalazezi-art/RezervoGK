<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional details a goalkeeper can add from the dashboard after signing up:
 * level, where they play, current club, preferred foot and height.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goalkeeper_profiles', function (Blueprint $table) {
            $table->string('level', 20)->nullable();
            $table->json('play_types')->nullable();
            $table->string('current_club', 80)->nullable();
            $table->string('preferred_foot', 10)->nullable();
            $table->unsignedSmallInteger('height_cm')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('goalkeeper_profiles', function (Blueprint $table) {
            $table->dropColumn(['level', 'play_types', 'current_club', 'preferred_foot', 'height_cm']);
        });
    }
};
