<?php

namespace App\Services\Bescheinigungen;

use App\Models\Bankbuchung;
use App\Models\Beitragszahlung;
use App\Models\Bescheinigung;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Spende;
use App\Models\Vorlage;
use App\Services\Dokument;
use App\Services\PdfSignatur;
use App\Support\Betrag;
use App\Support\StandardVorlagen;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Yearly donation receipts: what each contact gave in a year (donations by date, plus membership
 * fees that count as donations, by payment date), a preview with things to check, issuing,
 * and corrected versions when a donation changes afterwards.
 */
class Bescheinigungslauf
{
    public const STANDARD_HINWEIS = 'Für die Zuwendungen wurden keine Gegenleistungen erbracht. Der Verein ist wegen Gemeinnützigkeit von den Steuern befreit; Zuwendungen können im Rahmen der gesetzlichen Bestimmungen vom steuerbaren Einkommen abgezogen werden.';

    public function __construct(private Dokument $dokument, private PdfSignatur $signatur) {}

    /**
     * Donations of one year, per contact.
     *
     * @return Collection<int, array{positionen: list<array{datum: string, betrag_rappen: int, art: string, zweck: ?string}>, betrag_rappen: int}>
     */
    public function zuwendungen(int $jahr, ?array $kontaktIds = null): Collection
    {
        $spenden = Spende::gueltig()->whereYear('datum', $jahr)
            ->when($kontaktIds !== null, fn ($q) => $q->whereIn('kontakt_id', $kontaktIds))
            ->orderBy('datum')->orderBy('id')->get()
            ->map(fn (Spende $s) => ['kontakt_id' => $s->kontakt_id, 'datum' => $s->datum->format('Y-m-d'), 'betrag_rappen' => $s->betrag_rappen, 'art' => 'Spende', 'zweck' => $s->zweck]);

        // A prepayment is not a donation when it arrives; a patron fee paid from it counts when it is settled.
        $beitraege = Beitragszahlung::query()->whereYear('datum', $jahr)->whereNull('storniert_am')
            ->whereHas('beitragsrechnung', fn ($r) => $r->where('zaehlt_als_spende', true)->when($kontaktIds !== null, fn ($q) => $q->whereIn('kontakt_id', $kontaktIds)))
            ->with('beitragsrechnung:id,kontakt_id,jahr')->orderBy('datum')->orderBy('id')->get()
            ->map(fn (Beitragszahlung $z) => ['kontakt_id' => $z->beitragsrechnung->kontakt_id, 'datum' => $z->datum->format('Y-m-d'), 'betrag_rappen' => $z->betrag_rappen, 'art' => 'Gönnerbeitrag', 'zweck' => 'Beitrag '.$z->beitragsrechnung->jahr]);

        return $spenden->concat($beitraege)->groupBy('kontakt_id')
            ->map(function (Collection $liste) {
                $positionen = $liste->sortBy('datum')->values()->map(fn ($p) => collect($p)->except('kontakt_id')->all())->all();

                return ['positionen' => $positionen, 'betrag_rappen' => (int) array_sum(array_column($positionen, 'betrag_rappen'))];
            })
            ->filter(fn ($z) => $z['betrag_rappen'] > 0);
    }

    /**
     * Everything the treasurer should see before issuing: per contact what would happen, and open issues.
     *
     * @return array{zeilen: Collection, offene_pruefungen: int, total_rappen: int}
     */
    public function vorschau(int $jahr, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $zuwendungen = $this->zuwendungen($jahr);
        $gueltige = Bescheinigung::aktuell()->where('jahr', $jahr)->get()->keyBy('kontakt_id');
        $kontakte = Kontakt::whereIn('id', $zuwendungen->keys()->merge($gueltige->keys())->unique())->get()->keyBy('id');

        $zeilen = $kontakte->map(function (Kontakt $k) use ($zuwendungen, $gueltige, $o) {
            $z = $zuwendungen->get($k->id);
            $b = $gueltige->get($k->id);
            $betrag = $z['betrag_rappen'] ?? 0;
            $offen = $b === null || $b->widerrufen_am !== null;
            $status = match (true) {
                $offen && $betrag < max(1, $o->bescheinigung_minimum_rappen) => $b ? 'widerrufen' : 'unter_minimum',
                $offen => 'neu',
                $betrag === 0 => 'ohne_zuwendung',
                $b->positionen !== $z['positionen'] => 'geaendert',
                default => 'ausgestellt',
            };
            $hinweise = [];
            if (! $k->hatPostadresse() && ! $k->istPerMailErreichbar()) {
                $hinweise[] = 'Weder Postadresse noch E-Mail';
            } elseif (! $k->hatPostadresse()) {
                $hinweise[] = 'Ohne Postadresse, nur per E-Mail';
            }
            if ($k->istOrganisation()) {
                $hinweise[] = 'Organisation als Spenderin';
            }

            return [
                'kontakt' => $k,
                'betrag_rappen' => $betrag,
                'anzahl' => count($z['positionen'] ?? []),
                'status' => $status,
                'bescheinigung' => $b?->widerrufen_am ? null : $b,
                'widerrufen' => $b?->widerrufen_am ? $b : null,
                'hinweise' => $hinweise,
            ];
        })->sortBy(fn ($z) => $z['kontakt']->listenname())->values();

        return [
            'zeilen' => $zeilen,
            // Unassigned incoming payments of that year may still be donations.
            'offene_pruefungen' => Bankbuchung::pruefliste()->whereYear('valuta', $jahr)->count(),
            'total_rappen' => (int) $zeilen->whereIn('status', ['neu', 'ausgestellt', 'geaendert'])->sum('betrag_rappen'),
        ];
    }

