<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MitgliedschaftController extends Controller
{
    public function store(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $kontakt->mitgliedschaften()->create($this->validiere($request));

        return back()->with('status', 'Mitgliedschaft erfasst.');
    }

    public function update(Request $request, Mitgliedschaft $mitgliedschaft): RedirectResponse
    {
        $mitgliedschaft->update($this->validiere($request));

        return back()->with('status', 'Mitgliedschaft gespeichert.');
    }

    public function destroy(Mitgliedschaft $mitgliedschaft): RedirectResponse
    {
        $mitgliedschaft->delete();

        return back()->with('status', 'Mitgliedschaft gelöscht.');
    }

    private function validiere(Request $request): array
    {
        $daten = $request->validate([
            'mitgliedschaftstyp_id' => ['required', Rule::exists('mitgliedschaftstypen', 'id')->where('organisation_id', $request->user()->organisation_id)],
            'beitrag' => ['nullable', 'string', 'max:20'],
            'beginn' => ['required', 'date'],
            'ende' => ['nullable', 'date', 'after_or_equal:beginn'],
        ], [], ['mitgliedschaftstyp_id' => 'Art', 'beginn' => 'Beginn', 'ende' => 'Ende', 'beitrag' => 'Beitrag']);

        $rappen = Betrag::lies($daten['beitrag'] ?? null);
        if (filled($daten['beitrag'] ?? null) && ($rappen === null || $rappen < 0)) {
            throw ValidationException::withMessages(['beitrag' => 'Bitte einen Betrag wie 80 oder 80.50 eingeben.']);
        }
        $daten['beitrag_rappen'] = $rappen;
        unset($daten['beitrag']);

        return $daten;
    }
}
