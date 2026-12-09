<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organisationen', 'freigabe_zwei')) {
            Schema::table('organisationen', function (Blueprint $table) {
                // Payments need two different people (four-eyes principle, e.g. ZEWO standard 7).
                $table->boolean('freigabe_zwei')->default(false)->after('debitoren_fuehren');
            });
        }
        if (! Schema::hasColumn('eingangsrechnungen', 'freigabe1_von')) {
            Schema::table('eingangsrechnungen', function (Blueprint $table) {
                $table->foreignId('freigabe1_von')->nullable()->after('status')->constrained('users')->nullOnDelete();
                $table->timestamp('freigabe1_am')->nullable()->after('freigabe1_von');
                $table->foreignId('freigabe2_von')->nullable()->after('freigabe1_am')->constrained('users')->nullOnDelete();
                $table->timestamp('freigabe2_am')->nullable()->after('freigabe2_von');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('eingangsrechnungen', 'freigabe1_von')) {
            Schema::table('eingangsrechnungen', function (Blueprint $table) {
                $table->dropConstrainedForeignId('freigabe1_von');
                $table->dropConstrainedForeignId('freigabe2_von');
                $table->dropColumn(['freigabe1_am', 'freigabe2_am']);
            });
        }
        if (Schema::hasColumn('organisationen', 'freigabe_zwei')) {
            Schema::table('organisationen', fn (Blueprint $t) => $t->dropColumn('freigabe_zwei'));
        }
    }
};
