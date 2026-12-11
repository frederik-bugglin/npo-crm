<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sitzungen')) {
            Schema::create('sitzungen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->string('art', 30); // mitgliederversammlung | vorstand | andere
                $table->string('titel', 150);
                $table->dateTime('beginn');
                $table->string('ort', 200)->nullable();
                // Free text for the invitation, e.g. registration, apéro, how to reach the venue.
                $table->text('hinweis')->nullable();
                $table->timestamp('eingeladen_am')->nullable();
                $table->timestamps();
                $table->index(['organisation_id', 'beginn']);
            });
        }
        if (! Schema::hasTable('traktanden')) {
            Schema::create('traktanden', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('sitzung_id')->constrained('sitzungen')->cascadeOnDelete();
                $table->unsignedSmallInteger('position');
                $table->string('titel', 200);
                $table->text('beschreibung')->nullable();
                $table->timestamps();
                $table->index(['sitzung_id', 'position']);
            });
        }
        if (! Schema::hasTable('sitzung_anhaenge')) {
            Schema::create('sitzung_anhaenge', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('sitzung_id')->constrained('sitzungen')->cascadeOnDelete();
                $table->string('dateiname', 200);
                $table->string('pfad', 255);
                $table->string('mime', 100);
                $table->unsignedInteger('bytes');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('sitzung_teilnahmen')) {
            Schema::create('sitzung_teilnahmen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('sitzung_id')->constrained('sitzungen')->cascadeOnDelete();
                $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
                $table->timestamps();
                // Not unique on purpose: merging two contacts may briefly bring two rows together.
                $table->index(['sitzung_id', 'kontakt_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sitzung_teilnahmen');
        Schema::dropIfExists('sitzung_anhaenge');
        Schema::dropIfExists('traktanden');
        Schema::dropIfExists('sitzungen');
    }
};
