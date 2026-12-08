<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kostenstellen')) {
            Schema::create('kostenstellen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->string('nummer', 10)->nullable();
                $table->string('name', 100);
                // projekt | bereich | fonds | anlass
                $table->string('art', 10);
                $table->date('beginn')->nullable();
                $table->date('ende')->nullable();
                $table->boolean('aktiv')->default(true);
                $table->timestamps();
                $table->unique(['organisation_id', 'nummer']);
            });
        }
        if (! Schema::hasColumn('buchungszeilen', 'kostenstelle_id')) {
            Schema::table('buchungszeilen', function (Blueprint $table) {
                $table->foreignId('kostenstelle_id')->nullable()->after('konto_id')->constrained('kostenstellen');
            });
        }
        if (! Schema::hasColumn('konten', 'kostenstelle_pflicht')) {
            Schema::table('konten', function (Blueprint $table) {
                $table->boolean('kostenstelle_pflicht')->default(false)->after('aktiv');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('buchungszeilen', 'kostenstelle_id')) {
            Schema::table('buchungszeilen', fn (Blueprint $t) => $t->dropConstrainedForeignId('kostenstelle_id'));
        }
        if (Schema::hasColumn('konten', 'kostenstelle_pflicht')) {
            Schema::table('konten', fn (Blueprint $t) => $t->dropColumn('kostenstelle_pflicht'));
        }
        Schema::dropIfExists('kostenstellen');
    }
};
