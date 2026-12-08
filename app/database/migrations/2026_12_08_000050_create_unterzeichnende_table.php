<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // People who sign letters, e.g. president and treasurer, each with an optional scanned signature.
        Schema::create('unterzeichnende', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('name');
            $table->string('funktion')->nullable();
            $table->string('bild')->nullable();
            $table->unsignedSmallInteger('reihenfolge')->default(0);
            $table->timestamps();
        });

        Schema::table('organisationen', function (Blueprint $table) {
            // Who signs which kind of letter: {"beitragsrechnung": [ids], ...}; missing kinds use the first person.
            $table->json('unterschriften')->nullable();
        });

        foreach (DB::table('organisationen')->whereNotNull('unterschrift_name')->get() as $o) {
            DB::table('unterzeichnende')->insert([
                'organisation_id' => $o->id,
                'name' => $o->unterschrift_name,
                'funktion' => $o->unterschrift_funktion,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('organisationen', function (Blueprint $table) {
            $table->dropColumn(['unterschrift_name', 'unterschrift_funktion']);
        });
    }

    public function down(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            $table->string('unterschrift_name')->nullable();
            $table->string('unterschrift_funktion')->nullable();
            $table->dropColumn('unterschriften');
        });
        Schema::dropIfExists('unterzeichnende');
    }
};
