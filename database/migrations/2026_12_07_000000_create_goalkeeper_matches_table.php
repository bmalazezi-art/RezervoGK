<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookings a goalkeeper records with the Got Booked button, for today or tomorrow. The third one on a day
 * needs an admin's approval before it is shown or counted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goalkeeper_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goalkeeper_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10);
            $table->date('played_on');
            $table->time('starts_at');
            $table->string('venue', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->unsignedInteger('price_cents')->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('needs_review')->default(false)->index();
            $table->timestamps();
            $table->index(['goalkeeper_profile_id', 'played_on'], 'keeper_matches_profile_date');
            $table->index(['status', 'played_on'], 'keeper_matches_ranking');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goalkeeper_matches');
    }
};
