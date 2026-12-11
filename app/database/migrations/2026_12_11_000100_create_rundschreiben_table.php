<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One text to a chosen group, e.g. the invitation to the general meeting. Each recipient gets a row in sendungen.
        Schema::create('rundschreiben', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('betreff', 200);
            $table->text('text');
            $table->json('uebersetzungen')->nullable(); // language => [betreff, text]; without one the German text is used
            $table->string('auswahl', 40); // mitglieder | kategorie:ID
            $table->string('auswahl_name'); // kept as it was, the category may be renamed or deleted later
            $table->timestamp('versendet_am')->nullable(); // set once; afterwards the text is locked
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rundschreiben');
    }
};
