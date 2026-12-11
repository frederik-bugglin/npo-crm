<?php

namespace App\Services;

use App\Models\Bescheinigung;
use App\Models\Kontakt;
use App\Models\Protokoll;
use App\Models\SelbstpflegeAnfrage;
use App\Models\Sendung;
use App\Models\SitzungTeilnahme;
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
        'kontakt_emails' => ['kontakt_id'],
        'beziehungen' => ['kontakt_id', 'bezogener_kontakt_id'],
        'spenden' => ['kontakt_id'],
        'beitragsrechnungen' => ['kontakt_id'],
        'guthaben' => ['kontakt_id'],
        'bankbuchungen' => ['kontakt_id'],
        'verdankungen' => ['kontakt_id'],
        'sendungen' => ['kontakt_id'],
        'online_spenden' => ['kontakt_id'],
        'verlaufseintraege' => ['kontakt_id'],
        'sitzung_teilnahmen' => ['kontakt_id'],
        'abstimmung_zugaenge' => ['kontakt_id'],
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

            // Categories are a set: the remaining contact gets the union, without duplicate rows.
            $bleibt->kategorien()->syncWithoutDetaching(DB::table('kategorie_kontakt')->where('kontakt_id', $dublette->id)->pluck('kategorie_id')->all());
            DB::table('kategorie_kontakt')->where('kontakt_id', $dublette->id)->delete();

            $this->emailsVorbereiten($bleibt, $dublette);
            foreach (self::VERWEISE as $tabelle => $spalten) {
                foreach ($spalten as $spalte) {
                    DB::table($tabelle)->where($spalte, $dublette->id)->update([$spalte => $bleibt->id]);
                }
            }
            // Notes are found by the contact named in their creation entry (see Verlaufseintrag::spurlosEntfernen),
            // also once removed; that entry has to follow the note, or anonymising would miss its text.
            Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('aktion', 'erstellt')
                ->whereIn('aenderungen->kontakt_id', [$dublette->id, (string) $dublette->id])
                ->update(['aenderungen->kontakt_id' => $bleibt->id]);
            $this->bescheinigungenUebernehmen($bleibt, $dublette);
            $this->anfragenUebernehmen($bleibt, $dublette);
            $this->teilnahmenBereinigen($bleibt);
            // A relationship of the merged contact with itself makes no sense after the merge.
            DB::table('beziehungen')->whereColumn('kontakt_id', 'bezogener_kontakt_id')->delete();

            Protokoll::schreibe('zusammengeführt', $bleibt, [
                'dublette' => ['alt' => $dublette->id.' '.$dublette->anzeigename(), 'neu' => null],
            ]);
            $dublette->delete();

            return $bleibt->refresh();
        });
    }

    /** Both invited to the same meeting: one invitation stays, a second one still waiting is dropped. */
    private function teilnahmenBereinigen(Kontakt $bleibt): void
    {
        $doppelt = SitzungTeilnahme::where('kontakt_id', $bleibt->id)->orderBy('id')->get()->groupBy('sitzung_id')
            ->flatMap(fn ($gruppe) => $gruppe->slice(1))->pluck('id');
        if ($doppelt->isEmpty()) {
            return;
        }
        Sendung::where('bezug_typ', (new SitzungTeilnahme)->getMorphClass())->whereIn('bezug_id', $doppelt)->where('status', 'wartend')->delete();
        SitzungTeilnahme::whereIn('id', $doppelt)->delete();
    }

    /**
     * No address gets lost and none is doubled: further addresses equal to the main one or to an address
     * of the remaining contact go, the duplicate's main address becomes a further one. Runs before the
     * duplicate's rows move over, which a unique key on contact and address would refuse.
     */
    private function emailsVorbereiten(Kontakt $bleibt, Kontakt $dublette): void
    {
        $gesehen = array_filter([mb_strtolower(trim((string) $bleibt->email))]);
        foreach ([...$bleibt->emails()->get(), ...$dublette->emails()->get()] as $e) {
            if (in_array($e->email, $gesehen, true)) {
                $e->delete();
            } else {
                $gesehen[] = $e->email;
            }
        }
        $alt = mb_strtolower(trim((string) $dublette->email));
        if ($alt !== '' && ! in_array($alt, $gesehen, true)) {
            $bleibt->emails()->create(['email' => $alt, 'art' => 'andere']);
        }
    }

    /**
     * Receipts move along. Where both had a valid receipt for the same year, the duplicate's becomes
     * history (superseded by the remaining one), whose total then differs and shows up for correction.
     */
    private function bescheinigungenUebernehmen(Kontakt $bleibt, Kontakt $dublette): void
    {
        foreach (Bescheinigung::where('kontakt_id', $dublette->id)->orderBy('version')->get() as $b) {
            $vorhanden = Bescheinigung::where('kontakt_id', $bleibt->id)->where('jahr', $b->jahr);
            $versionFrei = ! (clone $vorhanden)->where('version', $b->version)->exists();
            $eigene = (clone $vorhanden)->gueltig()->first();
            $b->update([
                'kontakt_id' => $bleibt->id,
                'version' => $versionFrei ? $b->version : (clone $vorhanden)->max('version') + 1,
                'ersetzt_durch_id' => $b->ersetzt_durch_id ?? $eigene?->id,
            ]);
        }
    }

    /** Self-service requests move along; in a round where both were asked, the submitted one is kept. */
    private function anfragenUebernehmen(Kontakt $bleibt, Kontakt $dublette): void
    {
        foreach (SelbstpflegeAnfrage::where('kontakt_id', $dublette->id)->get() as $a) {
            $eigene = SelbstpflegeAnfrage::where('kontakt_id', $bleibt->id)->where('runde_id', $a->runde_id)->first();
            if ($eigene && ($eigene->status === 'eingereicht' || $a->status !== 'eingereicht')) {
                $a->delete();

                continue;
            }
            $eigene?->delete();
            $a->update(['kontakt_id' => $bleibt->id]);
        }
    }
}
