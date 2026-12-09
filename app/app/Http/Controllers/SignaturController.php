<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Protokoll;
use App\Services\PdfSignatur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Certificate for the digital signature of donation receipts: create one, upload one, or remove it. */
class SignaturController extends Controller
{
    public function __construct(private PdfSignatur $signatur) {}

    public function erzeugen(): RedirectResponse
    {
        $o = Organisation::aktuelle();
        try {
            $this->signatur->erzeuge($o);
        } catch (RuntimeException $e) {
            return back()->withErrors(['zertifikat' => $e->getMessage()]);
        }
        $this->protokolliere($o, 'Zertifikat erzeugt');

        return back()->with('status', 'Zertifikat erzeugt. Einzelne Spendenbescheinigungen werden ab jetzt digital signiert.');
    }

    public function hochladen(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'zertifikat' => ['required', 'file', 'max:100'],
            'passwort' => ['nullable', 'string', 'max:200'],
        ], ['zertifikat.required' => 'Wähle die Zertifikatsdatei (.p12 oder .pfx).'], ['zertifikat' => 'Zertifikat']);
        $o = Organisation::aktuelle();
        if ($fehler = $this->signatur->importiere($o, (string) file_get_contents($daten['zertifikat']->getRealPath()), $daten['passwort'] ?? '')) {
            return back()->withErrors(['zertifikat' => $fehler]);
        }
        $this->protokolliere($o, 'Zertifikat hochgeladen');

        return back()->with('status', 'Zertifikat gespeichert. Einzelne Spendenbescheinigungen werden ab jetzt digital signiert.');
    }

    public function destroy(): RedirectResponse
    {
        $o = Organisation::aktuelle();
        $this->protokolliere($o, 'Zertifikat entfernt');
        $o->update(['signatur' => null]);

        return back()->with('status', 'Zertifikat entfernt. Bescheinigungen werden nicht mehr signiert.');
    }

    /** The certificate itself stays out of the log; the fingerprint says which one it was. */
    private function protokolliere(Organisation $o, string $was): void
    {
        $info = $this->signatur->info($o);
        Protokoll::schreibe('geändert', $o, ['signatur' => ['alt' => null, 'neu' => $was.($info ? " ({$info['fingerabdruck']})" : '')]]);
    }
}
