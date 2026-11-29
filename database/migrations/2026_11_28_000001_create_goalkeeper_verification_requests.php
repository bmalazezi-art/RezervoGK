<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goalkeeper_verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goalkeeper_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('document_path')->nullable();
            $table->string('document_mime', 50)->nullable();
            // A photo of the keeper holding the ID next to their face, kept with the ID photo as proof of the check.
            $table->string('selfie_path')->nullable();
            $table->string('selfie_mime', 50)->nullable();
            $table->dateTime('submitted_at');
            $table->dateTime('consented_at');
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goalkeeper_verification_requests');
    }
};
