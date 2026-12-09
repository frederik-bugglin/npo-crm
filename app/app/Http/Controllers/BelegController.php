<?php

namespace App\Http\Controllers;

use App\Models\Beleg;
use App\Models\Buchung;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Receipts attached to journal entries. */
class BelegController extends Controller
{
    public static function regeln(): array
    {
        return ['file', 'mimetypes:'.implode(',', array_keys(Beleg::TYPEN)), 'max:'.Beleg::MAX_KB];
    }

    public static function meldungen(): array
    {
        return [
            'belege.*.mimetypes' => 'Bitte ein PDF oder Foto (JPG, PNG, WebP, HEIC) wählen.',
            'belege.*.max' => 'Eine Datei darf höchstens 10 MB gross sein.',
            'belege.*.uploaded' => 'Die Datei liess sich nicht hochladen, vielleicht ist sie zu gross.',
        ];
    }

    public function store(Request $request, Buchung $buchungseintrag): RedirectResponse
    {
        abort_if($buchungseintrag->geschaeftsjahr->istAbgeschlossen(), 403, 'Das Geschäftsjahr ist abgeschlossen.');
        $request->validate(['belege' => ['required', 'array', 'max:10'], 'belege.*' => self::regeln()], self::meldungen());
        foreach ($request->file('belege') as $datei) {
            Beleg::ablegen($datei, $buchungseintrag);
        }
        $n = count($request->file('belege'));

        return back()->with('status', $n === 1 ? 'Beleg angehängt.' : "{$n} Belege angehängt.");
    }

    public function show(Beleg $beleg): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($beleg->pfad), 404);
        $name = str_replace(['"', '\\'], '', $beleg->dateiname);

        return Storage::disk('local')->response($beleg->pfad, $name, [
            'Content-Type' => $beleg->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    public function destroy(Beleg $beleg): RedirectResponse
    {
        abort_unless($beleg->entfernbar(), 403, 'Belege eines abgeschlossenen Geschäftsjahrs bleiben unverändert.');
        $beleg->delete();
        // A partial release covered the removed receipt; it has to be given again.
        if ($beleg->eingangsrechnung?->freigabe1_von) {
            $beleg->eingangsrechnung->freigabeZuruecknehmen();
        }

        return back()->with('status', "Beleg {$beleg->dateiname} entfernt.");
    }
}
