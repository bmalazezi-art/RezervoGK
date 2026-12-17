<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Direct-sold sponsor placements (a sports shop, a futsal hall…) shown as clearly labelled "Sponsorizuar" cards.
 * No third-party ad scripts and no profiling: an ad is chosen only by page placement and the city/country being
 * viewed, and only daily totals of views and clicks are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsor_ads', function (Blueprint $table) {
            $table->id();
            $table->string('advertiser', 100);          // shown as "Sponsorizuar nga …" (on whose behalf the ad is shown)
            $table->string('headline', 80);
            $table->string('body', 160)->nullable();
            $table->string('cta', 30)->nullable();
            $table->string('link_url', 500);
            $table->string('logo_path')->nullable();
            $table->string('image_path')->nullable();     // cover photo (product, hall, offer)
            $table->string('accent_color', 7)->nullable(); // brand colour, e.g. #e30613
            $table->string('badge', 16)->nullable();       // short offer tag, e.g. -10%
            $table->string('placement', 20)->default('all')->index(); // all | home | browse | profile
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('admin_note', 500)->nullable(); // price, contact person… never shown publicly
            $table->timestamps();
        });

        Schema::create('sponsor_ad_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sponsor_ad_id')->constrained()->cascadeOnDelete();
            $table->date('stat_date');
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();
            $table->unique(['sponsor_ad_id', 'stat_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsor_ad_stats');
        Schema::dropIfExists('sponsor_ads');
    }
};
