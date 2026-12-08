<?php

namespace App\Http\Controllers\Betrieb;

use App\Http\Controllers\Controller;
use App\Models\Sicherung;
use App\Services\Betrieb\Sicherungslauf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SicherungController extends Controller
{
    public function index()
    {
        return Inertia::render('sicherungen/index', [
            'sicherungen' => Sicherung::orderByDesc('id')->limit(20)->get()->map(fn (Sicherung $s) => [
                'id' => $s->id,
                'datum' => $s->created_at->toIso8601String(),
                'anlass' => Sicherung::ANLASS[$s->anlass] ?? $s->anlass,
                'status' => $s->status,
                'statusText' => Sicherung::STATUS[$s->status],
                'mitDateien' => $s->mit_dateien,
                'groesse' => $s->groesse,
                'fortschritt' => $s->fortschritt(),
                'meldung' => $s->meldung,
            ]),
            'regelmaessig' => config('app.sicherung_regelmaessig'),
            'behalten' => Sicherungslauf::BEHALTEN,
        ]);
    }

    public function store(Request $request, Sicherungslauf $lauf)
    {
        if (Sicherung::where('status', 'laufend')->exists()) {
            return back()->with('fehler', 'Es läuft bereits eine Sicherung.');
        }
        $s = $lauf->starte('manuell', $request->user()->id, $request->boolean('mit_dateien', true));
        $lauf->weiter($s);

        return back();
    }

    /** One step, called by the open page while the backup runs; cron continues otherwise. */
    public function weiter(Sicherung $sicherung, Sicherungslauf $lauf)
    {
        $lauf->weiter($sicherung);

        return back();
    }

    public function download(Sicherung $sicherung, Sicherungslauf $lauf)
    {
        abort_unless($sicherung->status === 'fertig' && is_file($lauf->datei($sicherung)), 404);

        return response()->download($lauf->datei($sicherung), $sicherung->pfad, ['Content-Type' => 'application/zip']);
    }
}
