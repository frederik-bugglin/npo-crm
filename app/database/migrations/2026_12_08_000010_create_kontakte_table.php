<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Groups people for mail and donation receipts ("Familie Müller-Brunner").
        Schema::create('haushalte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('name');
            $table->string('briefanrede')->nullable();
            $table->timestamps();
        });

        Schema::create('kontakte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('typ', 20)->default('person');
            $table->string('anrede', 20)->nullable();
            $table->string('titel', 40)->nullable();
            $table->string('vorname')->nullable();
            $table->string('nachname')->nullable();
            $table->string('firma')->nullable();
            $table->string('adresszusatz')->nullable();
            $table->string('strasse')->nullable();
            $table->string('postfach', 40)->nullable();
            $table->string('plz', 10)->nullable();
            $table->string('ort')->nullable();
            $table->string('land', 2)->default('CH');
            $table->string('email')->nullable();
            $table->string('telefon', 40)->nullable();
            $table->string('sprache', 2)->default('de');
            $table->date('geburtsdatum')->nullable();
            $table->foreignId('haushalt_id')->nullable()->constrained('haushalte')->nullOnDelete();
            $table->boolean('keine_post')->default(false);
            $table->boolean('keine_mail')->default(false);
            $table->boolean('email_ungueltig')->default(false);
            $table->boolean('adresse_ungueltig')->default(false);
            $table->text('notiz')->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'nachname']);
            $table->index(['organisation_id', 'email']);
        });

        Schema::create('beziehungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
            $table->foreignId('bezogener_kontakt_id')->constrained('kontakte')->cascadeOnDelete();
            $table->string('art', 60);
            $table->timestamps();
        });

        // A known IBAN assigns incoming payments to its contact automatically.
        Schema::create('bankverbindungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
            $table->string('iban', 34);
            $table->string('inhaber')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'iban']);
        });

        Schema::create('mitgliedschaftstypen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('name');
            $table->unsignedInteger('beitrag_rappen')->default(0);
            // Whether the fee counts towards the donation receipt (e.g. patrons).
            $table->boolean('zaehlt_als_spende')->default(false);
            $table->boolean('aktiv')->default(true);
            $table->unsignedSmallInteger('reihenfolge')->default(0);
            $table->timestamps();
        });

        Schema::create('mitgliedschaften', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
            $table->foreignId('mitgliedschaftstyp_id')->constrained('mitgliedschaftstypen');
            // Overrides the type's fee for this member; null means the type's fee.
            $table->unsignedInteger('beitrag_rappen')->nullable();
            $table->date('beginn');
            $table->date('ende')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitgliedschaften');
        Schema::dropIfExists('mitgliedschaftstypen');
        Schema::dropIfExists('bankverbindungen');
        Schema::dropIfExists('beziehungen');
        Schema::dropIfExists('kontakte');
        Schema::dropIfExists('haushalte');
    }
};
