<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL/MariaDB run schema changes outside transactions: each step checks whether it is
        // still needed, so a half-finished run completes on the next update.
        // How letters address people: "du" or "sie". Organisations set the default, contacts may differ.
        if (! Schema::hasColumn('organisationen', 'anredeform')) {
            Schema::table('organisationen', fn (Blueprint $table) => $table->string('anredeform', 3)->default('du'));
        }
        if (! Schema::hasColumn('kontakte', 'anredeform')) {
            Schema::table('kontakte', fn (Blueprint $table) => $table->string('anredeform', 3)->nullable());
        }
        // Templates exist per form; the ones saved so far are written with "du".
        if (! Schema::hasColumn('vorlagen', 'form')) {
            Schema::table('vorlagen', fn (Blueprint $table) => $table->string('form', 3)->default('du'));
        }
        // The new unique index first: MySQL keeps the old one as long as the foreign key on
        // organisation_id has no other index to use.
        if (! Schema::hasIndex('vorlagen', ['organisation_id', 'art', 'sprache', 'form'], 'unique')) {
            Schema::table('vorlagen', fn (Blueprint $table) => $table->unique(['organisation_id', 'art', 'sprache', 'form']));
        }
        if (Schema::hasIndex('vorlagen', ['organisation_id', 'art', 'sprache'], 'unique')) {
            Schema::table('vorlagen', fn (Blueprint $table) => $table->dropUnique(['organisation_id', 'art', 'sprache']));
        }
    }

    public function down(): void
    {
        Schema::table('vorlagen', function (Blueprint $table) {
            $table->unique(['organisation_id', 'art', 'sprache']);
        });
        Schema::table('vorlagen', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'art', 'sprache', 'form']);
            $table->dropColumn('form');
        });
        Schema::table('kontakte', fn (Blueprint $table) => $table->dropColumn('anredeform'));
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('anredeform'));
    }
};
