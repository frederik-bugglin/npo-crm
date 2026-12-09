<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('zahlungslaeufe')) {
            Schema::create('zahlungslaeufe', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->string('msg_id', 35);
                $table->date('ausfuehrung_am');
                $table->unsignedInteger('anzahl');
                $table->unsignedBigInteger('summe_rappen');
                // The file as handed to the e-banking, kept for the audit trail and a second download.
                $table->longText('xml');
                $table->foreignId('erstellt_von')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('eingangsrechnungen', 'zahlungslauf_id')) {
            Schema::table('eingangsrechnungen', function (Blueprint $table) {
                $table->foreignId('zahlungslauf_id')->nullable()->after('freigabe2_am')->constrained('zahlungslaeufe')->nullOnDelete();
                $table->foreignId('bankbuchung_id')->nullable()->after('zahlungslauf_id')->constrained('bankbuchungen')->nullOnDelete();
                $table->date('bezahlt_am')->nullable()->after('bankbuchung_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('eingangsrechnungen', 'zahlungslauf_id')) {
            Schema::table('eingangsrechnungen', function (Blueprint $table) {
                $table->dropConstrainedForeignId('zahlungslauf_id');
                $table->dropConstrainedForeignId('bankbuchung_id');
                $table->dropColumn('bezahlt_am');
            });
        }
        Schema::dropIfExists('zahlungslaeufe');
    }
};
