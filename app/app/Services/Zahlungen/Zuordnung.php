<?php

namespace App\Services\Zahlungen;

use App\Models\Bankbuchung;
use App\Models\Bankverbindung;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Guthaben;
use App\Models\Kontakt;
use App\Models\Kontoimport;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Spende;
use App\Support\Referenz;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Turns bank entries into fee payments, donations and credits.
 * Automatic only where it is safe: own reference, or a known IBAN with an open invoice that the
 * amount does not exceed. Everything else goes to the review list with a proposal; a person decides.
 */
class Zuordnung
{
    public function __construct(private CamtLeser $leser) {}

    /** Imports a camt file. Entries already known by their bank reference are skipped. */
    public function importiere(string $xml, string $dateiname, ?int $userId): Kontoimport
    {
        $daten = $this->leser->lies($xml);
        $org = Organisation::aktuelle();

        return DB::transaction(function () use ($daten, $dateiname, $userId, $org) {
            $import = Kontoimport::create(['user_id' => $userId, 'dateiname' => mb_substr($dateiname, 0, 255), 'format' => $daten['format'], 'konto_iban' => $daten['konto_iban'], 'anzahl_neu' => 0, 'anzahl_bekannt' => 0, 'anzahl_automatisch' => 0]);
            $bekannt = Bankbuchung::whereIn('bankreferenz', array_column($daten['buchungen'], 'bankreferenz'))->pluck('bankreferenz')->flip();

            foreach ($daten['buchungen'] as $zeile) {
                if ($bekannt->has($zeile['bankreferenz'])) {
                    $import->anzahl_bekannt++;

                    continue;
                }
                $bekannt[$zeile['bankreferenz']] = true;
                $buchung = new Bankbuchung([...$zeile, 'kontoimport_id' => $import->id, 'status' => 'vorgeschlagen']);
                $this->ordneZu($buchung, $org);
                $import->anzahl_neu++;
                if ($buchung->status === 'automatisch') {
                    $import->anzahl_automatisch++;
                }
            }
            $import->save();

            return $import;
        });
    }

    /** Decides for one new entry and saves it with what it created. */
    public function ordneZu(Bankbuchung $b, Organisation $org): void
    {
        if (! $b->istGutschrift()) {
            $this->belastung($b);

            return;
        }
        if ($b->waehrung !== ($org->waehrung ?: 'CHF')) {
            $this->pruefen($b, null, "Andere Währung ({$b->waehrung}).");

            return;
        }

        // 1. Own reference.
        $ref = Referenz::lies($b->referenz);
        if ($ref && ($kontakt = Kontakt::find($ref['kontakt_id']))) {
            if ($ref['zweck'] === Referenz::ZWECK_SPENDE) {
                $this->bucheAutomatisch($b, $kontakt, ['spende' => $b->betrag_rappen]);

                return;
            }
            if ($ref['zweck'] === Referenz::ZWECK_BEITRAG) {
                $rechnung = $ref['beleg_id'] ? Beitragsrechnung::where('kontakt_id', $kontakt->id)->find($ref['beleg_id']) : null;
                $this->beitragOderPruefen($b, $kontakt, $rechnung ?? $this->aeltesteOffene($kontakt));

                return;
            }
            $this->pruefen($b, $kontakt, 'Referenz ohne Zweck.', ['spende' => $b->betrag_rappen]);

            return;
        }

        // 2. Known IBAN.
        $kontakt = $b->gegenpartei_iban ? Bankverbindung::where('iban', $b->gegenpartei_iban)->first()?->kontakt : null;
        if ($kontakt) {
            $rechnung = $this->aeltesteOffene($kontakt);
            if ($rechnung) {
                $this->beitragOderPruefen($b, $kontakt, $rechnung);
            } elseif ($org->auto_spende) {
                $this->bucheAutomatisch($b, $kontakt, ['spende' => $b->betrag_rappen]);
            } else {
                // Could be a fee for an event or a refund: never put that on a donation receipt unasked.
                $this->pruefen($b, $kontakt, 'Bekannte IBAN, keine offene Rechnung.', ['spende' => $b->betrag_rappen]);
            }

            return;
        }

        // 3. Name and address: only a proposal.
        $vorschlag = $this->kontaktNachName($b);
        $this->pruefen($b, $vorschlag, $vorschlag ? 'Vorschlag über den Namen.' : 'Kein passender Kontakt gefunden.', ['spende' => $b->betrag_rappen]);
    }

