<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STANDARD = ['ansprechperson' => 'Ansprechperson', 'partner' => 'Partnerin/Partner', 'elternteil' => 'Elternteil', 'kind' => 'Kind', 'arbeitgeber' => 'Arbeitgeber', 'andere' => 'Andere'];

    public function up(): void
    {
        if (! Schema::hasTable('kategorien')) {
            Schema::create('kategorien', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->string('name', 60);
                $table->timestamps();
                $table->unique(['organisation_id', 'name']);
            });
            Schema::create('kategorie_kontakt', function (Blueprint $table) {
                $table->foreignId('kategorie_id')->constrained('kategorien')->cascadeOnDelete();
                $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
                $table->primary(['kategorie_id', 'kontakt_id']);
            });
        }
        if (! Schema::hasTable('beziehungsarten')) {
            Schema::create('beziehungsarten', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                // Stored in beziehungen.art; stays when the name changes.
                $table->string('schluessel', 40);
                $table->string('name', 60);
                $table->timestamps();
                $table->unique(['organisation_id', 'schluessel']);
            });
            $jetzt = now();
            foreach (DB::table('organisationen')->pluck('id') as $org) {
                foreach (self::STANDARD as $schluessel => $name) {
                    DB::table('beziehungsarten')->insert(['organisation_id' => $org, 'schluessel' => $schluessel, 'name' => $name, 'created_at' => $jetzt, 'updated_at' => $jetzt]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kategorie_kontakt');
        Schema::dropIfExists('kategorien');
        Schema::dropIfExists('beziehungsarten');
    }
};
