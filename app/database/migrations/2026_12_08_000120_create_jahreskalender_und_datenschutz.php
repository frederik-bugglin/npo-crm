<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            // Month in which the association's year starts (default: December with the self-service round).
            $table->unsignedTinyInteger('kalender_start')->default(12);
        });

        Schema::create('kalenderschritte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('schluessel', 30)->nullable(); // built-in step; null = own step of the organisation
            $table->string('titel', 100);
            $table->string('beschreibung', 500)->nullable();
            $table->unsignedTinyInteger('monat');
            $table->boolean('aktiv')->default(true);
            $table->timestamps();
            $table->unique(['organisation_id', 'schluessel']);
        });

        Schema::create('kalender_erledigt', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kalenderschritt_id')->constrained('kalenderschritte')->cascadeOnDelete();
            $table->unsignedSmallInteger('durchgang'); // year in which this pass of the calendar starts
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kalenderschritt_id', 'durchgang']);
        });

        Schema::table('kontakte', function (Blueprint $table) {
            $table->timestamp('anonymisiert_am')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kontakte', fn (Blueprint $table) => $table->dropColumn('anonymisiert_am'));
        Schema::dropIfExists('kalender_erledigt');
        Schema::dropIfExists('kalenderschritte');
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('kalender_start'));
    }
};
