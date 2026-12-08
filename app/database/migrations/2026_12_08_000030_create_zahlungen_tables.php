<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money coming in: imported bank statements, their entries, and what each entry was assigned to
 * (membership fee, donation, credit). Amounts in Rappen. Every row keeps date, purpose and origin,
 * so the bookkeeping in v2 can derive postings without changing these tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            // For organisations that only receive donations: known IBAN without open invoice = donation.
            $table->boolean('auto_spende')->default(false);
        });

        Schema::create('kontoimporte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('dateiname');
            $table->string('format', 20);
            $table->string('konto_iban', 34)->nullable();
            $table->unsignedInteger('anzahl_neu')->default(0);
            $table->unsignedInteger('anzahl_bekannt')->default(0);
            $table->unsignedInteger('anzahl_automatisch')->default(0);
            $table->timestamps();
        });

        Schema::create('bankbuchungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontoimport_id')->nullable()->constrained('kontoimporte')->nullOnDelete();
            $table->string('bankreferenz', 120);
            $table->string('richtung', 12); // gutschrift | belastung
            $table->boolean('ist_rueckbuchung')->default(false);
            $table->unsignedBigInteger('betrag_rappen');
            $table->string('waehrung', 3)->default('CHF');
            $table->date('valuta');
            $table->date('buchungsdatum')->nullable();
            $table->string('gegenpartei_name')->nullable();
            $table->string('gegenpartei_adresse')->nullable();
            $table->string('gegenpartei_iban', 34)->nullable();
            $table->string('referenz', 35)->nullable();
            $table->text('mitteilung')->nullable();
            // automatisch | vorgeschlagen (= Prüfliste) | bestaetigt | ignoriert | belastung (stored, not booked in v1)
            $table->string('status', 20);
            $table->string('hinweis')->nullable();
            $table->foreignId('kontakt_id')->nullable()->constrained('kontakte')->nullOnDelete();
            $table->json('vorschlag')->nullable();
            $table->foreignId('aufgehoben_durch_id')->nullable()->constrained('bankbuchungen')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organisation_id', 'bankreferenz']);
            $table->index(['organisation_id', 'status']);
        });

        Schema::create('beitragsrechnungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte');
            $table->foreignId('mitgliedschaft_id')->nullable()->constrained('mitgliedschaften')->nullOnDelete();
            $table->unsignedSmallInteger('jahr');
            $table->unsignedBigInteger('betrag_rappen');
            $table->date('rechnungsdatum');
            $table->date('faellig_am');
            $table->string('status', 20)->default('offen'); // offen | teilweise | bezahlt | erlassen
            $table->unsignedTinyInteger('mahnstufe')->default(0);
            $table->date('gemahnt_am')->nullable();
            $table->boolean('zaehlt_als_spende')->default(false);
            $table->timestamps();
            $table->index(['organisation_id', 'status']);
        });

        Schema::create('beitragszahlungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('beitragsrechnung_id')->constrained('beitragsrechnungen')->cascadeOnDelete();
            $table->foreignId('bankbuchung_id')->nullable()->constrained('bankbuchungen')->nullOnDelete();
            $table->bigInteger('betrag_rappen'); // negative for reversals
            $table->date('datum');
            $table->string('herkunft', 20); // bank | manuell | guthaben
            $table->timestamps();
        });

        Schema::create('spenden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte');
            $table->unsignedBigInteger('betrag_rappen');
            $table->date('datum');
            $table->string('zahlungsart', 20); // bank | bar | online | andere
            $table->string('zweck')->nullable();
            $table->string('vermerk')->nullable();
            $table->string('herkunft', 20); // manuell | csv | bank | anbieter
            $table->foreignId('bankbuchung_id')->nullable()->constrained('bankbuchungen')->nullOnDelete();
            $table->string('transaktions_id', 120)->nullable();
            $table->string('dank_status', 20)->default('vorgeschlagen'); // vorgeschlagen | verschickt | nicht_noetig
            $table->date('storniert_am')->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'datum']);
        });

        Schema::create('guthaben', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte');
            $table->foreignId('bankbuchung_id')->nullable()->constrained('bankbuchungen')->nullOnDelete();
            $table->unsignedBigInteger('betrag_rappen');
            $table->date('datum');
            $table->foreignId('verrechnet_mit_id')->nullable()->constrained('beitragsrechnungen')->nullOnDelete();
            $table->date('verrechnet_am')->nullable();
            $table->date('storniert_am')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guthaben');
        Schema::dropIfExists('spenden');
        Schema::dropIfExists('beitragszahlungen');
        Schema::dropIfExists('beitragsrechnungen');
        Schema::dropIfExists('bankbuchungen');
        Schema::dropIfExists('kontoimporte');
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('auto_spende'));
    }
};
