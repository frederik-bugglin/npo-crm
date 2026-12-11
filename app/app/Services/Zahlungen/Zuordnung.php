<?php

namespace App\Services\Zahlungen;

use App\Models\Bankbuchung;
use App\Models\Bankverbindung;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Eingangsrechnung;
use App\Models\Guthaben;
use App\Models\Kontakt;
use App\Models\Kontoimport;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Spende;
use App\Models\Zahlungslauf;
use App\Services\Kreditoren\Zahlungsdatei;
use App\Support\Betrag;
use App\Support\Iban;
use App\Support\Referenz;
use Illuminate\Support\Collection;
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
            $allgemein = Kostenstelle::allgemein()?->id;

            foreach ($daten['buchungen'] as $zeile) {
                if ($bekannt->has($zeile['bankreferenz'])) {
                    $import->anzahl_bekannt++;

                    continue;
                }
                $bekannt[$zeile['bankreferenz']] = true;
                $buchung = new Bankbuchung([
                    ...$zeile, 'kontoimport_id' => $import->id, 'status' => 'vorgeschlagen',
                    'kostenstelle_id' => $zeile['richtung'] === 'gutschrift' ? $allgemein : null,
                ]);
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
        if ($b->waehrung !== Betrag::waehrung()) {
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
        $rechnung = $vorschlag ? $this->aeltesteOffene($vorschlag) : null;
        // An open fee comes first, so that it does not end up on a donation receipt.
        $beitrag = $rechnung ? min($b->betrag_rappen, $rechnung->offenRappen()) : 0;
        $this->pruefen($b, $vorschlag, $vorschlag ? 'Vorschlag über den Namen.' : 'Kein eindeutiger Kontakt.', array_filter([
            'beitrag' => $beitrag, 'beitragsrechnung_id' => $beitrag ? $rechnung->id : null, 'spende' => $b->betrag_rappen - $beitrag,
        ]));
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
        if (! $b->ist_rueckbuchung && ($rechnung = $this->bezahlteRechnung($b))) {
            $b->fill(['status' => 'belastung', 'hinweis' => "Bezahlt: Rechnung von {$rechnung->lieferant}"])->save();
            $rechnung->update(['status' => 'bezahlt', 'bankbuchung_id' => $b->id, 'bezahlt_am' => $b->valuta ?? $b->buchungsdatum]);

            return;
        }
        if (! $b->ist_rueckbuchung && ([$lauf, $rechnungen] = $this->bezahlterLauf($b))) {
            $b->fill(['status' => 'belastung', 'hinweis' => "Bezahlt: Zahlungsdatei vom {$lauf->created_at->format('d.m.Y')} ({$rechnungen->count()} Rechnungen)"])->save();
            // One by one, so each invoice fires its events and gets booked.
            foreach ($rechnungen as $r) {
                $r->update(['status' => 'bezahlt', 'bankbuchung_id' => $b->id, 'bezahlt_am' => $b->valuta ?? $b->buchungsdatum]);
            }

            return;
        }
        $kontakt = $b->gegenpartei_iban ? Bankverbindung::where('iban', $b->gegenpartei_iban)->first()?->kontakt : null;
        if ($b->ist_rueckbuchung || $kontakt) {
            $this->pruefen($b, $kontakt, $b->ist_rueckbuchung ? 'Rückbuchung: ursprüngliche Gutschrift wählen.' : 'Zahlung an einen Kontakt, z.B. Rückerstattung.');

            return;
        }
        $b->status = 'belastung';
        $b->save();
    }

    /**
     * The invoice a debit pays: first by our own transaction id from the payment file, then by the same amount
     * (in the organisation's currency, or for a foreign-currency invoice the amount the bank sent) together with
     * the same reference or IBAN, or as the only invoice paid by hand; only if exactly one fits.
     */
    private function bezahlteRechnung(Bankbuchung $b): ?Eingangsrechnung
    {
        if (($b->waehrung ?? Betrag::waehrung()) !== Betrag::waehrung()) {
            return null;
        }
        // Submitted expenses are not checked yet and have no category: paying them here would book no expense.
        $basis = fn () => Eingangsrechnung::whereIn('status', array_diff(Eingangsrechnung::UNBEZAHLT, ['eingereicht']))
            ->whereNotNull('konto_id')
            ->whereNull('bankbuchung_id');

        if ($b->end_to_end_id && preg_match('/-R(\d+)$/', $b->end_to_end_id, $m)) {
            $r = $basis()->whereKey((int) $m[1])->whereNotNull('zahlungslauf_id')->with('zahlungslauf')->first();
            if ($r && Zahlungsdatei::endToEndId((string) $r->zahlungslauf?->msg_id, $r) === $b->end_to_end_id) {
                return $r;
            }
        }

        $kandidaten = [$basis()->where(fn ($q) => $q->whereNull('waehrung')->orWhere('waehrung', Betrag::waehrung()))->where('betrag_rappen', $b->betrag_rappen)];
        if ($b->instd_waehrung && $b->instd_waehrung !== Betrag::waehrung() && $b->instd_betrag_rappen) {
            $kandidaten[] = $basis()->where('waehrung', $b->instd_waehrung)->where('fremdbetrag_rappen', $b->instd_betrag_rappen);
        }
        foreach ($kandidaten as $offen) {
            foreach ([['referenz', $b->referenz], ['iban', $b->gegenpartei_iban]] as [$feld, $wert]) {
                if (! $wert) {
                    continue;
                }
                $treffer = (clone $offen)->where($feld, $feld === 'iban' ? Iban::normalisiere($wert) : $wert)->limit(2)->get();
                if ($treffer->count() === 1) {
                    return $treffer->first();
                }
            }
            // Paid by card or in the e-banking by hand: such debits often carry neither reference nor IBAN.
            $treffer = (clone $offen)->where('status', 'in_zahlung')->whereNull('zahlungslauf_id')->limit(2)->get();
            if ($treffer->count() === 1) {
                return $treffer->first();
            }
        }

        return null;
    }

    /**
     * Banks often debit the domestic payments of a file as one batch: a run whose open domestic invoices in the
     * organisation's currency add up to the amount, if exactly one fits. Foreign-currency payments are debited one by one.
     *
     * @return array{0: Zahlungslauf, 1: Collection<int, Eingangsrechnung>}|null
     */
    private function bezahlterLauf(Bankbuchung $b): ?array
    {
        if (($b->waehrung ?? Betrag::waehrung()) !== Betrag::waehrung()) {
            return null;
        }
        $treffer = Zahlungslauf::where('anzahl', '>', 1)->latest()->limit(5)->get()
            ->map(fn (Zahlungslauf $l) => [$l, $l->rechnungen()->get()
                ->filter(fn (Eingangsrechnung $r) => ! $r->istFremdwaehrung() && Zahlungsdatei::art($r) === 'inland')->values()])
            ->filter(fn (array $x) => $x[1]->count() > 1
                && $x[1]->sum('betrag_rappen') === $b->betrag_rappen
                && $x[1]->every(fn (Eingangsrechnung $r) => $r->status === 'in_zahlung' && $r->bankbuchung_id === null));

        return $treffer->count() === 1 ? $treffer->first() : null;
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
     * @param  array{beitrag?: int, beitragsrechnung_id?: int, spende?: int, guthaben?: int, zweck?: string, kostenstelle_id?: ?int}  $aufteilung
     */
    public function bestaetige(Bankbuchung $b, Kontakt $kontakt, array $aufteilung): void
    {
        $summe = ($aufteilung['beitrag'] ?? 0) + ($aufteilung['spende'] ?? 0) + ($aufteilung['guthaben'] ?? 0);
        if ($summe !== $b->betrag_rappen) {
            throw new RuntimeException('Die Aufteilung ergibt nicht den Betrag der Buchung.');
        }
        DB::transaction(function () use ($b, $kontakt, $aufteilung) {
            $b = $this->offenGesperrt($b);
            if ($b->waehrung !== Betrag::waehrung()) {
                throw new RuntimeException("Die Buchung ist in {$b->waehrung}. Leg sie ohne Zuordnung ab und erfasse den gutgeschriebenen Betrag in ".Betrag::waehrung().' von Hand beim Kontakt.');
            }
            $dank = $this->hebeAuf($b, protokollieren: false) ?? ($b->vorschlag['dank'] ?? null);
            $b->fill(['status' => 'bestaetigt', 'kontakt_id' => $kontakt->id, 'hinweis' => null, 'vorschlag' => null]);
            if (array_key_exists('kostenstelle_id', $aufteilung)) {
                $b->kostenstelle_id = $aufteilung['kostenstelle_id'];
            }
            $b->save();
            $this->verbuche($b, $aufteilung);
            // A payment that was already thanked must not be thanked a second time after re-booking.
            if ($dank) {
                $b->spenden()->update($dank);
            }
            $this->merkeIban($b, $kontakt);
            Protokoll::schreibe('zugeordnet', $b, ['kontakt' => ['alt' => null, 'neu' => $kontakt->anzeigename()]]);
        });
    }

    public function ignoriere(Bankbuchung $b): void
    {
        DB::transaction(function () use ($b) {
            $b = $this->offenGesperrt($b);
            $this->hebeAuf($b, protokollieren: false);
            $b->fill(['status' => 'ignoriert', 'hinweis' => null, 'vorschlag' => null])->save();
        });
    }

    /** Undoes what an entry created and puts it back on the review list. */
    public function zurueckZurPruefung(Bankbuchung $b): void
    {
        DB::transaction(function () use ($b) {
            $dank = $this->hebeAuf($b, protokollieren: true);
            $b->fill(['status' => 'vorgeschlagen', 'hinweis' => 'Zuordnung aufgehoben.', 'vorschlag' => [...($b->vorschlag ?? []), 'dank' => $dank]])->save();
        });
    }

    /**
     * A reversal cancels the original credit: donations and fee payments are marked reversed, so they drop off
     * the receipt of their own year and the invoice is open again. Credit already settled against a fee
     * takes that fee payment with it.
     */
    public function rueckbuchung(Bankbuchung $belastung, Bankbuchung $original): void
    {
        if ($belastung->istGutschrift() || ! $original->istGutschrift()) {
            throw new RuntimeException('Eine Rückbuchung hebt eine Gutschrift auf.');
        }
        DB::transaction(function () use ($belastung, $original) {
            $belastung = $this->offenGesperrt($belastung);
            $original = Bankbuchung::lockForUpdate()->findOrFail($original->id);
            if ($original->aufgehoben_durch_id || ! in_array($original->status, ['automatisch', 'bestaetigt'], true)) {
                throw new RuntimeException('Diese Gutschrift ist nicht verbucht oder schon zurückgebucht.');
            }
            if ($belastung->betrag_rappen !== $original->betrag_rappen) {
                throw new RuntimeException('Die Beträge stimmen nicht überein. Eine Rückbuchung hebt eine Gutschrift ganz auf.');
            }
            $datum = $belastung->valuta;
            foreach ($original->spenden()->gueltig()->get() as $spende) {
                $spende->update(['storniert_am' => $datum]);
            }
            $rechnungen = collect();
            foreach ($original->guthaben()->whereNull('storniert_am')->get() as $g) {
                if ($g->verrechnet_am) {
                    foreach (Beitragszahlung::where('guthaben_id', $g->id)->whereNull('storniert_am')->get() as $zahlung) {
                        $zahlung->update(['storniert_am' => $datum]);
                        $rechnungen->push($zahlung->beitragsrechnung);
                    }
                }
                $g->update(['storniert_am' => $datum]);
            }
            foreach ($original->beitragszahlungen()->whereNull('storniert_am')->get() as $zahlung) {
                $zahlung->update(['storniert_am' => $datum]);
                $rechnungen->push($zahlung->beitragsrechnung);
            }
            $rechnungen->unique('id')->each(fn ($r) => $r->aktualisiereStatus());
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
            $zweck = $aufteilung['zweck'] ?? null;
            Spende::create([
                'kontakt_id' => $b->kontakt_id, 'betrag_rappen' => $aufteilung['spende'], 'datum' => $datum, 'zahlungsart' => 'bank',
                // A purpose that names a cost centre keeps deciding, as for donations entered by hand.
                'kostenstelle_id' => Kostenstelle::ausZweck($zweck, $datum) ? null : $b->kostenstelle_id,
                'zweck' => $zweck, 'vermerk' => $b->mitteilung ? mb_substr($b->mitteilung, 0, 255) : null,
                'herkunft' => 'bank', 'bankbuchung_id' => $b->id,
            ]);
        }
        if (($aufteilung['guthaben'] ?? 0) > 0) {
            Guthaben::create(['kontakt_id' => $b->kontakt_id, 'bankbuchung_id' => $b->id, 'betrag_rappen' => $aufteilung['guthaben'], 'datum' => $datum]);
        }
    }

    /** The entry, locked and re-read; only entries still on the review list may be decided. */
    private function offenGesperrt(Bankbuchung $b): Bankbuchung
    {
        $frisch = Bankbuchung::lockForUpdate()->findOrFail($b->id);
        if ($frisch->status !== 'vorgeschlagen' || $frisch->aufgehoben_durch_id) {
            throw new RuntimeException('Diese Buchung ist schon erledigt. Lade die Seite neu.');
        }

        return $frisch;
    }

    /**
     * Removes everything an entry created (donations, fee payments, unused credit).
     *
     * @return array{dank_status: string, verdankung_id: ?int}|null thank-you state of donations that were already thanked
     */
    private function hebeAuf(Bankbuchung $b, bool $protokollieren): ?array
    {
        if (! $b->exists) {
            return null;
        }
        $bedankt = $b->spenden()->where('dank_status', '!=', 'vorgeschlagen')->first();
        $dank = $bedankt ? ['dank_status' => $bedankt->dank_status, 'verdankung_id' => $bedankt->verdankung_id] : null;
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

        return $dank;
    }

    private function merkeIban(Bankbuchung $b, Kontakt $kontakt): void
    {
        if (! $b->gegenpartei_iban || Bankverbindung::where('iban', $b->gegenpartei_iban)->exists()) {
            return;
        }
        Bankverbindung::create(['kontakt_id' => $kontakt->id, 'iban' => $b->gegenpartei_iban, 'inhaber' => $b->gegenpartei_name ? mb_substr($b->gegenpartei_name, 0, 255) : null]);
    }
}
