<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Structured creditor address, as the QR bill carries it and pain.001 expects it.
        Schema::table('eingangsrechnungen', function (Blueprint $t) {
            $t->string('strasse', 70)->nullable();
            $t->string('hausnummer', 16)->nullable();
            $t->string('plz', 16)->nullable();
            $t->string('ort', 35)->nullable();
            $t->string('land', 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('eingangsrechnungen', fn (Blueprint $t) => $t->dropColumn(['strasse', 'hausnummer', 'plz', 'ort', 'land']));
    }
};
