<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            // Below this yearly total no receipt is issued (0 = every donation).
            $table->unsignedInteger('bescheinigung_minimum_rappen')->default(0);
            // Legal note printed on every receipt; empty uses the built-in text.
            $table->text('bescheinigung_hinweis')->nullable();
        });

        Schema::create('bescheinigungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte');
            $table->unsignedSmallInteger('jahr');
            $table->string('nummer', 20);
            $table->unsignedSmallInteger('version')->default(1);
            $table->bigInteger('betrag_rappen');
            // Snapshot of the listed donations, so a receipt never changes after it was issued.
            $table->json('positionen');
            $table->foreignId('ersetzt_durch_id')->nullable()->constrained('bescheinigungen')->nullOnDelete();
            $table->date('ausgestellt_am');
            $table->timestamps();
            $table->unique(['organisation_id', 'kontakt_id', 'jahr', 'version']);
            $table->index(['organisation_id', 'jahr']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bescheinigungen');
        Schema::table('organisationen', function (Blueprint $table) {
            $table->dropColumn(['bescheinigung_minimum_rappen', 'bescheinigung_hinweis']);
        });
    }
};
