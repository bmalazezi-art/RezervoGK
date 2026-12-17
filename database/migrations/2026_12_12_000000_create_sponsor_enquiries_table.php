<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Businesses that ask about advertising through /advertise. The contact is only stored together with their consent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsor_enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('business', 100);
            $table->string('contact', 120);
            $table->timestamp('contact_consent_at');
            $table->string('city', 80)->nullable();
            $table->string('placement', 16)->default('all');
            $table->string('offer', 80)->nullable();
            $table->string('message', 600)->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamp('handled_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsor_enquiries');
    }
};
