<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            if (! Schema::hasColumn('organisationen', 'geschaeftsjahr_beginn_monat')) {
                $table->unsignedTinyInteger('geschaeftsjahr_beginn_monat')->default(1);
                // Book membership fees when invoiced (receivables) instead of when paid.
                $table->boolean('debitoren_fuehren')->default(false);
            }
        });

        if (! Schema::hasTable('konten')) {
            Schema::create('konten', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->string('nummer', 10);
                $table->string('name', 100);
                $table->string('art', 10); // aktiv | passiv | aufwand | ertrag
                // Role for automatic bookings, e.g. bank, spenden; at most one account per role.
                $table->string('rolle', 20)->nullable();
                $table->boolean('aktiv')->default(true);
                $table->timestamps();
                $table->unique(['organisation_id', 'nummer']);
                $table->unique(['organisation_id', 'rolle']);
            });
        }

        if (! Schema::hasTable('geschaeftsjahre')) {
            Schema::create('geschaeftsjahre', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->date('beginn');
                $table->date('ende');
                $table->timestamp('abgeschlossen_am')->nullable();
                $table->timestamps();
                $table->unique(['organisation_id', 'beginn']);
            });
        }

        if (! Schema::hasTable('eroeffnungssalden')) {
            Schema::create('eroeffnungssalden', function (Blueprint $table) {
                $table->id();
                $table->foreignId('geschaeftsjahr_id')->constrained('geschaeftsjahre')->cascadeOnDelete();
                $table->foreignId('konto_id')->constrained('konten');
                // Positive = debit balance (assets), negative = credit balance (liabilities, capital).
                $table->bigInteger('saldo_rappen');
                $table->unique(['geschaeftsjahr_id', 'konto_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('eroeffnungssalden');
        Schema::dropIfExists('geschaeftsjahre');
        Schema::dropIfExists('konten');
        Schema::table('organisationen', fn (Blueprint $t) => $t->dropColumn(['geschaeftsjahr_beginn_monat', 'debitoren_fuehren']));
    }
};
