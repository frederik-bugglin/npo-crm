<?php

namespace App\Http\Controllers;

use App\Models\Beleg;
use App\Models\Buchungszeile;
use App\Models\Geschaeftsjahr;
use App\Models\Kasse;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\BuchungAbgelehnt;
use App\Services\Buchhaltung\Journal;
use App\Support\Betrag;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Cash book: several cash boxes, each with its running balance, entries with receipts and transfers to and from the bank. */
class KasseController extends Controller
{
    public const ARTEN = ['einnahme' => 'Einnahme', 'ausgabe' => 'Ausgabe', 'einzahlung' => 'Auf die Bank einzahlen', 'bezug' => 'Von der Bank beziehen'];

    public function __construct(private Journal $journal, private Buchhaltung $buchhaltung) {}

    public function index(): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        Kasse::haupt();
        $jahr = $this->buchhaltung->jahrFuer(today()) ?? Geschaeftsjahr::orderByDesc('beginn')->first();

        return Inertia::render('buchhaltung/kassen', [
            'kassen' => Kasse::with('konto')->orderByDesc('aktiv')->orderBy('id')->get()->map(fn (Kasse $k) => [
                'id' => $k->id,
                'name' => $k->name,
                'konto' => "{$k->konto->nummer} {$k->konto->name}",
                'verantwortlich' => $k->verantwortlich,
                'aktiv' => $k->aktiv,
                'bestand' => Betrag::formatiere($this->journal->saldo($k->konto, $jahr, today())),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $d = $this->stammdaten($request);
        $k = Kasse::eroeffne($d['name'], $d['verantwortlich'] ?? null);

        return to_route('buchhaltung.kasse', $k)->with('status', "Kasse {$k->name} eröffnet, mit eigenem Konto {$k->konto->nummer}.");
    }

    public function update(Request $request, Kasse $kasse): RedirectResponse
    {
        $d = $this->stammdaten($request, $kasse->id);
        $kasse->update(['name' => $d['name'], 'verantwortlich' => $d['verantwortlich'] ?? null]);

        return back()->with('status', 'Kasse gespeichert.');
    }

    public function show(Request $request, Kasse $kasse): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $jahr = ($request->query('jahr') ? Geschaeftsjahr::find($request->query('jahr')) : null)
            ?? $this->buchhaltung->jahrFuer(today()) ?? Geschaeftsjahr::orderByDesc('beginn')->firstOrFail();
        $konto = $kasse->konto;
        $bestand = (int) $jahr->eroeffnungssalden()->where('konto_id', $konto->id)->value('saldo_rappen');
        $eroeffnung = $bestand;

        $zeilen = Buchungszeile::where('konto_id', $konto->id)
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->where('buchungen.geschaeftsjahr_id', $jahr->id)
            ->orderBy('buchungen.datum')->orderBy('buchungen.nummer')
            ->get(['buchungszeilen.*', 'buchungen.datum', 'buchungen.nummer', 'buchungen.text']);
        $gegen = Buchungszeile::whereIn('buchung_id', $zeilen->pluck('buchung_id'))->where('konto_id', '!=', $konto->id)->with('konto')->get()->groupBy('buchung_id');
        $belege = Beleg::whereIn('buchung_id', $zeilen->pluck('buchung_id'))->selectRaw('buchung_id, COUNT(*) AS n')->groupBy('buchung_id')->pluck('n', 'buchung_id');

        $bewegungen = $zeilen->map(function ($z) use (&$bestand, $gegen, $belege) {
            $bestand += $z->soll_rappen - $z->haben_rappen;

            return [
                'buchung_id' => $z->buchung_id,
                'nummer' => $z->nummer,
                'datum' => CarbonImmutable::parse($z->datum)->format('Y-m-d'),
                'text' => $z->text,
                'gegenkonto' => $gegen->get($z->buchung_id)?->map(fn ($g) => "{$g->konto->nummer} {$g->konto->name}")->unique()->join(', '),
                'ein' => $z->soll_rappen ? Betrag::formatiere($z->soll_rappen) : '',
                'aus' => $z->haben_rappen ? Betrag::formatiere($z->haben_rappen) : '',
                'bestand' => Betrag::formatiere($bestand),
                'belege' => (int) ($belege[$z->buchung_id] ?? 0),
            ];
        });

        $konten = Konto::where('aktiv', true)->orderBy('nummer')->get();
        $liste = fn (string $art) => $konten->where('art', $art)->mapWithKeys(fn (Konto $k) => [(string) $k->id => "{$k->nummer} {$k->name}"])->all();

        return Inertia::render('buchhaltung/kasse', [
            'kasse' => ['id' => $kasse->id, 'name' => $kasse->name, 'verantwortlich' => $kasse->verantwortlich, 'konto' => "{$konto->nummer} {$konto->name}", 'konto_id' => $konto->id],
            'jahr' => (string) $jahr->id,
            'jahre' => Geschaeftsjahr::orderByDesc('beginn')->get()->mapWithKeys(fn ($j) => [(string) $j->id => $j->bezeichnung()]),
            'offen' => ! $jahr->istAbgeschlossen(),
            'eroeffnung' => Betrag::formatiere($eroeffnung),
            'bestand' => Betrag::formatiere($bestand),
            'bewegungen' => $bewegungen->reverse()->values(),
            'arten' => self::ARTEN,
            'ertrag' => $liste('ertrag'),
            'aufwand' => $liste('aufwand'),
            'kostenstellen' => Kostenstelle::where('aktiv', true)->orderBy('nummer')->orderBy('name')->get()
                ->mapWithKeys(fn (Kostenstelle $k) => [(string) $k->id => $k->bezeichnung()]),
            'pflichtKonten' => $konten->where('kostenstelle_pflicht', true)->pluck('id')->map(fn ($id) => (string) $id)->values(),
            'heute' => today()->toDateString(),
        ]);
    }

    /** An entry in the cash book: income, expense, or a transfer to or from the bank. */
    public function buchen(Request $request, Kasse $kasse): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet() && $kasse->aktiv, 404);
        $d = $request->validate([
            'art' => ['required', Rule::in(array_keys(self::ARTEN))],
            'datum' => ['required', 'date', 'before_or_equal:today'],
            'text' => ['required', 'string', 'max:200'],
            'betrag' => ['required', 'string', 'max:20'],
            'konto' => [Rule::requiredIf(in_array($request->input('art'), ['einnahme', 'ausgabe'], true)), 'nullable', 'integer'],
            'kostenstelle' => ['nullable', 'integer'],
            'belege' => ['nullable', 'array', 'max:10'],
            'belege.*' => BelegController::regeln(),
        ], ['datum.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.', 'konto.required' => 'Bitte ein Konto wählen.', ...BelegController::meldungen()],
            ['datum' => 'Datum', 'text' => 'Text', 'betrag' => 'Betrag', 'konto' => 'Konto']);
        $rappen = Betrag::lies($d['betrag']);
        if ($rappen === null || $rappen <= 0) {
            throw ValidationException::withMessages(['betrag' => 'Bitte einen Betrag grösser als null eingeben, z.B. 20 oder 12.50.']);
        }

        $kassenkonto = $kasse->konto;
        $gegen = match ($d['art']) {
            'einnahme' => Konto::where('aktiv', true)->where('art', 'ertrag')->find($d['konto']),
            'ausgabe' => Konto::where('aktiv', true)->where('art', 'aufwand')->find($d['konto']),
            default => Konto::mitRolle('bank'),
        };
        if (! $gegen) {
            throw ValidationException::withMessages(['konto' => 'Bitte ein Konto aus der Liste wählen.']);
        }
        $kostenstelle = null;
        if (($d['kostenstelle'] ?? null) && in_array($d['art'], ['einnahme', 'ausgabe'], true)) {
            $kostenstelle = Kostenstelle::where('aktiv', true)->find($d['kostenstelle'])
                ?? throw ValidationException::withMessages(['kostenstelle' => 'Bitte eine Kostenstelle aus der Liste wählen.']);
        }

        $datum = CarbonImmutable::parse($d['datum']);
        $hinein = in_array($d['art'], ['einnahme', 'bezug'], true);
        if (! $hinein) {
            // A cash box cannot hand out more than it holds.
            $jahr = $this->buchhaltung->jahrFuer($datum);
            $vorhanden = $jahr ? $this->journal->saldo($kassenkonto, $jahr, $datum) : 0;
            if ($rappen > $vorhanden) {
                throw ValidationException::withMessages(['betrag' => 'In der Kasse sind am '.$datum->format('d.m.Y').' nur CHF '.Betrag::formatiere(max(0, $vorhanden)).'.']);
            }
        }

        try {
            $b = $this->journal->buche($datum, $d['text'], $hinein
                ? [['konto' => $kassenkonto, 'soll' => $rappen], ['konto' => $gegen, 'haben' => $rappen, 'kostenstelle' => $kostenstelle]]
                : [['konto' => $gegen, 'soll' => $rappen, 'kostenstelle' => $kostenstelle], ['konto' => $kassenkonto, 'haben' => $rappen]]);
        } catch (BuchungAbgelehnt $e) {
            throw ValidationException::withMessages([$e->feld => $e->getMessage()]);
        }
        foreach ($request->file('belege', []) as $datei) {
            Beleg::ablegen($datei, $b);
        }

        return back()->with('status', self::ARTEN[$d['art']]." gebucht (Buchung {$b->nummer}).");
    }

    private function stammdaten(Request $request, ?int $ausser = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('kassen', 'name')->where('organisation_id', $request->user()->organisation_id)->ignore($ausser)],
            'verantwortlich' => ['nullable', 'string', 'max:100'],
        ], ['name.unique' => 'Eine Kasse mit diesem Namen gibt es schon.'], ['name' => 'Name', 'verantwortlich' => 'Verantwortlich']);
    }
}
