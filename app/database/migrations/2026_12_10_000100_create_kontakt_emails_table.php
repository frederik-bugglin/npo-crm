<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Further addresses of a contact; kontakte.email stays the main one that letters and links go to.
        Schema::create('kontakt_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
            $table->string('email');
            $table->string('art', 20)->default('andere');
            $table->timestamps();
            $table->unique(['kontakt_id', 'email']);
            $table->index(['organisation_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kontakt_emails');
    }
};
