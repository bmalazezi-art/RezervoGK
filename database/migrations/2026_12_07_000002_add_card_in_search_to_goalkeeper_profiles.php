<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Goalkeepers choose whether search shows their profile photo or their player card. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goalkeeper_profiles', function (Blueprint $table) {
            $table->boolean('card_in_search')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('goalkeeper_profiles', function (Blueprint $table) {
            $table->dropColumn('card_in_search');
        });
    }
};
