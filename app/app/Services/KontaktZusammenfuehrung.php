<?php

namespace App\Services;

use App\Models\Kontakt;
use App\Models\Protokoll;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Merges a duplicate into the contact that stays. Every record pointing at the duplicate is moved,
 * so donations and memberships add up on one contact (and on one donation receipt).
 * Later stages register their tables in VERWEISE.
 */
class KontaktZusammenfuehrung
{
    /** table => foreign key columns that point at kontakte.id */
    public const VERWEISE = [
        'mitgliedschaften' => ['kontakt_id'],
        'bankverbindungen' => ['kontakt_id'],
        'beziehungen' => ['kontakt_id', 'bezogener_kontakt_id'],
        'spenden' => ['kontakt_id'],
        'beitragsrechnungen' => ['kontakt_id'],
        'guthaben' => ['kontakt_id'],
        'bankbuchungen' => ['kontakt_id'],
    ];

    /** Pairs that are probably the same person: same e-mail, or same name and postal code. */
    public function moeglicheDubletten(int $grenze = 100): Collection
    {
        $kontakte = Kontakt::query()->get(['id', 'typ', 'vorname', 'nachname', 'firma', 'email', 'plz', 'ort']);
        $paare = collect();
        $gesehen = [];

        $gruppen = [
            'gleiche E-Mail' => $kontakte->filter(fn ($k) => filled($k->email))->groupBy(fn ($k) => mb_strtolower(trim($k->email))),
            'gleicher Name und PLZ' => $kontakte->groupBy(fn ($k) => mb_strtolower(trim($k->listenname())).'|'.$k->plz),
        ];
        foreach ($gruppen as $grund => $gruppe) {
            foreach ($gruppe->filter(fn ($g) => $g->count() > 1) as $mitglieder) {
                $mitglieder = $mitglieder->sortBy('id')->values();
                for ($i = 1; $i < $mitglieder->count(); $i++) {
                    $schluessel = $mitglieder[0]->id.'-'.$mitglieder[$i]->id;
                    if (isset($gesehen[$schluessel])) {
                        continue;
                    }
                    $gesehen[$schluessel] = true;
                    $paare->push(['a' => $mitglieder[0], 'b' => $mitglieder[$i], 'grund' => $grund]);
                }
            }
        }

        return $paare->take($grenze)->values();
    }

    /**
     * @param  array<string, mixed>  $werte  field values chosen for the remaining contact
     */
    public function fuehreZusammen(Kontakt $bleibt, Kontakt $dublette, array $werte): Kontakt
    {
        return DB::transaction(function () use ($bleibt, $dublette, $werte) {
            $bleibt->fill(array_intersect_key($werte, array_flip(Kontakt::FELDER)))->save();

            foreach (self::VERWEISE as $tabelle => $spalten) {
                foreach ($spalten as $spalte) {
                    DB::table($tabelle)->where($spalte, $dublette->id)->update([$spalte => $bleibt->id]);
                }
            }
            // A relationship of the merged contact with itself makes no sense after the merge.
            DB::table('beziehungen')->whereColumn('kontakt_id', 'bezogener_kontakt_id')->delete();

            Protokoll::schreibe('zusammengeführt', $bleibt, [
                'dublette' => ['alt' => $dublette->id.' '.$dublette->anzeigename(), 'neu' => null],
            ]);
            $dublette->delete();

            return $bleibt->refresh();
        });
    }
}
