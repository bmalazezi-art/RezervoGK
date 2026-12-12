<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A goalkeeper can be available in more than one of their cities on the same day (Bielefeld or Gütersloh).
 * city_id stays the first of them; the others are listed here. Empty means only city_id, as before.
 */
return new class extends Migration
{
    private const TABLES = ['goalkeeper_weekly_hours', 'goalkeeper_availabilities'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('also_city_ids')->nullable()->after('city_id'));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('also_city_ids'));
        }
    }
};
