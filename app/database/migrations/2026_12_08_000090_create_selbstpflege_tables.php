<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A round of "please check your details", sent to a chosen group at once.
        Schema::create('selbstpflege_runden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('titel', 100);
            $table->date('frist');
            $table->date('gueltig_bis'); // links stop working after this day
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One personal request per contact; changes are only suggestions until someone accepts them.
        Schema::create('selbstpflege_anfragen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('runde_id')->constrained('selbstpflege_runden')->cascadeOnDelete();
            $table->foreignId('kontakt_id')->constrained('kontakte')->cascadeOnDelete();
            // Encrypted so letters can be rendered (and resent) later; looked up by hash.
            $table->text('token');
            $table->char('token_hash', 64)->unique();
            $table->text('code');
            $table->char('code_hash', 64)->unique();
            $table->string('status', 20)->default('offen'); // offen | bestaetigt | eingereicht | uebernommen | abgelehnt
            $table->json('aenderungen')->nullable(); // field => [old, new] at submit time
            $table->string('nachricht', 1000)->nullable();
            $table->timestamp('geoeffnet_am')->nullable();
            $table->timestamp('eingereicht_am')->nullable();
            $table->timestamp('erledigt_am')->nullable();
            $table->foreignId('erledigt_von')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['runde_id', 'kontakt_id']);
            $table->index(['organisation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('selbstpflege_anfragen');
        Schema::dropIfExists('selbstpflege_runden');
    }
};
