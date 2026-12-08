<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Spende;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Donations entered by hand on a contact (cash, cheque, earlier years). Bank donations come from the import. */
class SpendeController extends Controller
{
    public function store(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $kontakt->spenden()->create([...$this->validiere($request), 'herkunft' => 'manuell']);

        return back()->with('status', 'Spende erfasst.');
    }

    public function update(Request $request, Spende $spende): RedirectResponse
    {
        abort_if($spende->herkunft === 'bank', 403);
        $spende->update($this->validiere($request));

        return back()->with('status', 'Spende gespeichert.');
    }

    public function destroy(Spende $spende): RedirectResponse
    {
        if ($spende->herkunft === 'bank') {
            return back()->with('fehler', 'Diese Spende stammt aus dem Kontoauszug. Hebe die Zuordnung bei der Zahlung auf.');
        }
        $spende->delete();

        return back()->with('status', 'Spende entfernt.');
    }

    private function validiere(Request $request): array
    {
        $daten = $request->validate([
            'betrag' => ['required', 'string', 'max:20'],
            'datum' => ['required', 'date', 'before_or_equal:today'],
            'zahlungsart' => ['required', Rule::in(array_keys(Spende::ZAHLUNGSARTEN))],
            'zweck' => ['nullable', 'string', 'max:100'],
            'vermerk' => ['nullable', 'string', 'max:255'],
        ], ['datum.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.']);
        $rappen = Betrag::lies($daten['betrag']);
        if (! $rappen || $rappen <= 0) {
            throw ValidationException::withMessages(['betrag' => 'Gib einen Betrag über 0 ein, z.B. 50 oder 50.00.']);
        }
        unset($daten['betrag']);

        return [...$daten, 'betrag_rappen' => $rappen];
    }
}
