<?php

use Database\Seeders\MarketplaceCitySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Opens Australia (Sydney, Melbourne, Brisbane, Perth, Adelaide) in its own group. Prices are in AUD and phone
 * numbers use +61 (a local 04xx number gets the code added). The seeder only inserts rows that are missing.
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
