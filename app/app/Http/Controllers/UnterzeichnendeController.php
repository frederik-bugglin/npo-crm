<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Unterzeichnende;
use App\Support\Erscheinungsbild;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** People who sign letters, each with an optional scanned signature (PNG). */
class UnterzeichnendeController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $daten = $this->validiere($request);
        $u = Unterzeichnende::create([
            'name' => $daten['name'],
            'funktion' => $daten['funktion'] ?? null,
            'reihenfolge' => (int) Unterzeichnende::max('reihenfolge') + 1,
        ]);
        if ($bild = $request->file('bild')) {
            $u->update(['bild' => $this->speichere($bild, $u)]);
        }

        return back()->with('status', "{$u->name} kann jetzt Briefe unterschreiben. Wer welche Briefe unterschreibt, wählst du bei den Vorlagen.");
    }

    public function update(Request $request, Unterzeichnende $unterzeichnende): RedirectResponse
    {
        $daten = $this->validiere($request);
        $werte = ['name' => $daten['name'], 'funktion' => $daten['funktion'] ?? null];
        if ($request->boolean('bild_entfernen') || $request->file('bild')) {
            $this->loescheBild($unterzeichnende);
            $werte['bild'] = null;
        }
        if ($bild = $request->file('bild')) {
            $werte['bild'] = $this->speichere($bild, $unterzeichnende);
        }
        $unterzeichnende->update($werte);

        return back()->with('status', 'Unterschrift gespeichert.');
    }

    public function destroy(Unterzeichnende $unterzeichnende): RedirectResponse
    {
        $o = Organisation::aktuelle();
        $o->update(['unterschriften' => collect($o->unterschriften ?? [])
            ->map(fn ($ids) => array_values(array_diff($ids, [$unterzeichnende->id])))
            ->all()]);
        $this->loescheBild($unterzeichnende);
        $unterzeichnende->delete();

        return back()->with('status', "{$unterzeichnende->name} unterschreibt keine Briefe mehr.");
    }

    private function validiere(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'funktion' => ['nullable', 'string', 'max:100'],
            'bild' => ['nullable', 'file', 'mimes:png', 'max:1024', 'dimensions:max_width=3000,max_height=1500'],
            'bild_entfernen' => ['boolean'],
        ], [
            'bild.mimes' => 'Die Unterschrift muss eine PNG-Datei sein, am besten mit transparentem Hintergrund.',
            'bild.max' => 'Die Unterschrift darf höchstens 1 MB gross sein.',
            'bild.dimensions' => 'Das Bild ist zu gross. Höchstens 3000 × 1500 Pixel.',
        ], ['bild' => 'Unterschrift']);
    }

    private function speichere(UploadedFile $bild, Unterzeichnende $u): string
    {
        return $bild->storeAs(Erscheinungsbild::ordner($u->organisation_id), "unterschrift-{$u->id}-".now()->format('YmdHis').'.png', 'local');
    }

    private function loescheBild(Unterzeichnende $u): void
    {
        if ($u->bild) {
            Storage::disk('local')->delete($u->bild);
        }
    }
}
