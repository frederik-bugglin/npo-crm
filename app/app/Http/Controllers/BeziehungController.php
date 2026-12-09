<?php

namespace App\Http\Controllers;

use App\Models\Beziehung;
use App\Models\Beziehungsart;
use App\Models\Kontakt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BeziehungController extends Controller
{
    public function store(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $daten = $request->validate([
            'bezogener_kontakt_id' => ['required', Rule::notIn([$kontakt->id]), Rule::exists('kontakte', 'id')->where('organisation_id', $request->user()->organisation_id)],
            'art' => ['required', Rule::in(array_keys(Beziehungsart::optionen()))],
        ], ['bezogener_kontakt_id.not_in' => 'Ein Kontakt kann nicht mit sich selbst verbunden werden.'], ['bezogener_kontakt_id' => 'Kontakt', 'art' => 'Art']);

        $kontakt->beziehungen()->create($daten);

        return back()->with('status', 'Beziehung erfasst.');
    }

    public function destroy(Beziehung $beziehung): RedirectResponse
    {
        $beziehung->delete();

        return back()->with('status', 'Beziehung gelöscht.');
    }
}