    private function beitragOderPruefen(Bankbuchung $b, Kontakt $kontakt, ?Beitragsrechnung $rechnung): void
    {
        if (! $rechnung || $rechnung->offenRappen() === 0) {
            $this->pruefen($b, $kontakt, 'Kein offener Beitrag.', ['guthaben' => $b->betrag_rappen]);

            return;
        }
        $offen = $rechnung->offenRappen();
        if ($b->betrag_rappen <= $offen) {
            // Exact or partial payment: the invoice keeps the rest open.
            $this->bucheAutomatisch($b, $kontakt, ['beitrag' => $b->betrag_rappen, 'beitragsrechnung_id' => $rechnung->id]);

            return;
        }
        $this->pruefen($b, $kontakt, 'Mehr als der offene Beitrag.', [
            'beitrag' => $offen, 'beitragsrechnung_id' => $rechnung->id, 'spende' => $b->betrag_rappen - $offen,
        ]);
    }

    private function aeltesteOffene(Kontakt $kontakt): ?Beitragsrechnung
    {
        return Beitragsrechnung::offen()->where('kontakt_id', $kontakt->id)->orderBy('jahr')->orderBy('id')->first();
    }

    /** Debits are stored for the bookkeeping in v2; only reversals and refunds to known contacts need a decision. */
    private function belastung(Bankbuchung $b): void
    {
        $kontakt = $b->gegenpartei_iban ? Bankverbindung::where('iban', $b->gegenpartei_iban)->first()?->kontakt : null;
        if ($b->ist_rueckbuchung || $kontakt) {
            $this->pruefen($b, $kontakt, $b->ist_rueckbuchung ? 'Rückbuchung: ursprüngliche Gutschrift wählen.' : 'Zahlung an einen Kontakt, z.B. Rückerstattung.');

            return;
        }
        $b->status = 'belastung';
        $b->save();
    }

    private function kontaktNachName(Bankbuchung $b): ?Kontakt
    {
        $name = trim((string) $b->gegenpartei_name);
        if ($name === '') {
            return null;
        }
        $woerter = collect(preg_split('/[\s,]+/u', mb_strtolower($name)))->filter(fn ($w) => mb_strlen($w) > 1)->values();
        $treffer = Kontakt::query()
            ->where(fn ($q) => $q->whereIn(DB::raw('lower(nachname)'), $woerter)->orWhere(DB::raw('lower(firma)'), mb_strtolower($name)))
            ->get()
            ->filter(fn (Kontakt $k) => $k->istOrganisation() || $woerter->contains(mb_strtolower((string) $k->vorname)));

        // Only a unique match is proposed; several would be a guess.
        return $treffer->count() === 1 ? $treffer->first() : null;
    }

    private function pruefen(Bankbuchung $b, ?Kontakt $kontakt, string $hinweis, array $vorschlag = []): void
    {
        $b->fill(['status' => 'vorgeschlagen', 'kontakt_id' => $kontakt?->id, 'hinweis' => $hinweis, 'vorschlag' => $vorschlag ?: null]);
        $b->save();
    }

    private function bucheAutomatisch(Bankbuchung $b, Kontakt $kontakt, array $aufteilung): void
    {
        $b->fill(['status' => 'automatisch', 'kontakt_id' => $kontakt->id, 'hinweis' => null, 'vorschlag' => null]);
        $b->save();
        $this->verbuche($b, $aufteilung);
    }

    /**
     * Confirms an entry from the review list: contact plus split into fee, donation and credit.
     * The IBAN is remembered, so the next payment from this account is recognised.
     *
     * @param  array{beitrag?: int, beitragsrechnung_id?: int, spende?: int, guthaben?: int, zweck?: string}  $aufteilung
     */
    public function bestaetige(Bankbuchung $b, Kontakt $kontakt, array $aufteilung): void
    {
        $summe = ($aufteilung['beitrag'] ?? 0) + ($aufteilung['spende'] ?? 0) + ($aufteilung['guthaben'] ?? 0);
        if ($summe !== $b->betrag_rappen) {
            throw new RuntimeException('Die Aufteilung ergibt nicht den Betrag der Buchung.');
        }
        DB::transaction(function () use ($b, $kontakt, $aufteilung) {
            $this->hebeAuf($b, protokollieren: false);
            $b->fill(['status' => 'bestaetigt', 'kontakt_id' => $kontakt->id, 'hinweis' => null, 'vorschlag' => null])->save();
            $this->verbuche($b, $aufteilung);
            $this->merkeIban($b, $kontakt);
            Protokoll::schreibe('zugeordnet', $b, ['kontakt' => ['alt' => null, 'neu' => $kontakt->anzeigename()]]);
        });
    }

    public function ignoriere(Bankbuchung $b): void
    {
        DB::transaction(function () use ($b) {
            $this->hebeAuf($b, protokollieren: false);
            $b->fill(['status' => 'ignoriert', 'hinweis' => null, 'vorschlag' => null])->save();
        });
    }

