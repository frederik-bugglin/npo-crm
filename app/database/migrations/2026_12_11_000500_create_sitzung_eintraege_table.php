<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sitzungen', 'vorsitz')) {
            Schema::table('sitzungen', function (Blueprint $t) {
                $t->string('vorsitz', 150)->nullable();
                $t->string('protokoll_fuehrung', 150)->nullable();
                $t->timestamp('protokoll_abgeschlossen_am')->nullable();
            });
        }
        if (! Schema::hasTable('sitzung_eintraege')) {
            // The minutes: notes, decisions, elections and open tasks, each under an agenda item.
            Schema::create('sitzung_eintraege', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('sitzung_id')->constrained('sitzungen')->cascadeOnDelete();
                $table->foreignId('traktandum_id')->nullable()->constrained('traktanden')->nullOnDelete();
                $table->string('art', 12); // notiz | beschluss | wahl | pendenz
                $table->text('text');
                $table->string('ergebnis', 12)->nullable(); // angenommen | abgelehnt
                $table->unsignedSmallInteger('ja')->nullable();
                $table->unsignedSmallInteger('nein')->nullable();
                $table->unsignedSmallInteger('enthaltung')->nullable();
                // Elected person, or who takes care of a task.
                $table->string('person', 150)->nullable();
                $table->date('faellig_am')->nullable();
                $table->timestamp('erledigt_am')->nullable();
                $table->timestamps();
                $table->index(['sitzung_id', 'traktandum_id']);
                $table->index(['organisation_id', 'art', 'erledigt_am']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sitzung_eintraege');
        Schema::table('sitzungen', fn (Blueprint $t) => $t->dropColumn(['vorsitz', 'protokoll_fuehrung', 'protokoll_abgeschlossen_am']));
    }
};
