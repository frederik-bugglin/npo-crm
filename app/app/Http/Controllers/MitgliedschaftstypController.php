<?php

namespace App\Http\Controllers;

use App\Models\Mitgliedschaftstyp;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MitgliedschaftstypController extends Controller
{
    public function index(): Response
    {
        $typen = Mitgliedschaftstyp::withCount(['mitgliedschaften as aktive' => fn ($q) => $q->aktivAm(today())])
            ->orderBy('reihenfolge')->orderBy('name')->get()
            ->map(fn (Mitgliedschaftstyp $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'beitrag' => Betrag::formatiere($t->beitrag_rappen),
                'zaehlt_als_spende' => $t->zaehlt_als_spende,
                'stimmrecht' => $t->stimmrecht,
                'aktiv' => $t->aktiv,
                'mitglieder' => $t->aktive,
            ]);

        return Inertia::render('mitgliedschaftstypen/index', ['typen' => $typen]);
    }

    public function create(): Response
    {
        return Inertia::render('mitgliedschaftstypen/form', ['typ' => ['name' => '', 'beitrag' => '', 'zaehlt_als_spende' => false, 'stimmrecht' => true, 'aktiv' => true]]);
    }

    public function edit(Mitgliedschaftstyp $mitgliedschaftstyp): Response
    {
        return Inertia::render('mitgliedschaftstypen/form', [
            'typ' => [
                'id' => $mitgliedschaftstyp->id,
                'name' => $mitgliedschaftstyp->name,
                'beitrag' => Betrag::formatiere($mitgliedschaftstyp->beitrag_rappen),
                'zaehlt_als_spende' => $mitgliedschaftstyp->zaehlt_als_spende,
                'stimmrecht' => $mitgliedschaftstyp->stimmrecht,
                'aktiv' => $mitgliedschaftstyp->aktiv,
            ],
            'verwendet' => $mitgliedschaftstyp->mitgliedschaften()->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Mitgliedschaftstyp::create($this->validiere($request));

        return to_route('mitgliedschaftstypen.index')->with('status', 'Mitgliedschaftsart gespeichert.');
    }

    public function update(Request $request, Mitgliedschaftstyp $mitgliedschaftstyp): RedirectResponse
    {
        $mitgliedschaftstyp->update($this->validiere($request));

        return to_route('mitgliedschaftstypen.index')->with('status', 'Mitgliedschaftsart gespeichert.');
    }

    public function destroy(Mitgliedschaftstyp $mitgliedschaftstyp): RedirectResponse
    {
        // Past memberships still refer to the type; it can only be retired, not deleted.
        if ($mitgliedschaftstyp->mitgliedschaften()->exists()) {
            return back()->with('fehler', 'Diese Art ist noch Mitgliedschaften zugeordnet. Setze sie stattdessen auf «nicht mehr wählbar».');
        }
        $mitgliedschaftstyp->delete();

        return to_route('mitgliedschaftstypen.index')->with('status', 'Mitgliedschaftsart gelöscht.');
    }

    private function validiere(Request $request): array
    {
        $daten = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'beitrag' => ['required', 'string', 'max:20'],
            'zaehlt_als_spende' => ['boolean'],
            'stimmrecht' => ['boolean'],
            'aktiv' => ['boolean'],
        ], [], ['name' => 'Bezeichnung', 'beitrag' => 'Jahresbeitrag']);

        $rappen = Betrag::lies($daten['beitrag']);
        if ($rappen === null || $rappen < 0) {
            throw ValidationException::withMessages(['beitrag' => 'Bitte einen Betrag wie 80 oder 80.50 eingeben.']);
        }

        return ['name' => $daten['name'], 'beitrag_rappen' => $rappen, 'zaehlt_als_spende' => $request->boolean('zaehlt_als_spende'), 'stimmrecht' => $request->boolean('stimmrecht', true), 'aktiv' => $request->boolean('aktiv', true)];
    }
}
