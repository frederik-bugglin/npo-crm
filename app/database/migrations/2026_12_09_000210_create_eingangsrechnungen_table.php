<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('eingangsrechnungen')) {
            Schema::create('eingangsrechnungen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->string('lieferant', 100);
                $table->string('iban', 34)->nullable();
                $table->string('referenz', 30)->nullable();
                $table->string('mitteilung', 140)->nullable();
                $table->unsignedBigInteger('betrag_rappen');
                $table->date('rechnungsdatum');
                $table->date('faellig_am');
                $table->string('text', 200);
                $table->foreignId('konto_id')->constrained('konten');
                $table->foreignId('kostenstelle_id')->nullable()->constrained('kostenstellen');
                // offen | storniert; release and payment follow in later steps.
                $table->string('status', 12)->default('offen');
                $table->foreignId('erfasst_von')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['organisation_id', 'status', 'faellig_am']);
                $table->index(['organisation_id', 'iban']);
            });
        }
        if (! Schema::hasColumn('belege', 'eingangsrechnung_id')) {
            Schema::table('belege', function (Blueprint $table) {
                $table->foreignId('eingangsrechnung_id')->nullable()->after('buchung_id')->constrained('eingangsrechnungen');
            });
        }
        // Invoices book against the payables account; older charts know it only by its number.
        DB::table('konten')->where('nummer', '2000')->whereNull('rolle')->update(['rolle' => 'verbindlichkeiten']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('belege', 'eingangsrechnung_id')) {
            Schema::table('belege', function (Blueprint $table) {
                $table->dropConstrainedForeignId('eingangsrechnung_id');
            });
        }
        Schema::dropIfExists('eingangsrechnungen');
    }
};
