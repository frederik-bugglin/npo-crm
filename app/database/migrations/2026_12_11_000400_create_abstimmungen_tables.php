<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('abstimmungen')) {
            Schema::create('abstimmungen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('sitzung_id')->constrained('sitzungen')->cascadeOnDelete();
                $table->string('titel', 150);
                $table->dateTime('frist');
                $table->timestamp('gestartet_am')->nullable();
                $table->timestamp('beendet_am')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('abstimmung_fragen')) {
            Schema::create('abstimmung_fragen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('abstimmung_id')->constrained('abstimmungen')->cascadeOnDelete();
                $table->unsignedSmallInteger('position');
                $table->string('text', 300);
                $table->text('erlaeuterung')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('abstimmung_zugaenge')) {
            // Who may vote and whether they did; how they voted is not stored here.
            Schema::create('abstimmung_zugaenge', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('abstimmung_id')->constrained('abstimmungen')->cascadeOnDelete();
                $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
                $table->text('token');
                $table->char('token_hash', 64)->unique();
                $table->timestamp('abgestimmt_am')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('abstimmung_stimmen')) {
            // Secret ballot: random ids and no timestamps, so a vote cannot be traced back to a person.
            Schema::create('abstimmung_stimmen', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('frage_id')->constrained('abstimmung_fragen')->cascadeOnDelete();
                $table->string('antwort', 12); // ja | nein | enthaltung
                $table->index('frage_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('abstimmung_stimmen');
        Schema::dropIfExists('abstimmung_zugaenge');
        Schema::dropIfExists('abstimmung_fragen');
        Schema::dropIfExists('abstimmungen');
    }
};
