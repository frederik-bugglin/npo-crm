<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('spesenzugaenge')) {
            Schema::create('spesenzugaenge', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->string('name', 100);
                $table->string('iban', 42)->nullable();
                // The link stays copyable for the cashier; lookups go by hash only.
                $table->text('token');
                $table->char('token_hash', 64)->unique();
                $table->boolean('aktiv')->default(true);
                $table->foreignId('erstellt_von')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('eingangsrechnungen', 'spesenzugang_id')) {
            Schema::table('eingangsrechnungen', function (Blueprint $table) {
                $table->foreignId('spesenzugang_id')->nullable()->after('erfasst_von')->constrained('spesenzugaenge')->nullOnDelete();
                $table->json('positionen')->nullable()->after('spesenzugang_id');
                // Submitted expenses get their category only when the cashier checks them.
                $table->foreignId('konto_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('eingangsrechnungen', 'spesenzugang_id')) {
            Schema::table('eingangsrechnungen', function (Blueprint $table) {
                $table->dropConstrainedForeignId('spesenzugang_id');
                $table->dropColumn('positionen');
            });
        }
        Schema::dropIfExists('spesenzugaenge');
    }
};
