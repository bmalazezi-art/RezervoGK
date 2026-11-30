<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visitors from countries the marketplace does not cover yet can say where they are and whether they are a
 * goalkeeper or an organiser. A contact is optional and only stored together with the visitor's consent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('country_interest_requests', function (Blueprint $table) {
            $table->id();
            $table->string('country', 60);
            $table->string('city', 80);
            $table->string('role', 16);
            $table->string('contact', 120)->nullable();
            $table->timestamp('contact_consent_at')->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamps();
            $table->index(['country', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('country_interest_requests');
    }
};
