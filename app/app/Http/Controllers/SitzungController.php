<?php

namespace App\Http\Controllers;

use App\Models\Abstimmung;
use App\Models\AbstimmungZugang;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Sendung;
use App\Models\Sitzung;
use App\Models\SitzungAnhang;
use App\Models\SitzungEintrag;
use App\Models\SitzungTeilnahme;
use App\Models\Traktandum;
use App\Services\Dokument;
use App\Services\Sitzungen\Einladung;
use App\Services\Versand\Versand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Meetings with agenda, documents and the invitation. */
class SitzungController extends Controller
{
    /** Usual agenda of a Swiss association's general assembly, as a starting point. */
    public const VORSCHLAEGE = [
        'mitgliederversammlung' => [
            'Begrüssung und Wahl der Stimmenzählenden',
            'Protokoll der letzten Mitgliederversammlung',
            'Jahresbericht',
            'Jahresrechnung und Bericht der Revision',
            'Entlastung des Vorstands',
            'Budget und Mitgliederbeitrag',
            'Wahlen',
            'Anträge',
            'Verschiedenes',
        ],
        'vorstand' => ['Protokoll der letzten Sitzung', 'Pendenzen', 'Verschiedenes'],
        'andere' => [],
    ];

    public function __construct(private Einladung $einladung) {}

