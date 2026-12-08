<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unterzeichnende', function (Blueprint $table) {
            $table->string('foto')->nullable();
        });
        Schema::table('organisationen', function (Blueprint $table) {
            // Where the signers' photos appear, per kind of letter: {"dankesbrief": "rand", ...}; missing means none.
            $table->json('foto_platz')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('unterzeichnende', fn (Blueprint $table) => $table->dropColumn('foto'));
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('foto_platz'));
    }
};
