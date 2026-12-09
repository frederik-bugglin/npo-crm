<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Verlaufseintrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Entries written by hand in a contact's history: calls, meetings, notes. */
class VerlaufController extends Controller
{
    public function store(Request $request, Kontakt $kontakt): RedirectResponse
    {
        abort_if($kontakt->anonymisiert_am !== null, 403, 'Zu anonymisierten Kontakten werden keine Einträge mehr erfasst.');
        $daten = $this->validiere($request);

        DB::transaction(function () use ($request, $kontakt, $daten) {
            $eintrag = Verlaufseintrag::create([...$daten, 'kontakt_id' => $kontakt->id, 'erfasst_von' => $request->user()->id]);
            if ($request->hasFile('anhang')) {
                $eintrag->anhangSetzen($request->file('anhang'));
            }
        });

        return back()->with('status', 'Eintrag erfasst.');
    }

    public function update(Request $request, Verlaufseintrag $verlaufseintrag): RedirectResponse
    {
        abort_unless($verlaufseintrag->darfAendern($request->user()), 403, 'Nur wer den Eintrag erfasst hat oder die Administration darf ihn ändern.');
        $daten = $this->validiere($request);

        DB::transaction(function () use ($request, $verlaufseintrag, $daten) {
            $verlaufseintrag->update($daten);
            if ($request->hasFile('anhang')) {
                $verlaufseintrag->anhangSetzen($request->file('anhang'));
            } elseif ($request->boolean('anhang_entfernen')) {
                $verlaufseintrag->anhangEntfernen();
            }
        });

        return back()->with('status', 'Eintrag gespeichert.');
    }

    public function destroy(Request $request, Verlaufseintrag $verlaufseintrag): RedirectResponse
    {
        abort_unless($verlaufseintrag->darfAendern($request->user()), 403, 'Nur wer den Eintrag erfasst hat oder die Administration darf ihn löschen.');
        $verlaufseintrag->delete();

        return back()->with('status', 'Eintrag gelöscht.');
    }

    public function anhang(Verlaufseintrag $verlaufseintrag): StreamedResponse
    {
        abort_unless($verlaufseintrag->anhang_pfad && Storage::disk('local')->exists($verlaufseintrag->anhang_pfad), 404);
        $name = str_replace(['"', '\\'], '', (string) $verlaufseintrag->anhang_name);

        return Storage::disk('local')->response($verlaufseintrag->anhang_pfad, $name, [
            'Content-Type' => $verlaufseintrag->anhang_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    private function validiere(Request $request): array
    {
        $daten = $request->validate([
            'datum' => ['required', 'date'],
            'art' => ['required', Rule::in(array_keys(Verlaufseintrag::ARTEN))],
            'text' => ['required', 'string', 'max:5000'],
            'anhang' => ['nullable', ...BelegController::regeln()],
        ], [
            'text.required' => 'Bitte beschreiben, worum es ging.',
            'anhang.mimetypes' => 'Bitte ein PDF oder Foto (JPG, PNG, WebP, HEIC) wählen.',
            'anhang.max' => 'Die Datei darf höchstens 10 MB gross sein.',
            'anhang.uploaded' => 'Die Datei liess sich nicht hochladen, vielleicht ist sie zu gross.',
        ]);

        return array_intersect_key($daten, array_flip(['datum', 'art', 'text']));
    }
}
