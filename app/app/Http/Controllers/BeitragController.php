<?php

namespace App\Http\Controllers;

use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Kasse;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Sendung;
use App\Services\Beitraege\Beitragslauf;
use App\Services\Versand\Versand;
use App\Support\Betrag;
use App\Support\PdfTeile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BeitragController extends Controller
{
    public function __construct(private Beitragslauf $lauf) {}

    public function index(Request $request): Response
    {
        $jahre = Beitragsrechnung::query()->distinct()->orderByDesc('jahr')->pluck('jahr');
        $jahr = (int) ($request->query('jahr') ?: ($jahre->first() ?? today()->year));
        $status = array_key_exists((string) $request->query('status'), Beitragsrechnung::STATUS) ? $request->query('status') : '';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 25;
        $q = $request->query('q');

        $basis = Beitragsrechnung::query()->where('jahr', $jahr);
        $rechnungen = (clone $basis)
            ->when($status, fn ($b) => $b->where('status', $status))
            ->when(filled($q), fn ($b) => $b->whereHas('kontakt', fn ($k) => $k->suche($q)))
            ->with(['kontakt', 'mitgliedschaft.typ', 'zahlungen'])
            ->join('kontakte', 'kontakte.id', '=', 'beitragsrechnungen.kontakt_id')
            ->orderByRaw("COALESCE(kontakte.nachname, kontakte.firma) {$dir}")
            ->orderBy('kontakte.vorname', $dir)
            ->select('beitragsrechnungen.*')
            ->paginate($proSeite)
            ->withQueryString()
            ->through(fn (Beitragsrechnung $r) => [
                'id' => $r->id,
                'name' => $r->kontakt->listenname(),
                'kontakt_id' => $r->kontakt_id,
                'mitgliedschaft' => $r->mitgliedschaft?->typ?->name,
                'betrag' => Betrag::formatiere($r->betrag_rappen),
                'offen' => Betrag::formatiere($r->offenRappen()),
                'status' => $r->status,
                'status_text' => Beitragsrechnung::STATUS[$r->status],
                'faellig' => $r->faellig_am->format('Y-m-d'),
                'mahnstufe' => $r->mahnstufe,
            ]);

        $alle = (clone $basis)->with('zahlungen')->get();

        return Inertia::render('beitraege/index', [
            'rechnungen' => $rechnungen,
            'filter' => ['q' => $q ?? '', 'status' => $status, 'jahr' => (string) $jahr, 'sort' => 'name', 'dir' => $dir, 'pro_seite' => $proSeite],
            'optionen' => [
                'status' => Beitragsrechnung::STATUS,
                'jahre' => $jahre->mapWithKeys(fn ($j) => [(string) $j => (string) $j])->all() ?: [(string) $jahr => (string) $jahr],
            ],
            'summen' => [
                'anzahl' => $alle->count(),
                'total' => Betrag::formatiere($alle->sum('betrag_rappen')),
                'offen' => Betrag::formatiere($alle->sum(fn ($r) => $r->offenRappen())),
                'anzahl_offen' => $alle->filter(fn ($r) => $r->offenRappen() > 0)->count(),
            ],
            'mahnbar' => $this->lauf->mahnbar()->count(),
            'gemahnt_heute' => Beitragsrechnung::offen()->whereDate('gemahnt_am', today())->count(),
            'unversendet' => Beitragsrechnung::offen()->where('jahr', $jahr)
                ->whereNotIn('id', Sendung::where('art', 'beitragsrechnung')->select('bezug_id'))->count(),
            'kannZahlteil' => Organisation::aktuelle()->kannZahlteilErstellen(),
        ]);
    }

    public function lauf(Request $request): Response
    {
        $standard = $this->standardwerte();
        $daten = [
            'jahr' => (int) ($request->query('jahr') ?: $standard['jahr']),
            'stichtag' => $request->query('stichtag') ?: $standard['stichtag'],
        ];
        $stichtag = Carbon::parse($daten['stichtag']);
        $faellige = $this->lauf->faellige($daten['jahr'], $stichtag);

        return Inertia::render('beitraege/lauf', [
            'werte' => [...$standard, ...$daten],
            'vorschau' => [
                'anzahl' => $faellige->count(),
                'total' => Betrag::formatiere($faellige->sum(fn ($m) => $m->beitragRappen())),
                'ohne_adresse' => $faellige->filter(fn ($m) => ! $m->kontakt->hatPostadresse())->count(),
                'beispiele' => $faellige->take(8)->map(fn ($m) => [
                    'name' => $m->kontakt->listenname(),
                    'typ' => $m->typ?->name,
                    'betrag' => Betrag::formatiere($m->beitragRappen()),
                ])->values(),
            ],
            'kannZahlteil' => Organisation::aktuelle()->kannZahlteilErstellen(),
        ]);
    }

    public function erstellen(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'jahr' => ['required', 'integer', 'between:2000,2100'],
            'stichtag' => ['required', 'date'],
            'rechnungsdatum' => ['required', 'date'],
            'faellig_am' => ['required', 'date', 'after_or_equal:rechnungsdatum'],
        ], ['faellig_am.after_or_equal' => 'Zahlbar bis darf nicht vor dem Rechnungsdatum liegen.'], ['faellig_am' => 'Zahlbar bis', 'stichtag' => 'Stichtag']);

        $neu = $this->lauf->erstelle((int) $d['jahr'], Carbon::parse($d['stichtag']), Carbon::parse($d['rechnungsdatum']), Carbon::parse($d['faellig_am']));
        if ($neu->isEmpty()) {
            return back()->with('fehler', 'Es gibt keine Mitgliedschaften ohne Rechnung für dieses Jahr.');
        }
        $durchGuthaben = $neu->filter(fn ($r) => $r->status === 'bezahlt')->count();

        return to_route('beitraege.index', ['jahr' => $d['jahr']])->with('status',
            "{$neu->count()} Beitragsrechnungen erstellt".($durchGuthaben ? ", {$durchGuthaben} davon mit Guthaben schon bezahlt" : '').'. Verschicke sie mit «Rechnungen versenden».');
    }

    /** All invoices of a year with an open amount, or only the given status, as one PDF. */
    public function pdf(Request $request): HttpResponse
    {
        $request->validate(['jahr' => ['required', 'integer']]);
        if (! Organisation::aktuelle()->kannZahlteilErstellen()) {
            return back()->with('fehler', 'Für Einzahlungsscheine fehlen Konto oder Adresse eures Vereins. Ergänze sie unter «Organisation».');
        }
        $rechnungen = Beitragsrechnung::offen()->where('jahr', $request->integer('jahr'))->with('kontakt')->get()->sortBy(fn ($r) => $r->kontakt->listenname());
        $teil = $request->integer('teil') ?: null;

        return $this->antwort($this->lauf->pdf(PdfTeile::teil($rechnungen, $teil), 'beitragsrechnung'), "beitragsrechnungen-{$request->integer('jahr')}".($teil ? "-teil-{$teil}" : '').'.pdf');
    }

    public function show(Beitragsrechnung $rechnung): Response
    {
        $rechnung->load(['kontakt', 'mitgliedschaft.typ', 'zahlungen']);

        return Inertia::render('beitraege/show', [
            'rechnung' => [
                'id' => $rechnung->id,
                'jahr' => $rechnung->jahr,
                'kontakt' => ['id' => $rechnung->kontakt_id, 'name' => $rechnung->kontakt->anzeigename()],
                'mitgliedschaft' => $rechnung->mitgliedschaft?->typ?->name,
                'betrag' => Betrag::formatiere($rechnung->betrag_rappen),
                'offen' => Betrag::formatiere($rechnung->offenRappen()),
                'offen_rappen' => $rechnung->offenRappen(),
                'status' => $rechnung->status,
                'status_text' => Beitragsrechnung::STATUS[$rechnung->status],
                'rechnungsdatum' => $rechnung->rechnungsdatum->format('Y-m-d'),
                'faellig' => $rechnung->faellig_am->format('Y-m-d'),
                'mahnstufe' => $rechnung->mahnstufe,
                'gemahnt_am' => $rechnung->gemahnt_am?->format('Y-m-d'),
                'zaehlt_als_spende' => $rechnung->zaehlt_als_spende,
                'zahlungen' => $rechnung->zahlungen->sortBy('datum')->values()->map(fn ($z) => [
                    'id' => $z->id,
                    'datum' => $z->datum->format('Y-m-d'),
                    'betrag' => Betrag::formatiere($z->betrag_rappen),
                    'herkunft' => ['bank' => 'Bank', 'manuell' => 'Bar', 'guthaben' => 'Guthaben'][$z->herkunft] ?? $z->herkunft,
                    'bankbuchung_id' => $z->bankbuchung_id,
                ]),
            ],
            'heute' => today()->format('Y-m-d'),
            'kassen' => Kasse::optionen(),
        ]);
    }

    public function einzelPdf(Beitragsrechnung $rechnung): HttpResponse
    {
        if (! Organisation::aktuelle()->kannZahlteilErstellen()) {
            return back()->with('fehler', 'Für Einzahlungsscheine fehlen Konto oder Adresse eures Vereins. Ergänze sie unter «Organisation».');
        }

        return $this->antwort($this->lauf->pdf(collect([$rechnung]), $rechnung->mahnstufe > 0 ? 'mahnung' : 'beitragsrechnung'), "beitrag-{$rechnung->jahr}-{$rechnung->id}.pdf");
    }

    public function mahnen(): RedirectResponse
    {
        $gemahnt = $this->lauf->mahne();
        if ($gemahnt->isEmpty()) {
            return back()->with('fehler', 'Zurzeit ist keine Rechnung zu mahnen.');
        }
        $zahl = app(Versand::class)->vormerken('mahnung', $gemahnt->load('kontakt'));

        return back()->with('status', VersandController::zusammenfassung($zahl, 'Zahlungserinnerungen'));
    }

    public function mahnungenPdf(Request $request): HttpResponse
    {
        $datum = $request->date('datum') ?? today();
        $rechnungen = Beitragsrechnung::offen()->whereDate('gemahnt_am', $datum)->with('kontakt')->get()->sortBy(fn ($r) => $r->kontakt->listenname());
        $teil = $request->integer('teil') ?: null;

        return $this->antwort($this->lauf->pdf(PdfTeile::teil($rechnungen, $teil), 'mahnung'), 'zahlungserinnerungen-'.$datum->format('Y-m-d').($teil ? "-teil-{$teil}" : '').'.pdf');
    }

    public function erlassen(Beitragsrechnung $rechnung): RedirectResponse
    {
        $rechnung->update(['status' => 'erlassen']);

        return back()->with('status', 'Beitrag erlassen. Er wird nicht mehr gemahnt.');
    }

    public function wiederOeffnen(Beitragsrechnung $rechnung): RedirectResponse
    {
        $rechnung->status = 'offen';
        $rechnung->aktualisiereStatus();

        return back()->with('status', 'Beitrag wieder offen.');
    }

    /** Cash payment, e.g. at the general assembly. Bank payments come from the statement. */
    public function barzahlung(Request $request, Beitragsrechnung $rechnung): RedirectResponse
    {
        $d = $request->validate(['betrag' => ['required', 'string', 'max:20'], 'datum' => ['required', 'date', 'before_or_equal:today']]);
        $rappen = Betrag::lies($d['betrag']);
        if ($rappen === null || $rappen <= 0 || $rappen > $rechnung->offenRappen()) {
            return back()->withErrors(['betrag' => 'Der Betrag muss grösser als 0 und höchstens CHF '.Betrag::formatiere($rechnung->offenRappen()).' sein.']);
        }
        $kasse = SpendeController::kasseAusAnfrage($request);
        DB::transaction(function () use ($rechnung, $rappen, $d, $kasse) {
            Beitragszahlung::create(['beitragsrechnung_id' => $rechnung->id, 'betrag_rappen' => $rappen, 'datum' => $d['datum'], 'herkunft' => 'manuell', 'kasse_id' => $kasse]);
            $rechnung->aktualisiereStatus();
            Protokoll::schreibe('bar bezahlt', $rechnung, ['betrag' => Betrag::formatiere($rappen)]);
        });

        return back()->with('status', 'Barzahlung verbucht.');
    }

    private function antwort(?string $pdf, string $name): HttpResponse
    {
        if ($pdf === null) {
            return back()->with('fehler', 'Es gibt keine offenen Beträge für dieses PDF.');
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'"']);
    }

    /** In December the run is usually prepared for the coming year. */
    private function standardwerte(): array
    {
        $heute = today();
        $jahr = $heute->month === 12 ? $heute->year + 1 : $heute->year;

        return [
            'jahr' => $jahr,
            'stichtag' => Carbon::create($jahr, 1, 1)->max($heute)->format('Y-m-d'),
            'rechnungsdatum' => $heute->format('Y-m-d'),
            'faellig_am' => $heute->copy()->addDays(30)->format('Y-m-d'),
        ];
    }
}
