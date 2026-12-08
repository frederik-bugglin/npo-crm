<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How letters address people: "du" or "sie". Organisations set the default, contacts may differ.
        Schema::table('organisationen', fn (Blueprint $table) => $table->string('anredeform', 3)->default('du'));
        Schema::table('kontakte', fn (Blueprint $table) => $table->string('anredeform', 3)->nullable());
        // Templates exist per form; the ones saved so far are written with "du".
        Schema::table('vorlagen', function (Blueprint $table) {
            $table->string('form', 3)->default('du');
            $table->dropUnique(['organisation_id', 'art', 'sprache']);
            $table->unique(['organisation_id', 'art', 'sprache', 'form']);
        });
    }

    public function down(): void
    {
        Schema::table('vorlagen', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'art', 'sprache', 'form']);
            $table->unique(['organisation_id', 'art', 'sprache']);
            $table->dropColumn('form');
        });
        Schema::table('kontakte', fn (Blueprint $table) => $table->dropColumn('anredeform'));
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('anredeform'));
    }
};
