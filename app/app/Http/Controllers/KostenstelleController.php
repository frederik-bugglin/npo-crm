<?php

namespace App\Http\Controllers;

use App\Models\Buchungszeile;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Services\Buchhaltung\Buchhaltung;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Cost centres and their result per financial year. */
class KostenstelleController extends Controller
{
    public function __construct(private Buchhaltung $buchhaltung) {}

    public function index(): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);

        return Inertia::render('buchhaltung/kostenstellen', [
            'gruppen' => collect(Kostenstelle::ARTEN)->map(fn ($titel, $art) => [
                'art' => $art,
                'titel' => $titel,
                'eintraege' => Kostenstelle::where('art', $art)->orderBy('nummer')->orderBy('name')->get()->map(fn (Kostenstelle $k) => [
                    'id' => $k->id, 'bezeichnung' => $k->bezeichnung(), 'aktiv' => $k->aktiv, 'zeitraum' => $this->zeitraum($k),
                ]),
            ])->filter(fn ($g) => $g['eintraege']->isNotEmpty())->values(),
        ]);
    }

    public function create(): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);

        return Inertia::render('buchhaltung/kostenstelle', [
            'kostenstelle' => ['nummer' => '', 'name' => '', 'art' => 'projekt', 'beginn' => '', 'ende' => '', 'aktiv' => true, 'funktion' => ''],
            'arten' => Kostenstelle::ARTEN,
            'funktionen' => Konto::FUNKTIONEN,
        ]);
    }

    public function edit(Request $request, Kostenstelle $kostenstelle): Response
    {
        $jahr = ($request->query('jahr') ? Geschaeftsjahr::find($request->query('jahr')) : null)
            ?? $this->buchhaltung->jahrFuer(today()) ?? Geschaeftsjahr::orderByDesc('beginn')->first();
        $summen = $jahr ? Buchungszeile::where('kostenstelle_id', $kostenstelle->id)
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->join('konten', 'konten.id', '=', 'buchungszeilen.konto_id')
            ->where('buchungen.geschaeftsjahr_id', $jahr->id)
            ->groupBy('konten.art')
            ->selectRaw('konten.art AS art, SUM(soll_rappen) - SUM(haben_rappen) AS s')
            ->pluck('s', 'art') : collect();
        // Income sits on the credit side, so its balance is negative.
        $einnahmen = -(int) ($summen['ertrag'] ?? 0);
        $ausgaben = (int) ($summen['aufwand'] ?? 0);

        return Inertia::render('buchhaltung/kostenstelle', [
            'kostenstelle' => [
                ...$kostenstelle->only('id', 'nummer', 'name', 'art', 'aktiv'),
                'nummer' => (string) $kostenstelle->nummer,
                'beginn' => $kostenstelle->beginn?->toDateString() ?? '',
                'ende' => $kostenstelle->ende?->toDateString() ?? '',
                'funktion' => (string) $kostenstelle->funktion,
            ],
            'arten' => Kostenstelle::ARTEN,
            'funktionen' => Konto::FUNKTIONEN,
            'loeschbar' => ! Buchungszeile::where('kostenstelle_id', $kostenstelle->id)->exists(),
            'auswertung' => $jahr ? [
                'jahr' => (string) $jahr->id,
                'jahre' => Geschaeftsjahr::orderByDesc('beginn')->get()->mapWithKeys(fn ($j) => [(string) $j->id => $j->bezeichnung()]),
                'einnahmen' => Betrag::formatiere($einnahmen),
                'ausgaben' => Betrag::formatiere($ausgaben),
                'ergebnis' => ($einnahmen - $ausgaben < 0 ? '−' : '').Betrag::formatiere(abs($einnahmen - $ausgaben)),
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        Kostenstelle::create($this->validiere($request));

        return to_route('buchhaltung.kostenstellen')->with('status', 'Kostenstelle gespeichert.');
    }

    public function update(Request $request, Kostenstelle $kostenstelle): RedirectResponse
    {
        $kostenstelle->update($this->validiere($request, $kostenstelle));

        return to_route('buchhaltung.kostenstellen')->with('status', 'Kostenstelle gespeichert.');
    }

    public function destroy(Kostenstelle $kostenstelle): RedirectResponse
    {
        if (Buchungszeile::where('kostenstelle_id', $kostenstelle->id)->exists()) {
            return back()->with('fehler', 'Auf diese Kostenstelle wurde gebucht. Setze sie stattdessen auf «nicht mehr verwenden».');
        }
        $kostenstelle->delete();

        return to_route('buchhaltung.kostenstellen')->with('status', 'Kostenstelle gelöscht.');
    }

    private function zeitraum(Kostenstelle $k): string
    {
        return match (true) {
            $k->beginn && $k->ende => $k->beginn->format('d.m.Y').' bis '.$k->ende->format('d.m.Y'),
            (bool) $k->beginn => 'ab '.$k->beginn->format('d.m.Y'),
            (bool) $k->ende => 'bis '.$k->ende->format('d.m.Y'),
            default => '',
        };
    }

    private function validiere(Request $request, ?Kostenstelle $k = null): array
    {
        $d = $request->validate([
            'nummer' => ['nullable', 'string', 'max:10', Rule::unique('kostenstellen')->where('organisation_id', Organisation::aktuelleId())->ignore($k?->id)],
            'name' => ['required', 'string', 'max:100'],
            'art' => ['required', Rule::in(array_keys(Kostenstelle::ARTEN))],
            'beginn' => ['nullable', 'date'],
            'ende' => ['nullable', 'date', 'after_or_equal:beginn'],
            'aktiv' => ['boolean'],
            'funktion' => ['nullable', Rule::in(array_keys(Konto::FUNKTIONEN))],
        ], ['nummer.unique' => 'Diese Nummer gibt es schon.', 'ende.after_or_equal' => 'Das Ende liegt vor dem Beginn.'], [
            'nummer' => 'Nummer', 'name' => 'Bezeichnung', 'art' => 'Art', 'beginn' => 'Beginn', 'ende' => 'Ende',
        ]);
        $d['nummer'] = ($d['nummer'] ?? '') !== '' ? $d['nummer'] : null;
        $d['aktiv'] = $request->boolean('aktiv', true);
        $d['funktion'] = ($d['funktion'] ?? '') ?: null;

        return $d;
    }
}
