<?php

use App\Models\Anrede;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('anreden')) {
            return;
        }
        Schema::create('anreden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            // Stored in kontakte.anrede; stays when the name changes.
            $table->string('schluessel', 40);
            $table->string('name', 60);
            // Per language (de, fr, it): anschrift, sie, du.
            $table->json('texte');
            $table->timestamps();
            $table->unique(['organisation_id', 'schluessel']);
        });
        $jetzt = now();
        foreach (DB::table('organisationen')->pluck('id') as $org) {
            foreach (Anrede::standard() as $schluessel => [$name, $texte]) {
                DB::table('anreden')->insert([
                    'organisation_id' => $org, 'schluessel' => $schluessel, 'name' => $name,
                    'texte' => json_encode($texte, JSON_UNESCAPED_UNICODE), 'created_at' => $jetzt, 'updated_at' => $jetzt,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('anreden');
    }
};
