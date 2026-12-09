<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The country of the payer's address as the bank reports it (ISO code), more reliable than the account's country.
        Schema::table('bankbuchungen', fn (Blueprint $t) => $t->string('gegenpartei_land', 2)->nullable());
    }

    public function down(): void
    {
        Schema::table('bankbuchungen', fn (Blueprint $t) => $t->dropColumn('gegenpartei_land'));
    }
};
