<?php

namespace App\Http\Controllers;

use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Kontakt;
use App\Models\Spende;
use App\Services\OnlineSpenden\OnlineSpenden;
use App\Services\Zahlungen\Zuordnung;
use App\Support\Betrag;
use App\Support\Iban;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Bank statement import, the review list and the decision on each entry. */
class ZahlungController extends Controller
{
    public function __construct(private Zuordnung $zuordnung) {}

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), Bankbuchung::STATUS) ? $request->query('status') : 'vorgeschlagen';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 25;
        $q = trim((string) $request->query('q'));

        $buchungen = Bankbuchung::query()
            ->where('status', $status)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('gegenpartei_name', 'like', "%{$q}%")->orWhere('mitteilung', 'like', "%{$q}%")->orWhere('referenz', 'like', '%'.str_replace(' ', '', $q).'%')))
            ->with('kontakt')
            ->orderBy('valuta', $dir)->orderBy('id', $dir)
            ->paginate($proSeite)->withQueryString()
            ->through(fn (Bankbuchung $b) => [
                'id' => $b->id,
                'valuta' => $b->valuta->format('Y-m-d'),
                'betrag' => ($b->istGutschrift() ? '' : '−').Betrag::formatiere($b->betrag_rappen),
                'gegenpartei' => $b->gegenpartei_name ?? 'Unbekannt',
                'kontakt' => $b->kontakt?->anzeigename(),
                'hinweis' => $b->hinweis,
                'mitteilung' => $b->mitteilung,
            ]);

        return Inertia::render('zahlungen/index', [
            'buchungen' => $buchungen,
            'filter' => ['q' => $q, 'status' => $status, 'sort' => 'valuta', 'dir' => $dir, 'pro_seite' => $proSeite],
            'optionen' => ['status' => Bankbuchung::STATUS],
            'anzahlPruefen' => Bankbuchung::pruefliste()->count(),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['datei' => ['required', 'file', 'max:20480']], ['datei.required' => 'Wähle eine camt-Datei aus.']);
        $datei = $request->file('datei');
        try {
            $import = $this->zuordnung->importiere((string) file_get_contents($datei->getRealPath()), $datei->getClientOriginalName(), $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['datei' => $e->getMessage()]);
        }
        $teile = ["{$import->anzahl_neu} neue Buchungen"];
        if ($import->anzahl_automatisch) {
            $teile[] = "{$import->anzahl_automatisch} automatisch zugeordnet";
        }
        if ($import->anzahl_bekannt) {
            $teile[] = "{$import->anzahl_bekannt} schon importiert und übersprungen";
        }
        if ($sammel = app(OnlineSpenden::class)->gleicheSammelgutschriftenAb()) {
            $teile[] = "{$sammel} Sammelgutschriften von Zahlungsanbietern erkannt";
        }

        return to_route('zahlungen.index')->with('status', 'Kontoauszug eingelesen: '.implode(', ', $teile).'.');
    }

    public function show(Bankbuchung $buchung): Response
    {
        $buchung->load(['kontakt', 'spenden', 'beitragszahlungen.beitragsrechnung', 'guthaben', 'aufgehobenDurch']);
        $vorschlag = $buchung->vorschlag ?? [];

        return Inertia::render('zahlungen/show', [
            'buchung' => [
                'id' => $buchung->id,
                'status' => $buchung->status,
                'status_text' => Bankbuchung::STATUS[$buchung->status],
                'gutschrift' => $buchung->istGutschrift(),
                'rueckbuchung' => $buchung->ist_rueckbuchung,
                'betrag' => Betrag::formatiere($buchung->betrag_rappen),
                'waehrung' => $buchung->waehrung,
                'valuta' => $buchung->valuta->format('Y-m-d'),
                'gegenpartei' => $buchung->gegenpartei_name,
                'adresse' => $buchung->gegenpartei_adresse,
                'iban' => $buchung->gegenpartei_iban ? Iban::formatiere($buchung->gegenpartei_iban) : null,
                'referenz' => $buchung->referenz,
                'mitteilung' => $buchung->mitteilung,
                'hinweis' => $buchung->hinweis,
                'kontakt' => $buchung->kontakt ? ['id' => $buchung->kontakt->id, 'name' => $buchung->kontakt->anzeigename()] : null,
                'aufgehoben_durch' => $buchung->aufgehobenDurch ? ['id' => $buchung->aufgehobenDurch->id, 'text' => $buchung->aufgehobenDurch->protokollBezeichnung()] : null,
                'ergebnis' => [
                    ...$buchung->beitragszahlungen->map(fn ($z) => 'Beitrag '.$z->beitragsrechnung->jahr.': CHF '.Betrag::formatiere($z->betrag_rappen)),
                    ...$buchung->spenden->map(fn (Spende $s) => 'Spende: CHF '.Betrag::formatiere($s->betrag_rappen).($s->storniert_am ? ' (rückgebucht)' : '')),
                    ...$buchung->guthaben->map(fn ($g) => 'Guthaben: CHF '.Betrag::formatiere($g->betrag_rappen).($g->storniert_am ? ' (rückgebucht)' : '')),
                ],
            ],
            'vorschlag' => [
                'beitrag' => isset($vorschlag['beitrag']) ? Betrag::formatiere($vorschlag['beitrag']) : '',
                'beitragsrechnung_id' => $vorschlag['beitragsrechnung_id'] ?? null,
                'spende' => isset($vorschlag['spende']) ? Betrag::formatiere($vorschlag['spende']) : '',
                'guthaben' => isset($vorschlag['guthaben']) ? Betrag::formatiere($vorschlag['guthaben']) : '',
            ],
            'kandidaten' => $buchung->istGutschrift() ? [] : $this->kandidatenFuerRueckbuchung($buchung),
            // A credit may be a provider's payout of online donations; matching amounts first.
            'auszahlungen' => $buchung->istGutschrift() && $buchung->status === 'vorgeschlagen'
                ? app(OnlineSpenden::class)->offeneAuszahlungen()->sortBy(fn ($a) => $a['netto'] === $buchung->betrag_rappen ? 0 : 1)->values()
                    ->map(fn ($a) => OnlineSpendeController::auszahlung($a))
                : [],
        ]);
    }

    /** Open invoices of a contact, for splitting a payment in the review list. */
    public function offeneBeitraege(Kontakt $kontakt): JsonResponse
    {
        return response()->json(Beitragsrechnung::offen()->where('kontakt_id', $kontakt->id)->orderBy('jahr')->get()
            ->map(fn (Beitragsrechnung $r) => ['id' => $r->id, 'text' => "Beitrag {$r->jahr}, offen CHF ".Betrag::formatiere($r->offenRappen()), 'offen' => Betrag::formatiere($r->offenRappen())]));
    }

    public function bestaetigen(Request $request, Bankbuchung $buchung): RedirectResponse
    {
        abort_unless($buchung->istGutschrift(), 422);
        $daten = $request->validate([
            'kontakt_id' => ['required', 'integer', Rule::exists('kontakte', 'id')->where('organisation_id', $buchung->organisation_id)],
            'beitrag' => ['nullable', 'string', 'max:20'],
            'beitragsrechnung_id' => ['nullable', 'integer'],
            'spende' => ['nullable', 'string', 'max:20'],
            'guthaben' => ['nullable', 'string', 'max:20'],
            'zweck' => ['nullable', 'string', 'max:100'],
        ], ['kontakt_id.required' => 'Wähle einen Kontakt.']);

        $teile = [];
        foreach (['beitrag', 'spende', 'guthaben'] as $k) {
            $wert = filled($daten[$k] ?? null) ? Betrag::lies($daten[$k]) : 0;
            if ($wert === null || $wert < 0) {
                return back()->withErrors([$k => 'Ungültiger Betrag.']);
            }
            $teile[$k] = $wert;
        }
        if (array_sum($teile) !== $buchung->betrag_rappen) {
            return back()->withErrors(['spende' => 'Beitrag, Spende und Guthaben müssen zusammen CHF '.Betrag::formatiere($buchung->betrag_rappen).' ergeben.']);
        }
        if ($teile['beitrag'] > 0) {
            $rechnung = Beitragsrechnung::offen()->where('kontakt_id', $daten['kontakt_id'])->find($daten['beitragsrechnung_id'] ?? 0);
            if (! $rechnung) {
                return back()->withErrors(['beitragsrechnung_id' => 'Wähle die offene Beitragsrechnung.']);
            }
            // Confirming again: the payment of this entry itself does not count as already paid.
            $offen = $rechnung->offenRappen() + (int) $buchung->beitragszahlungen()->where('beitragsrechnung_id', $rechnung->id)->sum('betrag_rappen');
            if ($teile['beitrag'] > $offen) {
                return back()->withErrors(['beitrag' => 'Offen sind nur CHF '.Betrag::formatiere($offen).'. Den Rest als Spende oder Guthaben erfassen.']);
            }
            $teile['beitragsrechnung_id'] = $rechnung->id;
        }
        $teile['zweck'] = $daten['zweck'] ?? null;

        try {
            $this->zuordnung->bestaetige($buchung, Kontakt::findOrFail($daten['kontakt_id']), $teile);
        } catch (RuntimeException $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return $this->weiter('Zahlung zugeordnet.');
    }

    public function ignorieren(Bankbuchung $buchung): RedirectResponse
    {
        try {
            $this->zuordnung->ignoriere($buchung);
        } catch (RuntimeException $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return $this->weiter('Buchung ohne Zuordnung abgelegt.');
    }

    public function aufheben(Bankbuchung $buchung): RedirectResponse
    {
        abort_if($buchung->aufgehoben_durch_id || ($buchung->status === 'bestaetigt' && ! $buchung->istGutschrift()), 422);
        try {
            $this->zuordnung->zurueckZurPruefung($buchung);
        } catch (RuntimeException $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return back()->with('status', 'Zuordnung aufgehoben. Die Buchung steht wieder in der Prüfliste.');
    }

    public function rueckbuchen(Request $request, Bankbuchung $buchung): RedirectResponse
    {
        $request->validate(['original_id' => ['required', 'integer']], ['original_id.required' => 'Wähle die ursprüngliche Gutschrift.']);
        $original = Bankbuchung::whereIn('status', ['automatisch', 'bestaetigt'])->whereNull('aufgehoben_durch_id')->findOrFail($request->integer('original_id'));
        try {
            $this->zuordnung->rueckbuchung($buchung, $original);
        } catch (RuntimeException $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return $this->weiter('Rückbuchung verbucht. Die ursprüngliche Zahlung zählt nicht mehr.');
    }

    public function sammelgutschrift(Request $request, Bankbuchung $buchung, OnlineSpenden $online): RedirectResponse
    {
        $gruppe = $request->validate(['gruppe' => ['required', 'string']], ['gruppe.required' => 'Wähle die Auszahlung.'])['gruppe'];
        try {
            $online->ordneSammelgutschriftZu($buchung, $gruppe);
        } catch (RuntimeException $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return $this->weiter('Sammelgutschrift zugeordnet.');
    }

    /** New contact from the payer's details, then back to the entry with this contact chosen. */
    public function kontaktAnlegen(Bankbuchung $buchung): RedirectResponse
    {
        $name = trim((string) $buchung->gegenpartei_name);
        abort_if($name === '', 422);
        [$strasse, $plz, $ort] = $this->zerlegeAdresse($buchung->gegenpartei_adresse);
        $teile = preg_split('/\s+/u', $name);
        // Bank names are "Firstname Lastname" or a company; anything with a legal form becomes an organisation.
        $istFirma = (bool) preg_match('/\b(AG|GmbH|Stiftung|Verein|Genossenschaft|SA|Sàrl|Sarl|KlG|Kirchgemeinde|Gemeinde)\b/iu', $name) || count($teile) === 1;
        $kontakt = DB::transaction(fn () => Kontakt::create($istFirma
            ? ['typ' => 'organisation', 'firma' => $name, 'strasse' => $strasse, 'plz' => $plz, 'ort' => $ort, 'land' => 'CH', 'sprache' => 'de']
            : ['typ' => 'person', 'vorname' => implode(' ', array_slice($teile, 0, -1)), 'nachname' => end($teile), 'strasse' => $strasse, 'plz' => $plz, 'ort' => $ort, 'land' => 'CH', 'sprache' => 'de']));
        $buchung->update(['kontakt_id' => $kontakt->id, 'hinweis' => 'Neu angelegter Kontakt, bitte zuordnen.']);

        return back()->with('status', "Kontakt «{$kontakt->anzeigename()}» angelegt. Prüfe die Angaben später im Kontakt.");
    }

    private function zerlegeAdresse(?string $adresse): array
    {
        $teile = array_map('trim', explode(',', (string) $adresse));
        $strasse = null;
        $plz = null;
        $ort = null;
        foreach ($teile as $teil) {
            if (preg_match('/^(\d{4,5})\s+(.+)$/u', $teil, $m)) {
                [$plz, $ort] = [$m[1], $m[2]];
            } elseif ($teil !== '' && ! $strasse) {
                $strasse = $teil;
            }
        }

        return [$strasse, $plz, $ort];
    }

    private function kandidatenFuerRueckbuchung(Bankbuchung $b): array
    {
        return Bankbuchung::query()
            ->where('richtung', 'gutschrift')->whereIn('status', ['automatisch', 'bestaetigt'])->whereNull('aufgehoben_durch_id')
            ->where('valuta', '<=', $b->valuta)
            ->where(fn ($q) => $q->where('betrag_rappen', $b->betrag_rappen)
                ->when($b->kontakt_id, fn ($w) => $w->orWhere('kontakt_id', $b->kontakt_id))
                ->when($b->gegenpartei_iban, fn ($w) => $w->orWhere('gegenpartei_iban', $b->gegenpartei_iban)))
            ->with('kontakt')->orderByDesc('valuta')->limit(20)->get()
            ->map(fn (Bankbuchung $g) => ['id' => $g->id, 'text' => $g->valuta->format('d.m.Y').', CHF '.Betrag::formatiere($g->betrag_rappen).', '.($g->kontakt?->anzeigename() ?? $g->gegenpartei_name)])
            ->all();
    }

    /** After a decision, go straight to the next entry of the review list. */
    private function weiter(string $meldung): RedirectResponse
    {
        $naechste = Bankbuchung::pruefliste()->orderBy('valuta')->orderBy('id')->first();

        return $naechste
            ? to_route('zahlungen.show', $naechste)->with('status', $meldung.' Weiter mit der nächsten Buchung.')
            : to_route('zahlungen.index')->with('status', $meldung.' Die Prüfliste ist leer.');
    }
}
