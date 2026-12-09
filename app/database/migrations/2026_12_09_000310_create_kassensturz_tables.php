<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kassenstuerze', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kasse_id')->constrained('kassen');
            $table->date('datum');
            // Count per denomination in centimes => pieces, e.g. {"2000": 3}.
            $table->json('zaehlung');
            $table->bigInteger('ist_rappen');
            $table->bigInteger('soll_rappen');
            $table->string('begruendung', 200)->nullable();
            $table->foreignId('buchung_id')->nullable()->constrained('buchungen');
            $table->foreignId('erfasst_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('kassenabschluesse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kasse_id')->constrained('kassen');
            $table->date('bis');
            $table->bigInteger('bestand_rappen');
            $table->foreignId('erfasst_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kasse_id', 'bis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kassenabschluesse');
        Schema::dropIfExists('kassenstuerze');
    }
};
