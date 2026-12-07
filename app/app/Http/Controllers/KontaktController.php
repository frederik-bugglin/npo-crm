<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class KontaktController extends Controller
{
    private const SORTIERBAR = ['nachname', 'vorname', 'ort', 'eintritt'];

    public function index(Request $request): Response
    {
        $sort = in_array($request->query('sort'), self::SORTIERBAR, true) ? $request->query('sort') : 'nachname';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 10;

        $kontakte = Kontakt::query()
            ->when($request->query('q'), function ($query, $q) {
                $query->where(fn ($w) => $w
                    ->where('vorname', 'like', "%{$q}%")
                    ->orWhere('nachname', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('ort', 'like', "%{$q}%"));
            })
            ->when($request->query('mitgliedschaft'), fn ($query, $m) => $query->where('mitgliedschaft', $m))
            ->when($request->query('land'), fn ($query, $l) => $query->where('land', $l))
            ->orderBy($sort, $dir)
            ->paginate($proSeite)
            ->withQueryString();

        return Inertia::render('kontakte/index', [
            'kontakte' => $kontakte,
            'filter' => [
                'q' => $request->query('q', ''),
                'mitgliedschaft' => $request->query('mitgliedschaft', ''),
                'land' => $request->query('land', ''),
                'sort' => $sort,
                'dir' => $dir,
                'pro_seite' => $proSeite,
            ],
            'laender' => Kontakt::LAENDER,
            'mitgliedschaften' => Kontakt::MITGLIEDSCHAFTEN,
        ]);
    }

    public function create(): Response
    {
        return $this->formular(new Kontakt(['land' => 'CH', 'mitgliedschaft' => 'keine']));
    }

    public function edit(Kontakt $kontakt): Response
    {
        return $this->formular($kontakt);
    }

    public function store(Request $request): RedirectResponse
    {
        Kontakt::create($this->validiere($request));

        return to_route('kontakte.index')->with('status', 'Kontakt gespeichert.');
    }

    public function update(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $kontakt->update($this->validiere($request));

        return to_route('kontakte.index')->with('status', 'Kontakt gespeichert.');
    }

    public function destroy(Kontakt $kontakt): RedirectResponse
    {
        $kontakt->delete();

        return to_route('kontakte.index')->with('status', 'Kontakt gelöscht.');
    }

    private function formular(Kontakt $kontakt): Response
    {
        return Inertia::render('kontakte/form', [
            'kontakt' => [
                ...$kontakt->only(['id', 'vorname', 'nachname', 'email', 'strasse', 'plz', 'ort', 'land', 'mitgliedschaft', 'notiz']),
                'eintritt' => $kontakt->eintritt?->format('Y-m-d'),
            ],
            'laender' => Kontakt::LAENDER,
            'mitgliedschaften' => Kontakt::MITGLIEDSCHAFTEN,
        ]);
    }

    private function validiere(Request $request): array
    {
        return $request->validate([
            'vorname' => ['required', 'string', 'max:100'],
            'nachname' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email'],
            'strasse' => ['nullable', 'string', 'max:255'],
            'plz' => ['nullable', 'regex:/^\d{4,5}$/'],
            'ort' => ['nullable', 'string', 'max:255'],
            'land' => ['required', Rule::in(array_keys(Kontakt::LAENDER))],
            'eintritt' => ['nullable', 'date'],
            'mitgliedschaft' => ['required', Rule::in(array_keys(Kontakt::MITGLIEDSCHAFTEN))],
            'notiz' => ['nullable', 'string'],
        ], [
            'required' => ':attribute ist ein Pflichtfeld.',
            'email' => 'Bitte eine gültige E-Mail-Adresse eingeben, z.B. name@beispiel.ch.',
            'plz.regex' => 'Die PLZ besteht aus 4 (CH, AT) oder 5 Ziffern (DE).',
            'max' => ':attribute darf höchstens :max Zeichen lang sein.',
            'date' => 'Bitte ein gültiges Datum eingeben.',
            'in' => 'Bitte einen Eintrag aus der Liste wählen.',
        ], [
            'vorname' => 'Vorname',
            'nachname' => 'Nachname',
            'land' => 'Land',
            'mitgliedschaft' => 'Mitgliedschaft',
        ]);
    }
}