    /** Undoes what an entry created and puts it back on the review list. */
    public function zurueckZurPruefung(Bankbuchung $b): void
    {
        DB::transaction(function () use ($b) {
            $this->hebeAuf($b, protokollieren: true);
            $b->fill(['status' => 'vorgeschlagen', 'hinweis' => 'Zuordnung aufgehoben.'])->save();
        });
    }

    /**
     * A reversal cancels the original credit: donations are marked reversed (they drop off the receipt),
     * fee payments get a counter entry, so the invoice is open again and can be reminded.
     */
    public function rueckbuchung(Bankbuchung $belastung, Bankbuchung $original): void
    {
        if ($belastung->istGutschrift() || ! $original->istGutschrift()) {
            throw new RuntimeException('Eine Rückbuchung hebt eine Gutschrift auf.');
        }
        DB::transaction(function () use ($belastung, $original) {
            $datum = $belastung->valuta;
            foreach ($original->spenden()->gueltig()->get() as $spende) {
                $spende->update(['storniert_am' => $datum]);
            }
            foreach ($original->guthaben()->verfuegbar()->get() as $g) {
                $g->update(['storniert_am' => $datum]);
            }
            foreach ($original->beitragszahlungen()->where('betrag_rappen', '>', 0)->get() as $zahlung) {
                Beitragszahlung::create(['beitragsrechnung_id' => $zahlung->beitragsrechnung_id, 'bankbuchung_id' => $belastung->id, 'betrag_rappen' => -$zahlung->betrag_rappen, 'datum' => $datum, 'herkunft' => 'bank']);
                $zahlung->beitragsrechnung->aktualisiereStatus();
            }
            $original->update(['aufgehoben_durch_id' => $belastung->id]);
            $belastung->fill(['status' => 'bestaetigt', 'kontakt_id' => $original->kontakt_id, 'hinweis' => null, 'vorschlag' => null])->save();
            Protokoll::schreibe('rückgebucht', $original, ['aufgehoben_durch' => ['alt' => null, 'neu' => $belastung->protokollBezeichnung()]]);
        });
    }

    private function verbuche(Bankbuchung $b, array $aufteilung): void
    {
        $datum = $b->valuta;
        if (($aufteilung['beitrag'] ?? 0) > 0) {
            $rechnung = Beitragsrechnung::findOrFail($aufteilung['beitragsrechnung_id']);
            Beitragszahlung::create(['beitragsrechnung_id' => $rechnung->id, 'bankbuchung_id' => $b->id, 'betrag_rappen' => $aufteilung['beitrag'], 'datum' => $datum, 'herkunft' => 'bank']);
            $rechnung->aktualisiereStatus();
        }
        if (($aufteilung['spende'] ?? 0) > 0) {
            Spende::create([
                'kontakt_id' => $b->kontakt_id, 'betrag_rappen' => $aufteilung['spende'], 'datum' => $datum, 'zahlungsart' => 'bank',
                'zweck' => $aufteilung['zweck'] ?? null, 'vermerk' => $b->mitteilung ? mb_substr($b->mitteilung, 0, 255) : null,
                'herkunft' => 'bank', 'bankbuchung_id' => $b->id,
            ]);
        }
        if (($aufteilung['guthaben'] ?? 0) > 0) {
            Guthaben::create(['kontakt_id' => $b->kontakt_id, 'bankbuchung_id' => $b->id, 'betrag_rappen' => $aufteilung['guthaben'], 'datum' => $datum]);
        }
    }

    /** Removes everything an entry created (donations, fee payments, unused credit). */
    private function hebeAuf(Bankbuchung $b, bool $protokollieren): void
    {
        if (! $b->exists) {
            return;
        }
        if ($b->guthaben()->whereNotNull('verrechnet_am')->exists()) {
            throw new RuntimeException('Das Guthaben aus dieser Zahlung ist schon mit einem Beitrag verrechnet.');
        }
        foreach ($b->spenden as $spende) {
            $spende->delete();
        }
        foreach ($b->guthaben as $g) {
            $g->delete();
        }
        foreach ($b->beitragszahlungen()->with('beitragsrechnung')->get() as $zahlung) {
            $rechnung = $zahlung->beitragsrechnung;
            $zahlung->delete();
            $rechnung->aktualisiereStatus();
        }
        if ($protokollieren) {
            Protokoll::schreibe('aufgehoben', $b, []);
        }
    }

    private function merkeIban(Bankbuchung $b, Kontakt $kontakt): void
    {
        if (! $b->gegenpartei_iban || Bankverbindung::where('iban', $b->gegenpartei_iban)->exists()) {
            return;
        }
        Bankverbindung::create(['kontakt_id' => $kontakt->id, 'iban' => $b->gegenpartei_iban, 'inhaber' => $b->gegenpartei_name ? mb_substr($b->gegenpartei_name, 0, 255) : null]);
    }
}