    public function index(): Response
    {
        $alle = Sitzung::withCount('teilnahmen')->orderBy('beginn')->get();
        $eintrag = fn (Sitzung $s) => [
            'id' => $s->id,
            'titel' => $s->titel,
            'art' => Sitzung::ARTEN[$s->art] ?? $s->art,
            'wann' => Einladung::datum($s->beginn).', '.$s->beginn->format('H:i'),
            'ort' => $s->ort,
            'eingeladen' => $s->eingeladen_am ? $s->teilnahmen_count : null,
        ];

        return Inertia::render('sitzungen/index', [
            'bevorstehend' => $alle->filter(fn (Sitzung $s) => ! $s->istVorbei())->values()->map($eintrag),
            'vergangen' => $alle->filter(fn (Sitzung $s) => $s->istVorbei())->reverse()->values()->map($eintrag),
            'offenePendenzen' => SitzungEintrag::offenePendenzen()->count(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('sitzungen/form', [
            'sitzung' => [
                'art' => 'mitgliederversammlung',
                'titel' => 'Mitgliederversammlung '.now()->year,
                'datum' => '',
                'zeit' => '19:00',
                'ort' => '',
                'hinweis' => '',
                'traktanden' => array_map(fn ($t) => ['titel' => $t, 'beschreibung' => ''], self::VORSCHLAEGE['mitgliederversammlung']),
            ],
            'arten' => Sitzung::ARTEN,
            'vorschlaege' => self::VORSCHLAEGE,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $s = DB::transaction(function () use ($request) {
            $daten = $this->validiere($request);
            $s = Sitzung::create($daten['sitzung']);
            $this->traktandenSpeichern($s, $daten['traktanden']);

            return $s;
        });

        return to_route('sitzungen.show', $s)->with('status', 'Sitzung gespeichert. Jetzt kannst du Unterlagen anhängen und einladen.');
    }

    public function show(Sitzung $sitzung): Response
    {
        $sitzung->load(['traktanden', 'anhaenge', 'teilnahmen.kontakt']);
        $sendungen = Sendung::where('art', 'einladung')->where('bezug_typ', (new SitzungTeilnahme)->getMorphClass())
            ->whereIn('bezug_id', $sitzung->teilnahmen->pluck('id'))->orderBy('id')->get()->keyBy('bezug_id');
        $teilnehmende = $sitzung->teilnahmen->sortBy(fn (SitzungTeilnahme $t) => $t->kontakt->listenname())->values()
            ->map(function (SitzungTeilnahme $t) use ($sendungen) {
                $k = $t->kontakt;
                $sendung = $sendungen->get($t->id);

                return [
                    'id' => $t->id,
                    'kontakt_id' => $k->id,
                    'name' => $k->listenname(),
                    'ort' => $k->ort,
                    'weg' => match (true) {
                        $k->istPerMailErreichbar() => 'E-Mail',
                        ! $k->keine_post && $k->hatPostadresse() => 'Post',
                        default => 'nicht erreichbar',
                    },
                    'einladung' => $sendung?->statusText(),
                    'einladung_status' => $sendung?->status,
                ];
            });

        return Inertia::render('sitzungen/form', [
            'sitzung' => [
                'id' => $sitzung->id,
                'art' => $sitzung->art,
                'titel' => $sitzung->titel,
                'datum' => $sitzung->beginn->toDateString(),
                'zeit' => $sitzung->beginn->format('H:i'),
                'ort' => (string) $sitzung->ort,
                'hinweis' => (string) $sitzung->hinweis,
                'traktanden' => $sitzung->traktanden->map(fn (Traktandum $t) => ['id' => $t->id, 'titel' => $t->titel, 'beschreibung' => (string) $t->beschreibung])->values(),
                'eingeladen_am' => $sitzung->eingeladen_am?->format('d.m.Y H:i'),
                'vorbei' => $sitzung->istVorbei(),
            ],
            'arten' => Sitzung::ARTEN,
            'vorschlaege' => self::VORSCHLAEGE,
            'anhaenge' => $sitzung->anhaenge->map(fn (SitzungAnhang $a) => ['id' => $a->id, 'dateiname' => $a->dateiname, 'groesse' => self::groesse($a->bytes)])->values(),
            'anhaenge_platz' => self::groesse(max(0, SitzungAnhang::MAX_KB_TOTAL * 1024 - (int) $sitzung->anhaenge->sum('bytes'))),
            'teilnehmende' => $teilnehmende,
            'abstimmungen' => Abstimmung::where('sitzung_id', $sitzung->id)->orderBy('id')->get()->map(fn (Abstimmung $a) => [
                'id' => $a->id, 'titel' => $a->titel, 'status' => $a->status(), 'frist' => $a->frist->format('d.m.Y H:i'),
            ]),
            'noch_einzuladen' => $teilnehmende->whereNull('einladung')->where('weg', '!=', 'nicht erreichbar')->count(),
        ]);
    }

    public function update(Request $request, Sitzung $sitzung): RedirectResponse
    {
        DB::transaction(function () use ($request, $sitzung) {
            $daten = $this->validiere($request);
            $sitzung->update($daten['sitzung']);
            $this->traktandenSpeichern($sitzung, $daten['traktanden']);
        });

        return back()->with('status', 'Sitzung gespeichert.');
    }

    public function destroy(Sitzung $sitzung): RedirectResponse
    {
        if ($sitzung->eingeladen_am) {
            return back()->with('fehler', 'Zu dieser Sitzung ging schon eine Einladung hinaus, deshalb bleibt sie erhalten.');
        }
        DB::transaction(function () use ($sitzung) {
            // One by one, so their files go as well.
            $sitzung->anhaenge->each->delete();
            $sitzung->delete();
        });

        return to_route('sitzungen.index')->with('status', 'Sitzung gelöscht.');
    }

    public function anhangHochladen(Request $request, Sitzung $sitzung): RedirectResponse
    {
        $request->validate([
            'dateien' => ['required', 'array', 'max:10'],
            'dateien.*' => ['file', 'mimetypes:'.implode(',', array_keys(SitzungAnhang::TYPEN)), 'max:'.SitzungAnhang::MAX_KB_TOTAL],
        ], [
            'dateien.required' => 'Wähle mindestens eine Datei.',
            'dateien.*.mimetypes' => 'Erlaubt sind PDF, JPG und PNG.',
            'dateien.*.max' => 'Eine Datei ist grösser als 10 MB.',
        ]);
        $neu = collect($request->file('dateien'))->sum(fn ($d) => $d->getSize());
        if ($sitzung->anhaenge()->sum('bytes') + $neu > SitzungAnhang::MAX_KB_TOTAL * 1024) {
            return back()->withErrors(['dateien' => 'Zusammen wären die Unterlagen grösser als 10 MB. Viele Mailserver nehmen so grosse Mails nicht an. Verkleinere die PDFs oder lege sie auf eure Website und verlinke sie im Hinweis.']);
        }
        DB::transaction(fn () => collect($request->file('dateien'))->each(fn ($d) => SitzungAnhang::ablegen($d, $sitzung)));

        return back()->with('status', 'Unterlagen angehängt.');
    }

    public function anhang(SitzungAnhang $anhang): StreamedResponse
    {
        return Storage::disk('local')->download($anhang->pfad, $anhang->dateiname, ['Content-Type' => $anhang->mime]);
    }

    public function anhangEntfernen(SitzungAnhang $anhang): RedirectResponse
    {
        $anhang->delete();

        return back()->with('status', 'Unterlage entfernt.');
    }

    public function mitgliederHinzufuegen(Sitzung $sitzung): RedirectResponse
    {
        $zahl = $this->einladung->mitgliederHinzufuegen($sitzung);

        return back()->with('status', $zahl ? "{$zahl} Mitglieder hinzugefügt." : 'Alle aktiven Mitglieder sind schon dabei.');
    }

    public function teilnehmendeHinzufuegen(Request $request, Sitzung $sitzung): RedirectResponse
    {
        $id = $request->validate(['kontakt_id' => ['required', 'integer']], ['kontakt_id.required' => 'Wähle einen Kontakt.'])['kontakt_id'];
        $k = Kontakt::findOrFail($id);
        $zahl = $this->einladung->hinzufuegen($sitzung, [$k->id]);

        return back()->with('status', $zahl ? "{$k->anzeigename()} hinzugefügt." : "{$k->anzeigename()} ist schon dabei.");
    }

    public function teilnahmeEntfernen(SitzungTeilnahme $teilnahme): RedirectResponse
    {
        DB::transaction(function () use ($teilnahme) {
            // A waiting invitation is no longer wanted; one already sent stays in the person's history.
            Sendung::where('bezug_typ', $teilnahme->getMorphClass())->where('bezug_id', $teilnahme->id)->where('status', 'wartend')->delete();
            $teilnahme->delete();
        });

        return back()->with('status', 'Von der Liste entfernt.');
    }

    /** Attendance at the meeting: who is there and who may vote, with the majorities for the chair. */
    public function praesenz(Sitzung $sitzung): Response
    {
        $sitzung->load('teilnahmen.kontakt');
        // Who already voted online: those questions are decided, at the meeting they vote on the rest.
        $online = AbstimmungZugang::whereNotNull('abgestimmt_am')
            ->whereIn('abstimmung_id', Abstimmung::where('sitzung_id', $sitzung->id)->select('id'))
            ->pluck('kontakt_id')->flip();

        return Inertia::render('sitzungen/praesenz', [
            'sitzung' => ['id' => $sitzung->id, 'titel' => $sitzung->titel, 'wann' => Einladung::datum($sitzung->beginn).', '.$sitzung->beginn->format('H:i')],
            'personen' => $sitzung->teilnahmen->sortBy(fn (SitzungTeilnahme $t) => $t->kontakt->listenname())->values()->map(fn (SitzungTeilnahme $t) => [
                'id' => $t->id,
                'name' => $t->kontakt->listenname(),
                'ort' => $t->kontakt->ort,
                'anwesend' => $t->anwesend,
                'stimmberechtigt' => $t->stimmberechtigt,
                'online' => $online->has($t->kontakt_id),
            ]),
            'zahlen' => Einladung::praesenz($sitzung),
            'online_anwesend' => $sitzung->teilnahmen->where('anwesend', true)->filter(fn (SitzungTeilnahme $t) => $online->has($t->kontakt_id))->count(),
        ]);
    }

    public function teilnahmeAendern(Request $request, SitzungTeilnahme $teilnahme): RedirectResponse
    {
        $teilnahme->update($request->validate(['anwesend' => ['sometimes', 'boolean'], 'stimmberechtigt' => ['sometimes', 'boolean']]));

        return back();
    }

    /** Somebody turns up: on the list already, or added now, and marked present. */
    public function anwesendHinzufuegen(Request $request, Sitzung $sitzung): RedirectResponse
    {
        $id = $request->validate(['kontakt_id' => ['required', 'integer']], ['kontakt_id.required' => 'Wähle einen Kontakt.'])['kontakt_id'];
        $k = Kontakt::findOrFail($id);
        $vorhanden = $sitzung->teilnahmen()->where('kontakt_id', $k->id)->first();
        $vorhanden ? $vorhanden->update(['anwesend' => true]) : $this->einladung->hinzufuegen($sitzung, [$k->id], anwesend: true);

        return back()->with('status', "{$k->anzeigename()} ist anwesend.");
    }

    public function vorschau(Sitzung $sitzung, Dokument $dokument): HttpResponse
    {
        $o = Organisation::aktuelle();
        // The first person on the list, or a sample person when nobody is invited yet.
        $t = $sitzung->teilnahmen()->with('kontakt')->first()
            ?? (new SitzungTeilnahme)->setRelation('kontakt', new Kontakt(['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster', 'strasse' => 'Musterweg 1', 'plz' => '3000', 'ort' => 'Bern', 'land' => 'CH']));
        $t->setRelation('sitzung', $sitzung);

        return response($dokument->briefe($o, [$this->einladung->brief($t, $o)]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="einladung-vorschau.pdf"',
        ]);
    }

    public function einladen(Sitzung $sitzung, Versand $versand): RedirectResponse
    {
        if ($sitzung->istVorbei()) {
            return back()->with('fehler', 'Die Sitzung hat bereits stattgefunden.');
        }
        if ($sitzung->teilnahmen()->doesntExist()) {
            return back()->with('fehler', 'Noch niemand ist eingeladen. Füge zuerst Mitglieder oder Kontakte hinzu.');
        }
        $zahl = $this->einladung->vorbereiten($sitzung, $versand);

        return back()->with('status', VersandController::zusammenfassung($zahl, 'Einladungen'));
    }

    private function validiere(Request $request): array
    {
        $daten = $request->validate([
            'art' => ['required', Rule::in(array_keys(Sitzung::ARTEN))],
            'titel' => ['required', 'string', 'max:150'],
            'datum' => ['required', 'date_format:Y-m-d'],
            'zeit' => ['required', 'date_format:H:i'],
            'ort' => ['nullable', 'string', 'max:200'],
            'hinweis' => ['nullable', 'string', 'max:2000'],
            'traktanden' => ['array', 'max:50'],
            'traktanden.*.id' => ['nullable', 'integer'],
            'traktanden.*.titel' => ['required', 'string', 'max:200'],
            'traktanden.*.beschreibung' => ['nullable', 'string', 'max:1000'],
        ], [
            'titel.required' => 'Gib der Sitzung einen Titel.',
            'datum.required' => 'Gib das Datum an.',
            'zeit.required' => 'Gib die Zeit an.',
            'zeit.date_format' => 'Gib die Zeit als Stunden und Minuten an, z.B. 19:30.',
            'traktanden.*.titel.required' => 'Jedes Traktandum braucht einen Titel. Leere bitte entfernen.',
        ]);

        return [
            'sitzung' => [
                'art' => $daten['art'],
                'titel' => $daten['titel'],
                'beginn' => Carbon::createFromFormat('Y-m-d H:i', $daten['datum'].' '.$daten['zeit']),
                'ort' => $daten['ort'] ?? null,
                'hinweis' => $daten['hinweis'] ?? null,
            ],
            'traktanden' => $daten['traktanden'] ?? [],
        ];
    }

    /** The agenda is saved as a whole, in the order of the form. */
    private function traktandenSpeichern(Sitzung $s, array $traktanden): void
    {
        // Items keep their id, so entries of the minutes stay with their item when the order changes.
        $bisher = $s->traktanden()->get()->keyBy('id');
        $behalten = [];
        foreach (array_values($traktanden) as $i => $t) {
            $werte = ['position' => $i + 1, 'titel' => $t['titel'], 'beschreibung' => filled($t['beschreibung'] ?? null) ? $t['beschreibung'] : null];
            $vorhanden = isset($t['id']) ? $bisher->get((int) $t['id']) : null;
            if ($vorhanden) {
                $vorhanden->update($werte);
            } else {
                $vorhanden = Traktandum::create(['sitzung_id' => $s->id, ...$werte]);
            }
            $behalten[] = $vorhanden->id;
        }
        $s->traktanden()->whereNotIn('id', $behalten)->delete();
        $s->unsetRelation('traktanden');
    }

    private static function groesse(int $bytes): string
    {
        return $bytes >= 1024 * 1024 ? number_format($bytes / 1024 / 1024, 1, '.', '').' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }
}
