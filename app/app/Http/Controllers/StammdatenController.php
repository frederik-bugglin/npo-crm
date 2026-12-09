<?php

namespace App\Http\Controllers;

use App\Models\Anrede;
use App\Models\Beziehungsart;
use App\Models\Kategorie;
use App\Models\Organisation;
use App\Support\StandardVorlagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Lists the organisation shapes itself: contact categories, kinds of relationship and salutations. */
class StammdatenController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('stammdaten/index', [
            'kategorien' => Kategorie::withCount('kontakte')->orderBy('name')->get()
                ->map(fn (Kategorie $k) => ['id' => $k->id, 'name' => $k->name, 'anzahl' => $k->kontakte_count]),
            'arten' => Beziehungsart::orderBy('name')->get()
                ->map(fn (Beziehungsart $a) => ['id' => $a->id, 'name' => $a->name, 'anzahl' => $a->anzahlVerwendet()]),
            'anreden' => Anrede::orderBy('id')->get()->map(fn (Anrede $a) => [
                'id' => $a->id, 'name' => $a->name, 'anzahl' => $a->anzahlVerwendet(),
                'texte' => $this->alleTexte($a), 'beispiel' => $this->beispiel($a),
            ]),
            'sprachen' => StandardVorlagen::SPRACHEN,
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

    public function anredeStore(Request $request): RedirectResponse
    {
        $a = Anrede::create($this->anredeDaten($request));

        return back()->with('status', "Anrede {$a->name} erstellt. Öffne sie, um Anschrift und Briefanrede festzulegen.");
    }

    public function anredeUpdate(Request $request, Anrede $anrede): RedirectResponse
    {
        $anrede->update($this->anredeDaten($request, $anrede->id));

        return back()->with('status', "Anrede {$anrede->name} gespeichert. Neue Briefe verwenden die geänderten Texte.");
    }

    public function anredeDestroy(Anrede $anrede): RedirectResponse
    {
        $anzahl = $anrede->anzahlVerwendet();
        if ($anzahl > 0) {
            return back()->with('fehler', "Diese Anrede wird bei {$anzahl} Kontakten verwendet. Ändere zuerst die Anrede dieser Kontakte.");
        }
        $anrede->delete();

        return back()->with('status', "Anrede {$anrede->name} gelöscht.");
    }

    private function anredeDaten(Request $request, ?int $ausser = null): array
    {
        $regeln = [];
        $namen = [];
        foreach (StandardVorlagen::SPRACHEN as $s => $sprache) {
            foreach (['anschrift' => 'Anschrift', 'sie' => 'Briefanrede (Sie)', 'du' => 'Briefanrede (Du)'] as $f => $label) {
                $regeln["texte.{$s}.{$f}"] = ['nullable', 'string', 'max:'.($f === 'anschrift' ? 40 : 120)];
                $namen["texte.{$s}.{$f}"] = "{$label} {$sprache}";
            }
        }
        $daten = [...$this->name($request, 'anreden', $ausser), ...$request->validate($regeln, [], $namen)];
        $daten['texte'] = $this->alleTexte(new Anrede(['texte' => $daten['texte'] ?? []]));

        return $daten;
    }

    /** Every language and field present, blanks as empty strings, so the form always has all of them. */
    private function alleTexte(Anrede $a): array
    {
        return collect(StandardVorlagen::SPRACHEN)->map(fn ($_, $s) => collect(Anrede::FELDER)
            ->mapWithKeys(fn ($f) => [$f => trim((string) ($a->texte[$s][$f] ?? ''))])->all())->all();
    }

    /** How the salutation reads for a sample person, per language, with the neutral fallback where a text is blank. */
    private function beispiel(Anrede $a): array
    {
        $werte = ['vorname' => 'Anna', 'nachname' => 'Muster', 'name' => 'Anna Muster'];

        return collect(StandardVorlagen::SPRACHEN)->map(fn ($_, $s) => [
            'anschrift' => $a->text('anschrift', $s),
            'sie' => $a->text('sie', $s, $werte) ?: __('brief.anrede.person', $werte, $s),
            'du' => $a->text('du', $s, $werte) ?: __('brief.anrede_du.person', $werte, $s),
        ])->all();
    }

    private function name(Request $request, string $tabelle, ?int $ausser = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique($tabelle, 'name')->where('organisation_id', Organisation::aktuelleId())->ignore($ausser)],
        ], ['name.unique' => 'Diesen Namen gibt es schon.'], ['name' => 'Name']);
    }
}
