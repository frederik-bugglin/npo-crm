<?php

namespace App\Http\Controllers;

use App\Models\Kalenderschritt;
use App\Models\Organisation;
use App\Services\Kalender\Jahreskalender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators set the months of the association's year and add their own steps. */
class JahreskalenderController extends Controller
{
    public function __construct(private Jahreskalender $kalender) {}

    public function index(): Response
    {
        return Inertia::render('jahreskalender/index', [
            'start' => $this->kalender->start(),
            'schritte' => $this->kalender->schritte()->map(fn (Kalenderschritt $s) => [
                'id' => $s->id,
                'titel' => $s->titel,
                'monat' => Kalenderschritt::MONATE[$s->monat],
                'aktiv' => $s->aktiv,
                'eigener' => $s->schluessel === null,
            ]),
            'monate' => Kalenderschritt::MONATE,
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $start = $request->validate(['start' => ['required', 'integer', 'between:1,12']])['start'];
        Organisation::aktuelle()->update(['kalender_start' => $start]);

        return back()->with('status', 'Beginn des Vereinsjahrs gespeichert.');
    }

    public function create(): Response
    {
        return $this->formular(new Kalenderschritt(['monat' => today()->month, 'aktiv' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        Kalenderschritt::create($this->daten($request));

        return to_route('jahreskalender.index')->with('status', 'Schritt hinzugefügt.');
    }

    public function edit(Kalenderschritt $schritt): Response
    {
        return $this->formular($schritt);
    }

    public function update(Request $request, Kalenderschritt $schritt): RedirectResponse
    {
        $schritt->update($this->daten($request));

        return to_route('jahreskalender.index')->with('status', 'Schritt gespeichert.');
    }

    public function destroy(Kalenderschritt $schritt): RedirectResponse
    {
        // Built-in steps would come back on the next visit; they are switched off instead.
        abort_if($schritt->schluessel !== null, 422);
        $schritt->delete();

        return to_route('jahreskalender.index')->with('status', 'Schritt gelöscht.');
    }

    private function daten(Request $request): array
    {
        return $request->validate([
            'titel' => ['required', 'string', 'max:100'],
            'beschreibung' => ['nullable', 'string', 'max:500'],
            'monat' => ['required', 'integer', 'between:1,12'],
            'aktiv' => ['boolean'],
        ], ['titel.required' => 'Gib dem Schritt einen Titel.']);
    }

    private function formular(Kalenderschritt $s): Response
    {
        return Inertia::render('jahreskalender/form', [
            'schritt' => [
                'id' => $s->id,
                'titel' => $s->titel ?? '',
                'beschreibung' => $s->beschreibung ?? '',
                'monat' => (string) $s->monat,
                'aktiv' => (bool) $s->aktiv,
                'eigener' => $s->exists && $s->schluessel === null,
            ],
            'monate' => Kalenderschritt::MONATE,
        ]);
    }
}
