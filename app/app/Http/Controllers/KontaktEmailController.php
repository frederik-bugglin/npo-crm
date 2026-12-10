<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\KontaktEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KontaktEmailController extends Controller
{
    public function store(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $daten = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'art' => ['required', Rule::in(array_keys(KontaktEmail::ARTEN))],
        ], ['email.email' => 'Bitte eine gültige E-Mail-Adresse eingeben, z.B. name@beispiel.ch.'], ['email' => 'E-Mail']);

        $email = mb_strtolower(trim($daten['email']));
        if ($email === mb_strtolower((string) $kontakt->email) || $kontakt->emails()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Diese Adresse ist bei diesem Kontakt schon erfasst.']);
        }
        $kontakt->emails()->create(['email' => $email, 'art' => $daten['art']]);

        return back()->with('status', 'E-Mail-Adresse erfasst.');
    }

    public function destroy(KontaktEmail $kontaktEmail): RedirectResponse
    {
        $kontaktEmail->delete();

        return back()->with('status', 'E-Mail-Adresse gelöscht.');
    }
}
