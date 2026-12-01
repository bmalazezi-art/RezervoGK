<?php

use Database\Seeders\MarketplaceCitySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Opens Canada (Toronto, Montreal, Vancouver, Calgary, Ottawa; CAD, +1), Germany (Berlin, München, Hamburg,
 * Frankfurt, Stuttgart, Dortmund, Düsseldorf; EUR, +49) and Austria (Wien, Graz, Linz, Salzburg, Innsbruck; EUR, +43).
 * The seeder only inserts rows that are missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(MarketplaceCitySeeder::class)->run();
    }

    /**
     * Location rows are retained on rollback because profiles may reference them.
     */
    public function down(): void
    {
        // Intentionally preserve reference data and any dependent profile records.
    }
};
