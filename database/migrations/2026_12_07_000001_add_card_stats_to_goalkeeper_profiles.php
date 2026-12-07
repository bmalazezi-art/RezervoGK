<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The six attributes a goalkeeper gives themselves on the player card; null until they fill them in. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goalkeeper_profiles', function (Blueprint $table) {
            $table->json('card_stats')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('goalkeeper_profiles', function (Blueprint $table) {
            $table->dropColumn('card_stats');
        });
    }
};
