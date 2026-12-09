<?php

namespace App\Http\Controllers;

use App\Models\Beziehungsart;
use App\Models\Kategorie;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Lists the organisation shapes itself: contact categories and kinds of relationship. */
class StammdatenController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('stammdaten/index', [
            'kategorien' => Kategorie::withCount('kontakte')->orderBy('name')->get()
                ->map(fn (Kategorie $k) => ['id' => $k->id, 'name' => $k->name, 'anzahl' => $k->kontakte_count]),
            'arten' => Beziehungsart::orderBy('name')->get()
                ->map(fn (Beziehungsart $a) => ['id' => $a->id, 'name' => $a->name, 'anzahl' => $a->anzahlVerwendet()]),
        ]);
    }

    public function kategorieStore(Request $request): RedirectResponse
    {
        $k = Kategorie::create($this->name($request, 'kategorien'));

        return back()->with('status', "Kategorie {$k->name} erstellt.");
    }

    public function kategorieUpdate(Request $request, Kategorie $kategorie): RedirectResponse
    {
        $kategorie->update($this->name($request, 'kategorien', $kategorie->id));

        return back()->with('status', 'Kategorie umbenannt.');
    }

    public function kategorieDestroy(Kategorie $kategorie): RedirectResponse
    {
        $anzahl = $kategorie->kontakte()->count();
        $kategorie->kontakte()->detach();
        $kategorie->delete();

        return back()->with('status', "Kategorie {$kategorie->name} gelöscht".($anzahl ? ", bei {$anzahl} Kontakten entfernt." : '.'));
    }

    public function artStore(Request $request): RedirectResponse
    {
        $a = Beziehungsart::create($this->name($request, 'beziehungsarten'));

        return back()->with('status', "Beziehungsart {$a->name} erstellt.");
    }

    public function artUpdate(Request $request, Beziehungsart $beziehungsart): RedirectResponse
    {
        $beziehungsart->update($this->name($request, 'beziehungsarten', $beziehungsart->id));

        return back()->with('status', 'Beziehungsart umbenannt. Bestehende Beziehungen zeigen den neuen Namen.');
    }

    public function artDestroy(Beziehungsart $beziehungsart): RedirectResponse
    {
        $anzahl = $beziehungsart->anzahlVerwendet();
        if ($anzahl > 0) {
            return back()->with('fehler', "Diese Beziehungsart wird bei {$anzahl} Beziehungen verwendet. Benenne sie um oder ändere zuerst die Beziehungen.");
        }
        $beziehungsart->delete();

        return back()->with('status', "Beziehungsart {$beziehungsart->name} gelöscht.");
    }

    private function name(Request $request, string $tabelle, ?int $ausser = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique($tabelle, 'name')->where('organisation_id', Organisation::aktuelleId())->ignore($ausser)],
        ], ['name.unique' => 'Diesen Namen gibt es schon.'], ['name' => 'Name']);
    }
}
