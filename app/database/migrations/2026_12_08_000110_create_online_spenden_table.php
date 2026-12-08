<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Donations made through a payment provider (RaiseNow, Payrexx, Stripe, PayPal, Datatrans), imported from its export. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_spenden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('anbieter', 20);
            $table->string('transaktions_id', 120);
            $table->unsignedBigInteger('betrag_rappen');
            $table->unsignedBigInteger('gebuehr_rappen')->nullable();
            $table->string('waehrung', 3)->default('CHF');
            $table->date('datum');
            // Payout the provider transferred this donation with; groups donations for the collective credit.
            $table->string('auszahlung', 120)->nullable();
            $table->string('zahlart', 40)->nullable();
            $table->string('vorname')->nullable();
            $table->string('nachname')->nullable();
            $table->string('firma')->nullable();
            $table->string('email')->nullable();
            $table->string('strasse')->nullable();
            $table->string('plz', 10)->nullable();
            $table->string('ort')->nullable();
            $table->string('land', 2)->nullable();
            $table->string('zweck')->nullable();
            // automatisch | vorgeschlagen (= Prüfliste) | bestaetigt | ignoriert | erstattet
            $table->string('status', 20);
            $table->string('hinweis')->nullable();
            $table->foreignId('kontakt_id')->nullable()->constrained('kontakte')->nullOnDelete();
            $table->foreignId('bankbuchung_id')->nullable()->constrained('bankbuchungen')->nullOnDelete();
            $table->unsignedBigInteger('import_nr');
            $table->timestamps();
            $table->unique(['organisation_id', 'anbieter', 'transaktions_id']);
            $table->index(['organisation_id', 'status']);
        });
        Schema::table('spenden', function (Blueprint $table) {
            $table->foreignId('online_spende_id')->nullable()->after('bankbuchung_id')->constrained('online_spenden')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('spenden', function (Blueprint $table) {
            $table->dropConstrainedForeignId('online_spende_id');
        });
        Schema::dropIfExists('online_spenden');
    }
};
