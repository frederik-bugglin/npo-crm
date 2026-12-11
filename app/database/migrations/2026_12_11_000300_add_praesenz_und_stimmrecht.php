<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mitgliedschaftstypen', 'stimmrecht')) {
            // Most kinds of membership vote; supporters without a vote are switched off by hand.
            Schema::table('mitgliedschaftstypen', fn (Blueprint $t) => $t->boolean('stimmrecht')->default(true));
        }
        if (! Schema::hasColumn('sitzung_teilnahmen', 'stimmberechtigt')) {
            Schema::table('sitzung_teilnahmen', function (Blueprint $t) {
                $t->boolean('stimmberechtigt')->default(false);
                $t->boolean('anwesend')->default(false);
            });
            // Lists made before: whoever had a membership with a vote on the day of the meeting.
            foreach (DB::table('sitzung_teilnahmen')->join('sitzungen', 'sitzungen.id', '=', 'sitzung_teilnahmen.sitzung_id')
                ->select('sitzung_teilnahmen.id', 'sitzung_teilnahmen.kontakt_id', 'sitzungen.beginn')->get() as $z) {
                $tag = substr((string) $z->beginn, 0, 10);
                $stimme = DB::table('mitgliedschaften')->join('mitgliedschaftstypen', 'mitgliedschaftstypen.id', '=', 'mitgliedschaften.mitgliedschaftstyp_id')
                    ->where('mitgliedschaften.kontakt_id', $z->kontakt_id)->where('mitgliedschaftstypen.stimmrecht', true)
                    ->whereDate('mitgliedschaften.beginn', '<=', $tag)
                    ->where(fn ($q) => $q->whereNull('mitgliedschaften.ende')->orWhereDate('mitgliedschaften.ende', '>=', $tag))->exists();
                DB::table('sitzung_teilnahmen')->where('id', $z->id)->update(['stimmberechtigt' => $stimme]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('sitzung_teilnahmen', fn (Blueprint $t) => $t->dropColumn(['stimmberechtigt', 'anwesend']));
        Schema::table('mitgliedschaftstypen', fn (Blueprint $t) => $t->dropColumn('stimmrecht'));
    }
};
