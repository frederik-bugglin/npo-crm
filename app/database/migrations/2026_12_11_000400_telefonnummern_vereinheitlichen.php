<?php

use App\Support\Telefon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Existing phone numbers get the stored form "+41 79 123 45 67"; numbers with notes stay as typed.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['kontakte', 'organisationen'] as $tabelle) {
            DB::table($tabelle)->whereNotNull('telefon')->orderBy('id')->select(['id', 'telefon'])
                ->each(function ($zeile) use ($tabelle) {
                    $neu = Telefon::normalisiere($zeile->telefon);
                    if ($neu !== $zeile->telefon) {
                        DB::table($tabelle)->where('id', $zeile->id)->update(['telefon' => $neu]);
                    }
                });
        }
    }

    public function down(): void {}
};
