<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bankbuchungen', 'kostenstelle_id')) {
            Schema::table('bankbuchungen', function (Blueprint $table) {
                $table->foreignId('kostenstelle_id')->nullable()->constrained('kostenstellen')->nullOnDelete();
            });
        }
        // The default cost centre for incoming payments; existing entries keep their bookings.
        foreach (DB::table('organisationen')->pluck('id') as $org) {
            if (! DB::table('kostenstellen')->where('organisation_id', $org)->where('nummer', '0')->exists()) {
                DB::table('kostenstellen')->insert([
                    'organisation_id' => $org, 'nummer' => '0', 'name' => 'Allgemein', 'art' => 'bereich', 'aktiv' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('bankbuchungen', fn (Blueprint $t) => $t->dropConstrainedForeignId('kostenstelle_id'));
    }
};
