<?php

namespace App\Http\Controllers\Betrieb;

use App\Http\Controllers\Controller;
use App\Support\Aktualisierung;
use Illuminate\Http\Request;

/** Plain pages instead of Inertia: the shared props could already expect the new database. */
class AktualisierungController extends Controller
{
    public function show(Aktualisierung $aktualisierung)
    {
        return view('aktualisierung.seite', $this->daten($aktualisierung));
    }

    public function start(Request $request, Aktualisierung $aktualisierung)
    {
        if ($aktualisierung->noetig() && in_array($aktualisierung->stand()['phase'], ['bereit', 'fehler'], true)) {
            $aktualisierung->starte($request->user()->id);
        }

        return redirect('/aktualisieren');
    }

    /** One step, called repeatedly by the page; answers with the new state. */
    public function weiter(Aktualisierung $aktualisierung)
    {
        if ($aktualisierung->noetig()) {
            $aktualisierung->weiter();
        }

        return response()->json($this->daten($aktualisierung));
    }

    private function daten(Aktualisierung $a): array
    {
        $noetig = $a->noetig();
        $stand = $a->stand();

        return [
            'noetig' => $noetig,
            'phase' => $noetig ? $stand['phase'] : 'fertig',
            'vorher' => $a->schemaVersion(),
            'nachher' => config('app.version'),
            'offen' => $stand['offen'],
            'sicherung' => $stand['sicherung']?->fortschritt(),
            'meldung' => $stand['meldung'],
        ];
    }
}
