<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const STANDARD = ['Vorstand', 'Mitarbeitende', 'Freiwillige', 'Stiftungen'];

    /** Every organisation starts with the usual categories; existing ones get those they do not have yet. */
    public function up(): void
    {
        $jetzt = now();
        foreach (DB::table('organisationen')->pluck('id') as $org) {
            $vorhanden = DB::table('kategorien')->where('organisation_id', $org)->pluck('name')->map(fn ($n) => mb_strtolower($n));
            foreach (self::STANDARD as $name) {
                if (! $vorhanden->contains(mb_strtolower($name))) {
                    DB::table('kategorien')->insert(['organisation_id' => $org, 'name' => $name, 'created_at' => $jetzt, 'updated_at' => $jetzt]);
                }
            }
        }
    }

    public function down(): void
    {
        // Categories may be in use by now; they stay.
    }
};
