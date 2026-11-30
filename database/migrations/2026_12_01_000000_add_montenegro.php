<?php

use Database\Seeders\MarketplaceCitySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Opens Montenegro (Podgoricë, Ulqin, Tivar, Tuz, Plavë, Budva) in the Balkans group. Prices are in EUR and
 * phone numbers use +382. The seeder only inserts rows that are missing.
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
