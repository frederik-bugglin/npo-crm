<?php

namespace App\Services\Datenschutz;

use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Bescheinigung;
use App\Models\Guthaben;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\OnlineSpende;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\Verdankung;
use App\Models\Verlaufseintrag;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Anonymised contacts keep amounts and dates only as long as bookkeeping records must be kept:
 * 10 years after the end of the year of their last record (CH and DE). After that everything
 * about them is deleted for good, including the audit entries of those records.
 */
class Aufbewahrung
{
    public const JAHRE = 10;

    /** Year of the contact's newest record that counts for the retention period, null if there is none. */
    public function letztesJahr(Kontakt $k): ?int
    {
        $rechnungen = Beitragsrechnung::where('kontakt_id', $k->id);
        $daten = [
            Spende::where('kontakt_id', $k->id)->max('datum'),
            (clone $rechnungen)->max('rechnungsdatum'),
            Beitragszahlung::whereIn('beitragsrechnung_id', (clone $rechnungen)->select('id'))->max('datum'),
            Bescheinigung::where('kontakt_id', $k->id)->max('ausgestellt_am'),
            Guthaben::where('kontakt_id', $k->id)->max('datum'),
            OnlineSpende::where('kontakt_id', $k->id)->max('datum'),
            Bankbuchung::where('kontakt_id', $k->id)->max('valuta'),
            Verdankung::where('kontakt_id', $k->id)->max('created_at'),
            Sendung::where('kontakt_id', $k->id)->max('created_at'),
        ];
        $jahre = array_map(fn ($d) => (int) substr((string) $d, 0, 4), array_filter($daten));
        $jahre[] = (int) $rechnungen->max('jahr');
        $jahre[] = (int) Bescheinigung::where('kontakt_id', $k->id)->max('jahr');

        return max($jahre) ?: null;
    }

    /** First day on which the contact may be deleted. */
    public function loeschbarAb(Kontakt $k): Carbon
    {
        $jahr = $this->letztesJahr($k);

        return $jahr === null ? today() : today()->setDate($jahr + self::JAHRE + 1, 1, 1);
    }

    /**
     * Anonymised contacts with the day they may be deleted, soonest first.
     *
     * @return Collection<int, array{kontakt: Kontakt, letztes_jahr: ?int, ab: Carbon}>
     */
    public function uebersicht(): Collection
    {
        return Kontakt::whereNotNull('anonymisiert_am')->get()
            ->map(fn (Kontakt $k) => ['kontakt' => $k, 'letztes_jahr' => $this->letztesJahr($k), 'ab' => $this->loeschbarAb($k)])
            ->sortBy(fn ($z) => $z['ab']->timestamp)->values();
    }

    /** Deletes every anonymised contact of the current organisation whose retention period is over. */
    public function loescheFaellige(): int
    {
        $faellig = $this->uebersicht()->filter(fn ($z) => $z['ab']->lte(today()));
        $faellig->each(fn ($z) => $this->loesche($z['kontakt']));
        if ($faellig->isNotEmpty()) {
            Protokoll::schreibe('endgültig gelöscht', Organisation::aktuelle(), ['kontakte' => $faellig->count()]);
        }

        return $faellig->count();
    }

    /** Deletes the contact and all records about it. Only for anonymised contacts. */
    private function loesche(Kontakt $k): void
    {
        abort_unless($k->anonymisiert_am !== null, 422);

        DB::transaction(function () use ($k) {
            $rechnungen = Beitragsrechnung::where('kontakt_id', $k->id)->pluck('id');
            $ids = [
                'Kontakt' => [$k->id],
                'Spende' => Spende::where('kontakt_id', $k->id)->pluck('id')->all(),
                'OnlineSpende' => OnlineSpende::where('kontakt_id', $k->id)->pluck('id')->all(),
                'Beitragsrechnung' => $rechnungen->all(),
                'Bescheinigung' => Bescheinigung::where('kontakt_id', $k->id)->pluck('id')->all(),
                'Verdankung' => Verdankung::where('kontakt_id', $k->id)->pluck('id')->all(),
                'Guthaben' => Guthaben::where('kontakt_id', $k->id)->pluck('id')->all(),
                'Mitgliedschaft' => Mitgliedschaft::where('kontakt_id', $k->id)->pluck('id')->all(),
                'Sendung' => Sendung::where('kontakt_id', $k->id)->pluck('id')->all(),
            ];

            // Query deletes on purpose: model events would write audit entries about the person.
            Sendung::where('kontakt_id', $k->id)->delete();
            Bescheinigung::where('kontakt_id', $k->id)->update(['ersetzt_durch_id' => null]);
            Bescheinigung::where('kontakt_id', $k->id)->delete();
            Spende::where('kontakt_id', $k->id)->delete();
            OnlineSpende::where('kontakt_id', $k->id)->delete();
            Guthaben::where('kontakt_id', $k->id)->delete();
            Beitragszahlung::whereIn('beitragsrechnung_id', $rechnungen)->delete();
            Beitragsrechnung::whereIn('id', $rechnungen)->delete();
            Verdankung::where('kontakt_id', $k->id)->delete();
            Mitgliedschaft::where('kontakt_id', $k->id)->delete();
            Verlaufseintrag::spurlosEntfernen($k->id);
            // Bank entries belong to the organisation's statements; they were already stripped of personal data.
            Bankbuchung::where('kontakt_id', $k->id)->update(['kontakt_id' => null]);
            Kontakt::whereKey($k->id)->delete();

            foreach ($ids as $typ => $liste) {
                if ($liste) {
                    Protokoll::where('objekt_typ', $typ)->whereIn('objekt_id', $liste)->delete();
                }
            }
        });
    }
}