    /** Issues receipts for all contacts that have none yet for the year and reach the minimum. */
    public function erstelle(int $jahr, ?Organisation $o = null): Collection
    {
        $o ??= Organisation::aktuelle();
        $neu = $this->vorschau($jahr, $o)['zeilen']->where('status', 'neu');

        return DB::transaction(fn () => $neu->map(function ($z) use ($jahr) {
            $werte = $this->zuwendungen($jahr, [$z['kontakt']->id])->first();
            // After a revocation the person keeps the number; the new receipt is its next version.
            $alt = $z['widerrufen'];
            if (! $alt) {
                return $this->stelleAus($z['kontakt'], $jahr, $werte, 1);
            }
            $neu = $this->stelleAus($z['kontakt'], $jahr, $werte, $alt->version + 1, $alt->nummer);
            $alt->update(['ersetzt_durch_id' => $neu->id]);

            return $neu;
        })->values());
    }

    /** Marks every valid receipt of the year whose donations were all reversed as revoked. */
    public function widerrufe(int $jahr): Collection
    {
        $betroffen = $this->vorschau($jahr)['zeilen']->where('status', 'ohne_zuwendung');

        return DB::transaction(fn () => $betroffen->map(function ($z) {
            $z['bescheinigung']->update(['widerrufen_am' => now()]);
            Protokoll::schreibe('widerrufen', $z['bescheinigung'], []);

            return $z['bescheinigung'];
        })->values());
    }

    /** Replaces a receipt with a new version listing the current donations; null if nothing is left to certify. */
    public function korrigiere(Bescheinigung $alt): ?Bescheinigung
    {
        return DB::transaction(function () use ($alt) {
            $z = $this->zuwendungen($alt->jahr, [$alt->kontakt_id])->first();
            if (! $z) {
                return null;
            }
            $neu = $this->stelleAus($alt->kontakt, $alt->jahr, $z, $alt->version + 1, $alt->nummer);
            $alt->update(['ersetzt_durch_id' => $neu->id]);

            return $neu;
        });
    }

    private function stelleAus(Kontakt $k, int $jahr, array $z, int $version, ?string $nummer = null): Bescheinigung
    {
        if ($nummer === null) {
            $laufend = Bescheinigung::where('jahr', $jahr)->where('version', 1)->lockForUpdate()->count() + 1;
            $nummer = sprintf('%d-%04d', $jahr, $laufend);
        }
        $b = Bescheinigung::create([
            'kontakt_id' => $k->id,
            'jahr' => $jahr,
            'nummer' => $nummer,
            'version' => $version,
            'betrag_rappen' => $z['betrag_rappen'],
            'positionen' => $z['positionen'],
            'ausgestellt_am' => today(),
        ]);
        $b->setRelation('kontakt', $k);

        return $b;
    }

    public function brief(Bescheinigung $b, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $k = $b->kontakt;
        $sprache = StandardVorlagen::sprache($k->sprache);
        $werte = [
            ...StandardVorlagen::organisationWerte($o),
            ...StandardVorlagen::kontaktWerte($k),
            'betrag' => Betrag::formatiere($b->betrag_rappen),
            'jahr' => $b->jahr,
        ];
        $vorlage = Vorlage::fuer('spendenbescheinigung', $sprache, $k->anredeformFuer($o));
        $absaetze = Vorlage::absaetze(Vorlage::fuelle($vorlage->text, $werte));
        // The list goes where the text has {zuwendungen}, otherwise after the text.
        $stelle = array_search('{zuwendungen}', $absaetze, true);
        if ($stelle !== false) {
            array_splice($absaetze, $stelle, 1);
        }

        return [
            'empfaenger' => $k->hatPostadresse() ? $k->adresszeilen($o->land) : [$k->anzeigename()],
            'betreff' => Vorlage::fuelle($vorlage->betreff, $werte),
            'art' => 'spendenbescheinigung',
            'absaetze' => $absaetze,
            'mail_zusatz' => Vorlage::fuelle($vorlage->mailZusatz(), $werte),
            'zusatz_nach' => $stelle === false ? null : $stelle,
            'zusatz' => view('pdf.bescheinigung', ['b' => $b, 'organisation' => $o, 'sprache' => $sprache, 'hinweis' => filled($o->bescheinigung_hinweis) ? $o->bescheinigung_hinweis : __('brief.hinweis', [], $sprache)])->render(),
            'sprache' => $sprache,
        ];
    }

    public function pdf(Collection $bescheinigungen, ?Organisation $o = null): string
    {
        $o ??= Organisation::aktuelle();
        $liste = new \Illuminate\Database\Eloquent\Collection($bescheinigungen->all());
        $liste->loadMissing('kontakt');

        $briefe = $liste->map(fn (Bescheinigung $b) => $this->brief($b, $o))->all();
        $pdf = $this->dokument->briefe($o, $briefe);

        // A single receipt goes out as a file and is signed; a whole run is for printing only.
        return count($briefe) === 1 ? $this->signatur->signiere($pdf, $o, $briefe[0]['betreff']) : $pdf;
    }
}
