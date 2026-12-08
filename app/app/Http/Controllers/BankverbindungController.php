<?php

namespace App\Http\Controllers;

use App\Models\Bankverbindung;
use App\Models\Kontakt;
use App\Rules\GueltigeIban;
use App\Support\Iban;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BankverbindungController extends Controller
{
    public function store(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $daten = $request->validate([
            'iban' => ['required', new GueltigeIban],
            'inhaber' => ['nullable', 'string', 'max:255'],
        ], [], ['iban' => 'IBAN']);

        // One IBAN belongs to one contact, otherwise automatic payment matching would be ambiguous.
        $vorhanden = Bankverbindung::where('iban', Iban::normalisiere($daten['iban']))->with('kontakt')->first();
        if ($vorhanden) {
            throw ValidationException::withMessages([
                'iban' => 'Diese IBAN gehört bereits zu '.($vorhanden->kontakt?->anzeigename() ?? 'einem anderen Kontakt').'.',
            ]);
        }

        $kontakt->bankverbindungen()->create($daten);

        return back()->with('status', 'Bankverbindung erfasst.');
    }

    public function destroy(Bankverbindung $bankverbindung): RedirectResponse
    {
        $bankverbindung->delete();

        return back()->with('status', 'Bankverbindung gelöscht.');
    }
}
