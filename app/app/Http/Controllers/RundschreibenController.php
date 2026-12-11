<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Rundschreiben;
use App\Models\Sendung;
use App\Models\Vorlage;
use App\Services\Dokument;
use App\Services\Kontakte\Adresslisten;
use App\Services\Versand\Rundversand;
use App\Services\Versand\Versand;
use App\Support\StandardVorlagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Circular letters and invitations: write a draft, check who gets it, send it once. */
class RundschreibenController extends Controller
{
    public function __construct(private Rundversand $rundversand) {}

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['entwurf', 'versendet'], true) ? $request->query('status') : '';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 25;
        $q = (string) $request->query('q', '');

        return Inertia::render('rundschreiben/index', [
            'eintraege' => Rundschreiben::query()
                ->when($status === 'entwurf', fn ($b) => $b->whereNull('versendet_am'))
                ->when($status === 'versendet', fn ($b) => $b->whereNotNull('versendet_am'))
                ->when($q !== '', fn ($b) => $b->where('betreff', 'like', "%{$q}%"))
                ->withCount('sendungen')
                ->orderBy('id', $dir)->paginate($proSeite)->withQueryString()
                ->through(fn (Rundschreiben $r) => [
                    'id' => $r->id,
                    'betreff' => $r->betreff,
                    'an' => $r->auswahl_name,
                    'versendet' => $r->versendet_am !== null,
                    'anzahl' => $r->sendungen_count,
                    'datum' => ($r->versendet_am ?? $r->created_at)->format('Y-m-d'),
                ]),
            'filter' => ['q' => $q, 'status' => $status, 'sort' => 'datum', 'dir' => $dir, 'pro_seite' => $proSeite],
        ]);
    }

    /** A new draft from the template, or from an earlier one, e.g. last year's invitation. */
    public function create(Request $request): Response
    {
        $von = $request->query('von') ? Rundschreiben::find((int) $request->query('von')) : null;
        $vorlage = $this->vorlagen()['de'];

        return $this->formular($request, $von?->replicate(['versendet_am', 'user_id']) ?? new Rundschreiben([...$vorlage, 'auswahl' => (string) $request->query('auswahl', Adresslisten::MITGLIEDER)]));
    }

    public function store(Request $request): RedirectResponse
    {
        $r = Rundschreiben::create([...$this->pruefe($request), 'user_id' => $request->user()->id]);

        return redirect()->route('rundschreiben.show', $r)->with('status', 'Entwurf gespeichert.');
    }

    public function show(Request $request, Rundschreiben $rundschreiben): Response
    {
        if (! $rundschreiben->versendet_am) {
            return $this->formular($request, $rundschreiben);
        }
        $sendungen = $rundschreiben->sendungen()->get(['id', 'kanal', 'status']);

        return Inertia::render('rundschreiben/show', [
            'rundschreiben' => [
                'id' => $rundschreiben->id,
                'betreff' => $rundschreiben->betreff,
                'an' => $rundschreiben->auswahl_name,
                'versendet_am' => $rundschreiben->versendet_am->format('Y-m-d'),
                'texte' => collect($rundschreiben->texte())->map(fn (array $t, string $s) => [...$t, 'sprache' => StandardVorlagen::SPRACHEN[$s], 'code' => $s])->values(),
            ],
            'stand' => $sendungen->groupBy(fn (Sendung $s) => ($s->kanal === 'email' ? 'E-Mail' : 'Post').': '.$s->statusText())
                ->map->count()->sortKeys(),
            'druck_offen' => $sendungen->contains(fn (Sendung $s) => $s->kanal === 'post' && $s->status === 'wartend'),
        ]);
    }

    public function update(Request $request, Rundschreiben $rundschreiben): RedirectResponse
    {
        $this->nurEntwurf($rundschreiben);
        $rundschreiben->update($this->pruefe($request));

        return redirect()->route('rundschreiben.show', $rundschreiben)->with('status', 'Entwurf gespeichert.');
    }

    public function destroy(Rundschreiben $rundschreiben): RedirectResponse
    {
        $this->nurEntwurf($rundschreiben);
        $rundschreiben->delete();

        return redirect()->route('rundschreiben.index')->with('status', 'Entwurf gelöscht.');
    }

    public function vorschau(Rundschreiben $rundschreiben, Dokument $dokument): HttpResponse
    {
        $o = Organisation::aktuelle();

        return response($dokument->briefe($o, $this->rundversand->beispiele($rundschreiben, $o)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="rundschreiben.pdf"',
        ]);
    }

    public function versenden(Rundschreiben $rundschreiben, Versand $versand): RedirectResponse
    {
        if ($luecken = $this->rundversand->luecken($rundschreiben)) {
            return back()->with('fehler', 'Der Text ist noch nicht fertig. Ersetze zuerst: '.implode(', ', $luecken).'.');
        }
        $u = $this->rundversand->uebersicht($rundschreiben->auswahl);
        if ($u['email'] + $u['post'] === 0) {
            return back()->with('fehler', 'In dieser Gruppe ist niemand per E-Mail oder Post erreichbar.');
        }
        $zahl = $this->rundversand->versenden($rundschreiben, $versand);
        if ($zahl === null) {
            return back()->with('fehler', 'Dieses Rundschreiben wurde schon versendet.');
        }

        return redirect()->route('rundschreiben.show', $rundschreiben)->with('status', VersandController::zusammenfassung($zahl, 'Rundschreiben'));
    }

    private function formular(Request $request, Rundschreiben $r): Response
    {
        $auswahlen = Rundversand::auswahlen();
        // A category deleted since then must be chosen anew, never silently replaced by all members.
        $auswahl = (string) $request->query('auswahl', $r->auswahl);
        $auswahl = isset($auswahlen[$auswahl]) ? $auswahl : '';

        return Inertia::render('rundschreiben/form', [
            'rundschreiben' => [
                'id' => $r->id,
                'betreff' => $r->betreff,
                'text' => $r->text,
                'uebersetzungen' => (object) ($r->uebersetzungen ?? []),
                'auswahl' => isset($auswahlen[$r->auswahl]) ? $r->auswahl : '',
            ],
            'auswahlen' => $auswahlen,
            'empfaenger' => $auswahl === '' ? null : $this->rundversand->uebersicht($auswahl),
            'sprachen' => Arr::except(StandardVorlagen::SPRACHEN, 'de'),
            'vorlagen' => Arr::except($this->vorlagen(), 'de'),
            'luecken' => $r->exists ? $this->rundversand->luecken($r) : [],
            'platzhalter' => ['anrede' => 'Passend zur Person, z.B. «Liebe Anna» oder «Sehr geehrte Frau Muster»'] + Arr::except(StandardVorlagen::PLATZHALTER_ALLGEMEIN, ['anrede', 'anrede_du']),
        ]);
    }

    /** @return array<string, array{betreff: string, text: string}> starting texts per language in the organisation's form of address */
    private function vorlagen(): array
    {
        $form = Organisation::aktuelle()->anredeform ?? 'du';

        return collect(StandardVorlagen::SPRACHEN)->map(function ($name, string $sprache) use ($form) {
            $v = Vorlage::fuer('rundschreiben', $sprache, $form);

            // Here one greeting fits both forms, so only one placeholder is shown.
            return ['betreff' => $v->betreff, 'text' => str_replace('{anrede_du}', '{anrede}', $v->text)];
        })->all();
    }

    private function pruefe(Request $request): array
    {
        $auswahlen = Rundversand::auswahlen();
        $sprachen = Arr::except(StandardVorlagen::SPRACHEN, 'de');
        $regeln = [
            'auswahl' => ['required', Rule::in(array_keys($auswahlen))],
            'betreff' => ['required', 'string', 'max:200'],
            'text' => ['required', 'string', 'max:10000'],
            'uebersetzungen' => ['nullable', 'array:'.implode(',', array_keys($sprachen))],
        ];
        $namen = ['auswahl' => 'Empfänger', 'betreff' => 'Betreff', 'text' => 'Text'];
        foreach ($sprachen as $sprache => $name) {
            $regeln["uebersetzungen.{$sprache}.betreff"] = ["required_with:uebersetzungen.{$sprache}", 'string', 'max:200'];
            $regeln["uebersetzungen.{$sprache}.text"] = ["required_with:uebersetzungen.{$sprache}", 'string', 'max:10000'];
            $namen["uebersetzungen.{$sprache}.betreff"] = "Betreff auf {$name}";
            $namen["uebersetzungen.{$sprache}.text"] = "Text auf {$name}";
            $namen["uebersetzungen.{$sprache}"] = $name;
        }
        $daten = $request->validate($regeln, [], $namen);

        return [
            ...Arr::only($daten, ['auswahl', 'betreff', 'text']),
            'uebersetzungen' => ($daten['uebersetzungen'] ?? []) ?: null,
            'auswahl_name' => $auswahlen[$daten['auswahl']],
        ];
    }

    private function nurEntwurf(Rundschreiben $r): void
    {
        abort_if($r->versendet_am !== null, 409, 'Dieses Rundschreiben ist versendet und lässt sich nicht mehr ändern.');
    }
}
