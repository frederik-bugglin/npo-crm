<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Backups cover the whole installation, so they belong to no organisation.
        Schema::create('sicherungen', function (Blueprint $table) {
            $table->id();
            $table->string('anlass', 20)->default('manuell');
            $table->string('status', 20)->default('laufend');
            $table->string('pfad');
            $table->boolean('mit_dateien')->default(true);
            $table->json('stand');
            $table->unsignedBigInteger('groesse')->nullable();
            $table->text('meldung')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sicherungen');
    }
};
