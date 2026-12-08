<?php

namespace App\Services\Beitraege;

use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Guthaben;
use App\Models\Mitgliedschaft;
use App\Models\Organisation;
use App\Models\Vorlage;
use App\Services\Dokument;
use App\Services\QrRechnung;
use App\Support\Betrag;
use App\Support\Referenz;
use App\Support\StandardVorlagen;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Yearly membership invoices: who gets one, creating them, settling prepayments and
 * printing invoices and reminders with a QR payment part.
 */
class Beitragslauf
{
    // A reminder is due when the invoice is overdue and the last reminder is at least this old.
    public const MAHNABSTAND_TAGE = 30;

    public function __construct(private Dokument $dokument, private QrRechnung $qr) {}

    /**
     * Memberships active on the reference day, with a fee and without an invoice for the year.
     *
     * @return Collection<int, Mitgliedschaft>
     */
    public function faellige(int $jahr, CarbonInterface $stichtag): Collection
    {
        return Mitgliedschaft::query()
            ->aktivAm($stichtag)
            ->whereDoesntHave('beitragsrechnungen', fn ($q) => $q->where('jahr', $jahr))
            ->with(['kontakt', 'typ'])
            ->get()
            ->filter(fn (Mitgliedschaft $m) => $m->kontakt && $m->beitragRappen() > 0)
            ->sortBy(fn (Mitgliedschaft $m) => $m->kontakt->listenname())
            ->values();
    }

    /** @return Collection<int, Beitragsrechnung> */
    public function erstelle(int $jahr, CarbonInterface $stichtag, CarbonInterface $rechnungsdatum, CarbonInterface $faellig): Collection
    {
        return DB::transaction(fn () => $this->faellige($jahr, $stichtag)->map(function (Mitgliedschaft $m) use ($jahr, $rechnungsdatum, $faellig) {
            $rechnung = Beitragsrechnung::create([
                'kontakt_id' => $m->kontakt_id,
                'mitgliedschaft_id' => $m->id,
                'jahr' => $jahr,
                'betrag_rappen' => $m->beitragRappen(),
                'rechnungsdatum' => $rechnungsdatum,
                'faellig_am' => $faellig,
                'status' => 'offen',
                'zaehlt_als_spende' => (bool) $m->typ?->zaehlt_als_spende,
            ]);
            $this->verrechneGuthaben($rechnung);

            return $rechnung;
        }));
    }

    /** Settles available prepayments, oldest first; a larger prepayment keeps its remainder. */
    public function verrechneGuthaben(Beitragsrechnung $rechnung): void
    {
        foreach (Guthaben::verfuegbar()->where('kontakt_id', $rechnung->kontakt_id)->orderBy('datum')->orderBy('id')->get() as $guthaben) {
            $offen = $rechnung->offenRappen();
            if ($offen <= 0) {
                break;
            }
            $teil = min($offen, $guthaben->betrag_rappen);
            if ($teil < $guthaben->betrag_rappen) {
                Guthaben::create([
                    'kontakt_id' => $guthaben->kontakt_id,
                    'bankbuchung_id' => $guthaben->bankbuchung_id,
                    'betrag_rappen' => $guthaben->betrag_rappen - $teil,
                    'datum' => $guthaben->datum,
                ]);
                $guthaben->betrag_rappen = $teil;
            }
            $guthaben->fill(['verrechnet_mit_id' => $rechnung->id, 'verrechnet_am' => today()])->save();
            Beitragszahlung::create([
                'beitragsrechnung_id' => $rechnung->id,
                'guthaben_id' => $guthaben->id,
                'betrag_rappen' => $teil,
                'datum' => today(),
                'herkunft' => 'guthaben',
            ]);
            $rechnung->aktualisiereStatus();
        }
    }

    /** @return Builder<Beitragsrechnung> */
    public function mahnbar()
    {
        $grenze = today()->subDays(self::MAHNABSTAND_TAGE);

        return Beitragsrechnung::offen()
            ->whereDate('faellig_am', '<', today())
            ->where(fn ($q) => $q->whereNull('gemahnt_am')->orWhereDate('gemahnt_am', '<=', $grenze));
    }

    /** Raises the reminder level of all due invoices and returns them. */
    public function mahne(): Collection
    {
        return DB::transaction(fn () => $this->mahnbar()->get()->each(fn (Beitragsrechnung $r) => $r->update([
            'mahnstufe' => $r->mahnstufe + 1,
            'gemahnt_am' => today(),
        ])));
    }

    /** Letter data for one invoice or reminder, ready for the document service. */
    public function brief(Beitragsrechnung $r, string $art, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $k = $r->kontakt;
        $sprache = StandardVorlagen::sprache($k->sprache);
        $offen = $r->offenRappen();
        $ziel = $art === 'mahnung' ? Carbon::parse($r->gemahnt_am ?? today())->addDays(self::MAHNABSTAND_TAGE) : $r->faellig_am;
        $werte = [
            ...StandardVorlagen::organisationWerte($o),
            ...StandardVorlagen::kontaktWerte($k),
            'betrag' => Betrag::formatiere($offen),
            'jahr' => (string) $r->jahr,
            'faellig' => $ziel->format('d.m.Y'),
            'mitgliedschaft' => $r->mitgliedschaft?->typ?->name ?? 'Mitglied',
            'stufe' => (string) max(1, $r->mahnstufe),
        ];
        $form = $k->anredeformFuer($o);
        $vorlage = Vorlage::fuer($art, $sprache, $form);
        // From the second reminder on its own text; an organisation that only adapted the first keeps its wording.
        $briefart = $art;
        if ($art === 'mahnung' && $r->mahnstufe >= 2) {
            $zweite = Vorlage::fuer('mahnung_2', $sprache, $form);
            if ($zweite->exists || ! $vorlage->exists) {
                $vorlage = $zweite;
            }
            $briefart = 'mahnung_2';
        }

        return [
            'empfaenger' => $k->hatPostadresse() ? $k->adresszeilen($o->land) : [$k->anzeigename()],
            'betreff' => Vorlage::fuelle($vorlage->betreff, $werte),
            'art' => $briefart,
            'absaetze' => Vorlage::absaetze(Vorlage::fuelle($vorlage->text, $werte)),
            'mail_zusatz' => Vorlage::fuelle($vorlage->mailZusatz(), $werte),
            'datum' => ($art === 'mahnung' ? ($r->gemahnt_am ?? today()) : $r->rechnungsdatum)->format('d.m.Y'),
            'zahlteil' => $offen > 0 ? $this->qr->erstelle($o, $k, $offen, Referenz::ZWECK_BEITRAG, $r->id, "Beitrag {$r->jahr}") : null,
            'sprache' => $sprache,
        ];
    }

    /**
     * One PDF with a letter per invoice. Invoices without an open amount are skipped.
     *
     * @param  Collection<int, Beitragsrechnung>  $rechnungen
     */
    public function pdf(Collection $rechnungen, string $art): ?string
    {
        $o = Organisation::aktuelle();
        $rechnungen = (new \Illuminate\Database\Eloquent\Collection($rechnungen->all()))->loadMissing(['kontakt', 'mitgliedschaft.typ', 'zahlungen']);
        $briefe = $rechnungen->filter(fn (Beitragsrechnung $r) => $r->offenRappen() > 0)->map(fn (Beitragsrechnung $r) => $this->brief($r, $art, $o))->values()->all();

        return $briefe ? $this->dokument->briefe($o, $briefe) : null;
    }
}
