<?php

use Database\Seeders\MarketplaceCitySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds Bridgeport, Salt Lake City and Portland to the United States, the next cities goalkeepers asked for through
 * the "your country isn't here yet?" form. The seeder only inserts rows that are missing.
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
