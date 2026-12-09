<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kassen')) {
            Schema::create('kassen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                // Each cash box is an account of its own in the books.
                $table->foreignId('konto_id')->unique()->constrained('konten');
                $table->string('name', 60);
                $table->string('verantwortlich', 100)->nullable();
                $table->boolean('aktiv')->default(true);
                $table->timestamps();
            });
            // Books set up before this change get their cash account as the first cash box.
            $jetzt = now();
            foreach (DB::table('konten')->where('rolle', 'kasse')->get() as $k) {
                DB::table('kassen')->insert(['organisation_id' => $k->organisation_id, 'konto_id' => $k->id, 'name' => 'Handkasse', 'created_at' => $jetzt, 'updated_at' => $jetzt]);
            }
        }
        foreach (['spenden', 'beitragszahlungen'] as $tabelle) {
            if (! Schema::hasColumn($tabelle, 'kasse_id')) {
                Schema::table($tabelle, fn (Blueprint $t) => $t->foreignId('kasse_id')->nullable()->constrained('kassen')->nullOnDelete());
            }
        }
    }

    public function down(): void
    {
        foreach (['spenden', 'beitragszahlungen'] as $tabelle) {
            Schema::table($tabelle, fn (Blueprint $t) => $t->dropConstrainedForeignId('kasse_id'));
        }
        Schema::dropIfExists('kassen');
    }
};
