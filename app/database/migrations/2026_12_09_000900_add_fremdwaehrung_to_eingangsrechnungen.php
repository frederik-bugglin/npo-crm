<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Invoices in a foreign currency (EUR for a CHF organisation): the amount owed in that currency and the rate
        // it was entered at. betrag_rappen stays the book value in the organisation's currency.
        Schema::table('eingangsrechnungen', function (Blueprint $t) {
            $t->string('waehrung', 3)->nullable();
            $t->bigInteger('fremdbetrag_rappen')->nullable();
            $t->decimal('kurs', 12, 6)->nullable();
        });
        // What the bank reports for a debit: our own transaction id, and the amount in the currency it was sent in.
        Schema::table('bankbuchungen', function (Blueprint $t) {
            $t->string('end_to_end_id', 35)->nullable()->index();
            $t->bigInteger('instd_betrag_rappen')->nullable();
            $t->string('instd_waehrung', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('eingangsrechnungen', fn (Blueprint $t) => $t->dropColumn(['waehrung', 'fremdbetrag_rappen', 'kurs']));
        Schema::table('bankbuchungen', function (Blueprint $t) {
            $t->dropIndex(['end_to_end_id']);
            $t->dropColumn(['end_to_end_id', 'instd_betrag_rappen', 'instd_waehrung']);
        });
    }
};
