<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An invoice paid in cash: the entry that took the money out of the cash box.
        Schema::table('eingangsrechnungen', function (Blueprint $t) {
            $t->foreignId('zahlung_buchung_id')->nullable()->constrained('buchungen')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('eingangsrechnungen', fn (Blueprint $t) => $t->dropConstrainedForeignId('zahlung_buchung_id'));
    }
};
