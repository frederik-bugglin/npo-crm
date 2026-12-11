<?php

namespace App\Http\Controllers;

use App\Models\Anrede;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Beziehungsart;
use App\Models\Haushalt;
use App\Models\Kasse;
use App\Models\Kategorie;
use App\Models\Kontakt;
use App\Models\KontaktEmail;
use App\Models\Kostenstelle;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\Verlaufseintrag;
use App\Rules\Postleitzahl;
use App\Services\Kalender\Jahreskalender;
use App\Services\Kontakte\Verlauf;
use App\Services\Versand\Versand;
use App\Support\Betrag;
use App\Support\Iban;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class KontaktController extends Controller
{
    /**
     * Latest payment per contact (donation or membership fee), shown in the contact list.
     *
     * @param  list<int>  $ids
     * @return array<int, array{datum: string, betrag: string}>
     */
    private function letzteZahlungen(array $ids): array
    {
        $spenden = Spende::gueltig()->whereIn('kontakt_id', $ids)->get(['kontakt_id', 'datum', 'betrag_rappen']);
        $beitraege = Beitragszahlung::whereNull('beitragszahlungen.storniert_am')
            ->join('beitragsrechnungen', 'beitragsrechnungen.id', '=', 'beitragszahlungen.beitragsrechnung_id')
            ->whereIn('beitragsrechnungen.kontakt_id', $ids)
            ->get(['beitragsrechnungen.kontakt_id', 'beitragszahlungen.datum', 'beitragszahlungen.betrag_rappen']);

        return $spenden->concat($beitraege)->groupBy('kontakt_id')
            ->map(function ($zahlungen) {
                $letzte = $zahlungen->sortBy(fn ($z) => Carbon::parse($z->datum)->getTimestamp())->last();

                return ['datum' => Carbon::parse($letzte->datum)->format('Y-m-d'), 'betrag' => Betrag::formatiere($letzte->betrag_rappen)];
            })->all();
    }

    public function index(Request $request): Response
    {
        $sort = in_array($request->query('sort'), ['name', 'ort', 'erfasst', 'geaendert'], true) ? $request->query('sort') : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 25;
        $heute = today();
        $typ = $request->query('mitgliedschaft');

        $kontakte = Kontakt::query()
            ->suche($request->query('q'))
            ->when($request->query('typ'), fn ($q, $t) => $q->where('typ', $t))
            ->when($request->query('land'), fn ($q, $l) => $q->where('land', $l))
            ->when($request->query('kategorie'), fn ($q, $id) => $q->whereHas('kategorien', fn ($k) => $k->whereKey($id)))
            ->when($typ === 'keine', fn ($q) => $q->whereDoesntHave('mitgliedschaften', fn ($m) => $m->aktivAm($heute)))
            ->when($typ === 'aktiv', fn ($q) => $q->whereHas('mitgliedschaften', fn ($m) => $m->aktivAm($heute)))
            ->when($typ && ! in_array($typ, ['aktiv', 'keine'], true), fn ($q) => $q->whereHas('mitgliedschaften', fn ($m) => $m->aktivAm($heute)->where('mitgliedschaftstyp_id', $typ)))
            ->with(['kategorien:id,name', 'mitgliedschaften' => fn ($m) => $m->aktivAm($heute)->with('typ:id,name')])
            ->when($sort === 'name', fn ($q) => $q->orderByRaw("COALESCE(nachname, firma) {$dir}")->orderBy('vorname', $dir))
            ->when($sort === 'ort', fn ($q) => $q->orderBy('ort', $dir))
            ->when($sort === 'erfasst', fn ($q) => $q->orderBy('created_at', $dir))
            ->when($sort === 'geaendert', fn ($q) => $q->orderBy('updated_at', $dir))
            ->orderBy('id')
            ->paginate($proSeite)
            ->withQueryString()
            ->through(fn (Kontakt $k) => [
                'id' => $k->id,
                'name' => $k->listenname(),
                'typ' => $k->typ,
                'email' => $k->email,
                'plz' => $k->plz,
                'ort' => $k->ort,
                'land' => $k->land,
                'mitgliedschaft' => $k->mitgliedschaften->first()?->typ?->name,
                'seit' => $k->mitgliedschaften->first()?->beginn?->format('Y-m-d'),
                'kategorien' => $k->kategorien->sortBy('name')->pluck('name')->values(),
                'erfasst' => $k->created_at?->format('Y-m-d'),
                'geaendert' => $k->updated_at?->format('Y-m-d'),
            ]);
        $letzte = $this->letzteZahlungen($kontakte->getCollection()->pluck('id')->all());
        $kontakte->through(fn (array $k) => [...$k, 'letzte_zahlung' => $letzte[$k['id']] ?? null]);

        $naechster = collect(app(Jahreskalender::class)->uebersicht())->firstWhere('status', '!=', 'erledigt');

        return Inertia::render('kontakte/index', [
            'kontakte' => $kontakte,
            'naechster' => $naechster ? ['titel' => $naechster['titel'], 'monat' => $naechster['monat'], 'faellig' => $naechster['status'] === 'faellig'] : null,
            'filter' => [
                'q' => $request->query('q', ''),
                'typ' => $request->query('typ', ''),
                'mitgliedschaft' => (string) $request->query('mitgliedschaft', ''),
                'land' => $request->query('land', ''),
                'kategorie' => (string) $request->query('kategorie', ''),
                'sort' => $sort,
                'dir' => $dir,
                'pro_seite' => $proSeite,
            ],
            'optionen' => [
                'typen' => Kontakt::TYPEN,
                'laender' => Kontakt::LAENDER,
                'mitgliedschaften' => ['aktiv' => 'Alle aktiven Mitglieder', 'keine' => 'Ohne Mitgliedschaft'] + Mitgliedschaftstyp::optionen(false),
                'kategorien' => Kategorie::optionen(),
            ],
        ]);
    }

    /** Small JSON search for pickers (relationships, merge). */
    public function suche(Request $request): JsonResponse
    {
        $treffer = Kontakt::query()->suche($request->query('q'))
            ->when($request->query('ohne'), fn ($q, $id) => $q->whereKeyNot($id))
            ->orderByRaw('COALESCE(nachname, firma)')->limit(10)->get()
            ->map(fn (Kontakt $k) => ['id' => $k->id, 'name' => $k->listenname(), 'ort' => $k->ort]);

        return response()->json($treffer);
    }

    public function create(Request $request): Response
    {
        return $this->formular(new Kontakt(['typ' => $request->query('typ') === 'organisation' ? 'organisation' : 'person', 'land' => 'CH', 'sprache' => 'de']));
    }

    public function edit(Kontakt $kontakt): Response
    {
        return $this->formular($kontakt);
    }

    public function store(Request $request): RedirectResponse
    {
        $daten = $this->validiere($request);
        $kontakt = DB::transaction(function () use ($daten, $request) {
            $kontakt = Kontakt::create($daten);
            $kontakt->kategorien()->sync($request->input('kategorien', []));

            return $kontakt;
        });

        return to_route('kontakte.edit', $kontakt)->with('status', 'Kontakt erfasst. Mitgliedschaft und Bankverbindung kannst du unten ergänzen.');
    }

    public function update(Request $request, Kontakt $kontakt, Versand $versand): RedirectResponse
    {
        $daten = $this->validiere($request);
        $neueAdresse = filled($daten['email'] ?? null) && mb_strtolower((string) $daten['email']) !== mb_strtolower((string) $kontakt->email);
        if ($neueAdresse) {
            // A new address has not bounced yet, whatever the form still says about the old one.
            $daten['email_ungueltig'] = false;
        }
        $wieder = DB::transaction(function () use ($kontakt, $daten, $neueAdresse, $versand, $request) {
            $kontakt->update($daten);
            $kontakt->kategorien()->sync($request->input('kategorien', []));
            if ($neueAdresse) {
                // A further address that just became the main one is not listed twice.
                $kontakt->emails()->where('email', mb_strtolower(trim((string) $daten['email'])))->delete();
            }

            return $neueAdresse ? $versand->nachEmailKorrektur($kontakt) : 0;
        });

        return back()->with('status', 'Kontakt gespeichert.'.match (true) {
            $wieder === 1 => ' 1 Brief geht jetzt per E-Mail an die neue Adresse.',
            $wieder > 1 => " {$wieder} Briefe gehen jetzt per E-Mail an die neue Adresse.",
            default => '',
        });
    }

    public function destroy(Kontakt $kontakt): RedirectResponse
    {
        if ($kontakt->hatFinanzdaten()) {
            return back()->with('fehler', 'Dieser Kontakt hat Spenden oder Beiträge. Sie müssen für die Buchhaltung erhalten bleiben, deshalb lässt er sich nicht löschen. Doppelt erfasst? Dann zusammenführen.');
        }
        // Letters are correspondence of this person only; they go with the contact.
        DB::transaction(function () use ($kontakt) {
            Sendung::where('kontakt_id', $kontakt->id)->delete();
            // Notes and their audit entries hold what was said; they go with the person.
            Verlaufseintrag::spurlosEntfernen($kontakt->id);
            $kontakt->delete();
        });

        return to_route('kontakte.index')->with('status', 'Kontakt gelöscht.');
    }

    private function formular(Kontakt $kontakt): Response
    {
        $arten = Beziehungsart::optionen();
        $kontakt->loadMissing(['kategorien:id', 'mitgliedschaften.typ', 'bankverbindungen', 'emails', 'beziehungen.bezogenerKontakt', 'beziehungenZuMir.kontakt', 'haushalt.mitglieder']);
        $heute = today();

        return Inertia::render('kontakte/form', [
            'kontakt' => [
                ...$kontakt->only(Kontakt::FELDER),
                'id' => $kontakt->id,
                'geburtsdatum' => $kontakt->geburtsdatum?->format('Y-m-d'),
                'name' => $kontakt->exists ? $kontakt->anzeigename() : null,
                'hat_finanzdaten' => $kontakt->exists && $kontakt->hatFinanzdaten(),
                'anonymisiert' => $kontakt->anonymisiert_am?->format('Y-m-d'),
                'kategorien' => $kontakt->kategorien->pluck('id')->map(fn ($id) => (string) $id)->values(),
                ...$this->stand($kontakt),
            ],
            'mitgliedschaften' => $kontakt->mitgliedschaften->sortByDesc('beginn')->values()->map(fn (Mitgliedschaft $m) => [
                'id' => $m->id,
                'typ' => $m->typ?->name,
                'mitgliedschaftstyp_id' => $m->mitgliedschaftstyp_id,
                'beitrag' => $m->beitrag_rappen !== null ? $m->beitrag_rappen / 100 : null,
                'beitrag_effektiv' => $m->beitragRappen() / 100,
                'beginn' => $m->beginn->format('Y-m-d'),
                'ende' => $m->ende?->format('Y-m-d'),
                'aktiv' => $m->istAktivAm($heute),
            ]),
            'emails' => $kontakt->emails->map(fn ($e) => ['id' => $e->id, 'email' => $e->email, 'art' => KontaktEmail::ARTEN[$e->art] ?? $e->art]),
            'emailArten' => KontaktEmail::ARTEN,
            'bankverbindungen' => $kontakt->bankverbindungen->map(fn ($b) => ['id' => $b->id, 'iban' => Iban::formatiere($b->iban), 'inhaber' => $b->inhaber]),
            'beziehungen' => [
                ...$kontakt->beziehungen->map(fn ($b) => ['id' => $b->id, 'art' => $arten[$b->art] ?? $b->art, 'kontakt_id' => $b->bezogener_kontakt_id, 'name' => $b->bezogenerKontakt?->anzeigename(), 'richtung' => 'von']),
                ...$kontakt->beziehungenZuMir->map(fn ($b) => ['id' => $b->id, 'art' => $arten[$b->art] ?? $b->art, 'kontakt_id' => $b->kontakt_id, 'name' => $b->kontakt?->anzeigename(), 'richtung' => 'zu']),
            ],
            'spenden' => $kontakt->exists ? $kontakt->spenden()->with('kostenstelle')->orderByDesc('datum')->orderByDesc('id')->limit(100)->get()->map(fn (Spende $sp) => [
                'id' => $sp->id,
                'datum' => $sp->datum->format('Y-m-d'),
                'betrag' => Betrag::formatiere($sp->betrag_rappen),
                'art' => Spende::ZAHLUNGSARTEN[$sp->zahlungsart] ?? $sp->zahlungsart,
                'zweck' => $sp->zweck,
                'vermerk' => $sp->vermerk,
                'manuell' => $sp->herkunft !== 'bank',
                'bankbuchung_id' => $sp->bankbuchung_id,
                'storniert' => $sp->storniert_am !== null,
                'kostenstelle' => $sp->kostenstelle?->bezeichnung(),
            ]) : [],
            'beitraege' => $kontakt->exists ? $kontakt->beitragsrechnungen()->orderByDesc('jahr')->limit(20)->get()->map(fn (Beitragsrechnung $r) => [
                'id' => $r->id,
                'jahr' => $r->jahr,
                'betrag' => Betrag::formatiere($r->betrag_rappen),
                'status' => $r->status,
                'statusText' => Beitragsrechnung::STATUS[$r->status],
                'offen' => Betrag::formatiere($r->offenRappen()),
            ]) : [],
            'guthaben' => $kontakt->exists ? Betrag::formatiere((int) $kontakt->guthaben()->verfuegbar()->sum('betrag_rappen')) : '0.00',
            'verlauf' => $kontakt->exists ? app(Verlauf::class)->fuer($kontakt, auth()->user()) : [],
            'haushalt' => $kontakt->haushalt ? [
                'id' => $kontakt->haushalt->id,
                'name' => $kontakt->haushalt->name,
                'mitglieder' => $kontakt->haushalt->mitglieder->where('id', '!=', $kontakt->id)->values()->map(fn ($k) => ['id' => $k->id, 'name' => $k->anzeigename()]),
            ] : null,
            'optionen' => [
                'typen' => Kontakt::TYPEN,
                'anreden' => Anrede::optionen(),
                'laender' => Kontakt::LAENDER,
                'sprachen' => Kontakt::SPRACHEN,
                'anredeformen' => Kontakt::ANREDEFORMEN,
                'anredeformStandard' => Kontakt::ANREDEFORMEN[Organisation::aktuelle()->anredeform] ?? 'du',
                'mitgliedschaftstypen' => Mitgliedschaftstyp::optionen(),
                'beziehungsarten' => $arten,
                'kategorien' => Kategorie::optionen(),
                'zahlungsarten' => collect(Spende::ZAHLUNGSARTEN)->except('bank')->all(),
                'kassen' => Kasse::optionen(),
                'kostenstellen' => Kostenstelle::where('aktiv', true)->orderBy('nummer')->orderBy('name')->get()
                    ->mapWithKeys(fn (Kostenstelle $k) => [(string) $k->id => $k->bezeichnung()])->all(),
                'haushalte' => Haushalt::orderBy('name')->pluck('name', 'id'),
                'verlaufArten' => Verlaufseintrag::ARTEN,
                'verlaufGruppen' => Verlauf::GRUPPEN,
            ],
        ]);
    }

    /** When the contact was created and last changed, and by whom, as far as the audit trail knows. */
    private function stand(Kontakt $kontakt): array
    {
        if (! $kontakt->exists) {
            return [];
        }
        $eintraege = Protokoll::with('user:id,name')->where('objekt_typ', 'Kontakt')->where('objekt_id', $kontakt->id);
        $erstellt = (clone $eintraege)->where('aktion', 'erstellt')->oldest('id')->first();
        $letzte = (clone $eintraege)->where('aktion', '!=', 'erstellt')->latest('id')->first();

        return [
            'erfasst' => $kontakt->created_at?->format('d.m.Y'),
            'erfasstVon' => $erstellt?->user?->name,
            'geaendert' => $kontakt->updated_at && $kontakt->updated_at->ne($kontakt->created_at) ? $kontakt->updated_at->format('d.m.Y, H:i') : null,
            'geaendertVon' => $letzte?->user?->name,
        ];
    }

    private function validiere(Request $request): array
    {
        $daten = $request->validate([
            'typ' => ['required', Rule::in(array_keys(Kontakt::TYPEN))],
            'anrede' => ['nullable', Rule::in(array_keys(Anrede::optionen()))],
            'titel' => ['nullable', 'string', 'max:40'],
            'vorname' => ['nullable', 'string', 'max:100'],
            'nachname' => ['nullable', 'required_if:typ,person', 'string', 'max:100'],
            'firma' => ['nullable', 'required_if:typ,organisation', 'string', 'max:255'],
            'adresszusatz' => ['nullable', 'string', 'max:255'],
            'strasse' => ['nullable', 'string', 'max:255'],
            'postfach' => ['nullable', 'string', 'max:40'],
            'plz' => ['nullable', new Postleitzahl($request->input('land', 'CH'))],
            'ort' => ['nullable', 'string', 'max:255'],
            'land' => ['required', Rule::in(array_keys(Kontakt::LAENDER))],
            'email' => ['nullable', 'email', 'max:255'],
            'telefon' => ['nullable', 'string', 'max:40'],
            'sprache' => ['required', Rule::in(array_keys(Kontakt::SPRACHEN))],
            'anredeform' => ['nullable', Rule::in(array_keys(Kontakt::ANREDEFORMEN))],
            'geburtsdatum' => ['nullable', 'date', 'before:today'],
            'haushalt_id' => ['nullable', Rule::exists('haushalte', 'id')->where('organisation_id', $request->user()->organisation_id)],
            'haushalt_neu' => ['nullable', 'string', 'max:255'],
            'keine_post' => ['boolean'],
            'keine_mail' => ['boolean'],
            'email_ungueltig' => ['boolean'],
            'adresse_ungueltig' => ['boolean'],
            'notiz' => ['nullable', 'string', 'max:5000'],
            'kategorien' => ['nullable', 'array'],
            'kategorien.*' => ['integer', Rule::exists('kategorien', 'id')->where('organisation_id', $request->user()->organisation_id)],
        ], [
            'nachname.required_if' => 'Nachname ist ein Pflichtfeld.',
            'firma.required_if' => 'Name der Organisation ist ein Pflichtfeld.',
        ], [
            'firma' => 'Name der Organisation',
            'geburtsdatum' => 'Geburtsdatum',
            'telefon' => 'Telefon',
            'postfach' => 'Postfach',
            'adresszusatz' => 'Adresszusatz',
        ]);

        // A new household is created on the fly from its name, so the form needs no second step.
        if (filled($daten['haushalt_neu'] ?? null)) {
            $daten['haushalt_id'] = Haushalt::create(['name' => $daten['haushalt_neu']])->id;
        }
        unset($daten['haushalt_neu'], $daten['kategorien']);

        if ($daten['typ'] === 'organisation') {
            $daten['anrede'] = null;
        }

        return $daten;
    }
}
