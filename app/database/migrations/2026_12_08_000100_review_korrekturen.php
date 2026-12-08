<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fixes from the review: reversed fee payments, credit links, revoked receipts, one invoice per membership and year. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beitragszahlungen', function (Blueprint $table) {
            // A reversal marks the payment instead of booking a counter entry in another year.
            $table->date('storniert_am')->nullable()->after('herkunft');
            $table->foreignId('guthaben_id')->nullable()->after('bankbuchung_id')->constrained('guthaben')->nullOnDelete();
        });
        Schema::table('bescheinigungen', function (Blueprint $table) {
            $table->timestamp('widerrufen_am')->nullable()->after('ausgestellt_am');
        });
        Schema::table('beitragsrechnungen', function (Blueprint $table) {
            $table->unique(['organisation_id', 'mitgliedschaft_id', 'jahr']);
        });
    }

    public function down(): void
    {
        Schema::table('beitragsrechnungen', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'mitgliedschaft_id', 'jahr']);
        });
        Schema::table('bescheinigungen', function (Blueprint $table) {
            $table->dropColumn('widerrufen_am');
        });
        Schema::table('beitragszahlungen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guthaben_id');
            $table->dropColumn('storniert_am');
        });
    }
};
