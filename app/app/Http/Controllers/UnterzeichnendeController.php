<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Unterzeichnende;
use App\Support\Erscheinungsbild;
use App\Support\Foto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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
        if ($foto = $request->file('foto')) {
            if (! $pfad = $this->speichereFoto($foto, $u)) {
                return back()->withErrors(['foto' => 'Das Foto konnte nicht gelesen werden. Versuch es mit einem JPG oder PNG.']);
            }
            $u->update(['foto' => $pfad]);
        }

        return back()->with('status', "{$u->name} kann jetzt Briefe unterschreiben. Wer welche Briefe unterschreibt, wählst du bei den Vorlagen.");
    }

    public function update(Request $request, Unterzeichnende $unterzeichnende): RedirectResponse
    {
        $daten = $this->validiere($request);
        $werte = ['name' => $daten['name'], 'funktion' => $daten['funktion'] ?? null];
        // New files are stored first; old ones go only once the new ones are saved.
        if ($foto = $request->file('foto')) {
            if (! $werte['foto'] = $this->speichereFoto($foto, $unterzeichnende)) {
                return back()->withErrors(['foto' => 'Das Foto konnte nicht gelesen werden. Versuch es mit einem JPG oder PNG.']);
            }
        } elseif ($request->boolean('foto_entfernen')) {
            $werte['foto'] = null;
        }
        if ($bild = $request->file('bild')) {
            $werte['bild'] = $this->speichere($bild, $unterzeichnende);
        } elseif ($request->boolean('bild_entfernen')) {
            $werte['bild'] = null;
        }
        $alt = $unterzeichnende->only(['bild', 'foto']);
        $unterzeichnende->update($werte);
        foreach (['bild', 'foto'] as $feld) {
            if (array_key_exists($feld, $werte) && $alt[$feld] !== $werte[$feld]) {
                $this->loescheDatei($alt[$feld]);
            }
        }

        return back()->with('status', 'Unterschrift gespeichert.');
    }

    public function destroy(Unterzeichnende $unterzeichnende): RedirectResponse
    {
        $o = Organisation::aktuelle();
        $o->update(['unterschriften' => collect($o->unterschriften ?? [])
            ->map(fn ($ids) => array_values(array_diff($ids, [$unterzeichnende->id])))
            ->all()]);
        $this->loescheBild($unterzeichnende);
        $this->loescheDatei($unterzeichnende->foto);
        $unterzeichnende->delete();

        return back()->with('status', "{$unterzeichnende->name} unterschreibt keine Briefe mehr.");
    }

    private function validiere(Request $request): array
    {
        if (($foto = $request->file('foto')) && $foto->isValid() && Foto::zuGross($foto->getRealPath())) {
            throw ValidationException::withMessages(['foto' => 'Das Foto hat zu viele Pixel. Verkleinere es auf höchstens 16 Megapixel, z.B. 4000 × 4000.']);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'funktion' => ['nullable', 'string', 'max:100'],
            'bild' => ['nullable', 'file', 'mimes:png', 'max:1024', 'dimensions:max_width=3000,max_height=1500'],
            'bild_entfernen' => ['boolean'],
            'foto' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'foto_entfernen' => ['boolean'],
        ], [
            'foto.mimes' => 'Das Foto muss eine JPG- oder PNG-Datei sein.',
            'foto.max' => 'Das Foto darf höchstens 5 MB gross sein.',
            'bild.mimes' => 'Die Unterschrift muss eine PNG-Datei sein, am besten mit transparentem Hintergrund.',
            'bild.max' => 'Die Unterschrift darf höchstens 1 MB gross sein.',
            'bild.dimensions' => 'Das Bild ist zu gross. Höchstens 3000 × 1500 Pixel.',
        ], ['bild' => 'Unterschrift', 'foto' => 'Foto']);
    }

    private function speichere(UploadedFile $bild, Unterzeichnende $u): string
    {
        return $bild->storeAs(Erscheinungsbild::ordner($u->organisation_id), "unterschrift-{$u->id}-".now()->format('YmdHis').'.png', 'local');
    }

    /** Stored as a centred square, so letters never show a distorted or oversized photo. */
    private function speichereFoto(UploadedFile $foto, Unterzeichnende $u): ?string
    {
        $jpeg = Foto::quadrat($foto->getRealPath());
        if ($jpeg === null) {
            return null;
        }
        $pfad = Erscheinungsbild::ordner($u->organisation_id)."/foto-{$u->id}-".now()->format('YmdHis').'.jpg';
        Storage::disk('local')->put($pfad, $jpeg);

        return $pfad;
    }

    private function loescheBild(Unterzeichnende $u): void
    {
        $this->loescheDatei($u->bild);
    }

    private function loescheDatei(?string $pfad): void
    {
        if ($pfad) {
            Storage::disk('local')->delete($pfad);
        }
    }
}
