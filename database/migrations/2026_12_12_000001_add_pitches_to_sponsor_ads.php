<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A sponsor ad can be a local pitch, and views and clicks are kept per place on the site. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsor_ads', function (Blueprint $table) {
            $table->string('format', 16)->default('ad')->index(); // ad | pitch
            $table->string('price_text', 40)->nullable();         // as the owner writes it, e.g. "nga 25 € në orë"
            $table->string('area', 80)->nullable();               // neighbourhood or street
        });
        if (Schema::hasColumn('sponsor_ad_stats', 'slot')) {
            return;
        }
        Schema::table('sponsor_ad_stats', function (Blueprint $table) {
            $table->string('slot', 16)->default('');
            // The new index comes first: MySQL needs one that starts with sponsor_ad_id for the foreign key.
            $table->unique(['sponsor_ad_id', 'stat_date', 'slot']);
        });
        Schema::table('sponsor_ad_stats', fn (Blueprint $table) => $table->dropUnique(['sponsor_ad_id', 'stat_date']));
    }

    public function down(): void
    {
        // The per-slot rows stay apart on purpose: merging them here would risk losing counts.
        Schema::table('sponsor_ads', function (Blueprint $table) {
            $table->dropIndex(['format']);
            $table->dropColumn(['format', 'price_text', 'area']);
        });
    }
};
