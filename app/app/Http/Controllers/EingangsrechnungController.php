<?php

namespace App\Http\Controllers;

use App\Models\Beleg;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Kasse;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\Zahlungslauf;
use App\Rules\GueltigeIban;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\BuchungAbgelehnt;
use App\Services\Buchhaltung\Journal;
use App\Services\Kreditoren\Zahlungsdatei;
use App\Support\Betrag;
use App\Support\Iban;
use App\Support\QrZahlteil;
use App\Support\Referenz;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Invoices to pay: captured with their receipt, booked as payables until paid. */
class EingangsrechnungController extends Controller
{
    public function __construct(private Buchhaltung $buchhaltung, private Journal $journal) {}

    public function index(Request $request): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $alle = $request->query('status') === 'alle';
        $liste = Eingangsrechnung::when(! $alle, fn ($q) => $q->whereIn('status', Eingangsrechnung::UNBEZAHLT))
            ->orderByRaw("CASE WHEN status IN ('offen', 'freigegeben') THEN 0 ELSE 1 END")->orderBy('faellig_am')->orderBy('id')->get();
        $offen = Eingangsrechnung::whereIn('status', Eingangsrechnung::UNBEZAHLT);
        $freigegeben = Eingangsrechnung::where('status', 'freigegeben');

        return Inertia::render('buchhaltung/rechnungen', [
            'rechnungen' => $liste->map(fn (Eingangsrechnung $r) => [
                'id' => $r->id,
                'lieferant' => $r->lieferant,
                'text' => $r->text,
                'betrag' => Betrag::formatiere($r->betrag_rappen),
                'fremd' => $r->istFremdwaehrung() ? $r->zahlwaehrung().' '.Betrag::formatiere($r->zahlbetragRappen()) : null,
                'faellig' => $r->faellig_am->format('d.m.Y'),
                'status' => $r->status,
                'statusText' => Eingangsrechnung::STATUS[$r->status],
                'ueberfaellig' => $r->istUeberfaellig(),
            ]),
            'zahlbar' => [
                'anzahl' => (clone $freigegeben)->whereNotNull('iban')->count(),
                'summe' => Betrag::formatiere((int) (clone $freigegeben)->whereNotNull('iban')->sum('betrag_rappen')),
                'ohneIban' => (clone $freigegeben)->whereNull('iban')->count(),
                'kontoFehlt' => ! Organisation::aktuelle()?->iban,
            ],
            'laeufe' => Zahlungslauf::latest('id')->limit(5)->get()->map(fn (Zahlungslauf $l) => [
                'id' => $l->id, 'datum' => $l->ausfuehrung_am->format('d.m.Y'), 'anzahl' => $l->anzahl, 'summe' => Betrag::formatiere($l->summe_rappen),
            ]),
            'heute' => today()->toDateString(),
            'summe' => Betrag::formatiere((int) (clone $offen)->sum('betrag_rappen')),
            'anzahl' => (clone $offen)->count(),
            'alle' => $alle,
        ]);
    }

    public function create(): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);

        return $this->formular(null);
    }

    public function show(Eingangsrechnung $eingangsrechnung): Response
    {
        return $this->formular($eingangsrechnung);
    }

    /** Checks the payload the browser read from the QR code and suggests the booking from earlier invoices. */
    public function qr(Request $request): JsonResponse
    {
        $daten = QrZahlteil::lies((string) $request->input('text'));
        if (! $daten) {
            return response()->json(['fehler' => 'Kein gültiger QR-Zahlteil. Bitte die Angaben von Hand eintragen.'], 422);
        }
        if (! in_array($daten['waehrung'], self::waehrungen(), true)) {
            return response()->json(['fehler' => "Die Rechnung lautet auf {$daten['waehrung']}. Erfassen lassen sich Rechnungen in ".implode(' und ', self::waehrungen()).'.'], 422);
        }

        return response()->json($daten + ['vorschlag' => $this->vorschlag($daten['iban'], $daten['lieferant'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $werte = $this->pruefe($request);
        $r = Eingangsrechnung::create($werte + ['erfasst_von' => $request->user()->id, 'status' => 'offen']);
        foreach ($request->file('belege', []) as $datei) {
            Beleg::ablegen($datei, null, $r);
        }

        return to_route('buchhaltung.rechnungen')->with('status', "Rechnung von {$r->lieferant} erfasst und gebucht.");
    }

    public function update(Request $request, Eingangsrechnung $eingangsrechnung): RedirectResponse
    {
        $this->veraenderbar($eingangsrechnung);
        // A change needs a fresh release: what was released is no longer what will be paid.
        $geprueft = $eingangsrechnung->status === 'eingereicht';
        $werte = $this->pruefe($request);
        if ($eingangsrechnung->positionen) {
            $werte['positionen'] = $this->positionsKonten($request, $eingangsrechnung->positionen);
        }
        $eingangsrechnung->update($werte + ['status' => 'offen', 'freigabe1_von' => null, 'freigabe1_am' => null, 'freigabe2_von' => null, 'freigabe2_am' => null]);
        foreach ($request->file('belege', []) as $datei) {
            Beleg::ablegen($datei, null, $eingangsrechnung);
        }

        return back()->with('status', $geprueft ? 'Spesen geprüft und gebucht. Sie können jetzt freigegeben werden.' : 'Rechnung gespeichert. Die Buchung ist nachgeführt.');
    }

    public function freigeben(Request $request, Eingangsrechnung $eingangsrechnung): RedirectResponse
    {
        $stand = $request->integer('stand');
        $eingangsrechnung = DB::transaction(function () use ($eingangsrechnung, $request, $stand) {
            $r = Eingangsrechnung::lockForUpdate()->findOrFail($eingangsrechnung->id);
            // The release covers what the person saw; a change in between needs a fresh look.
            if ($r->updated_at?->getTimestamp() !== $stand) {
                return null;
            }
            abort_unless($r->darfFreigeben($request->user()), 403, 'Du kannst diese Rechnung nicht freigeben.');
            $r->freigeben($request->user());

            return $r;
        });
        if (! $eingangsrechnung) {
            return back()->with('fehler', 'Die Rechnung wurde inzwischen geändert. Prüfe sie und gib sie dann frei.');
        }

        return back()->with('status', $eingangsrechnung->status === 'freigegeben'
            ? 'Rechnung freigegeben. Sie kann jetzt bezahlt werden.'
            : 'Erste Freigabe erteilt. Es braucht noch eine zweite Person.');
    }

    public function zuruecknehmen(Eingangsrechnung $eingangsrechnung): RedirectResponse
    {
        abort_unless($eingangsrechnung->istStornierbar() && ($eingangsrechnung->freigabe1_von || $eingangsrechnung->freigabe2_von), 403);
        $eingangsrechnung->freigabeZuruecknehmen();

        return back()->with('status', 'Freigabe zurückgenommen.');
    }

    /** Puts all released invoices with an IBAN into one payment file for the e-banking. */
    public function zahlen(Request $request, Zahlungsdatei $datei): RedirectResponse
    {
        $d = $request->validate(['ausfuehrung_am' => ['required', 'date', 'after_or_equal:today']], ['ausfuehrung_am.after_or_equal' => 'Das Ausführungsdatum darf nicht in der Vergangenheit liegen.']);
        $org = Organisation::aktuelle();
        if (! $org?->iban) {
            return back()->with('fehler', 'Für die Zahlungsdatei fehlt die IBAN der Organisation. Trage sie unter Organisation ein.');
        }
        $lauf = DB::transaction(function () use ($d, $org, $datei, $request) {
            $rechnungen = Eingangsrechnung::where('status', 'freigegeben')->whereNotNull('iban')->orderBy('faellig_am')->orderBy('id')->lockForUpdate()->get();
            if ($rechnungen->isEmpty()) {
                return null;
            }
            $msgId = Zahlungsdatei::neueMsgId();
            $lauf = Zahlungslauf::create([
                'msg_id' => $msgId, 'ausfuehrung_am' => $d['ausfuehrung_am'], 'anzahl' => $rechnungen->count(),
                'summe_rappen' => $rechnungen->sum('betrag_rappen'), 'xml' => $datei->erstelle($org, $rechnungen, $d['ausfuehrung_am'], $msgId),
                'erstellt_von' => $request->user()->id,
            ]);
            $rechnungen->each(fn (Eingangsrechnung $r) => $r->update(['status' => 'in_zahlung', 'zahlungslauf_id' => $lauf->id]));

            return $lauf;
        });
        if (! $lauf) {
            return back()->with('fehler', 'Keine freigegebene Rechnung mit IBAN zum Bezahlen.');
        }

        return back()->with('status', "Zahlungsdatei mit {$lauf->anzahl} ".($lauf->anzahl === 1 ? 'Zahlung' : 'Zahlungen').' erstellt. Lade sie herunter und gib sie im E-Banking frei.');
    }

    public function datei(Zahlungslauf $zahlungslauf): HttpResponse
    {
        return response($zahlungslauf->xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="zahlungen-'.$zahlungslauf->ausfuehrung_am->format('Y-m-d').'-'.$zahlungslauf->id.'.xml"',
        ]);
    }

    /**
     * For a payment the bank did not carry out. After a payment file it needs a fresh release before the next file:
     * otherwise one person alone could put it into a second file while the first is still valid.
     */
    public function nichtBezahlt(Eingangsrechnung $eingangsrechnung): RedirectResponse
    {
        abort_unless($eingangsrechnung->status === 'in_zahlung' && $eingangsrechnung->bankbuchung_id === null, 403);
        if ($eingangsrechnung->zahlungslauf_id === null) {
            // Paid by card or in the e-banking by hand: no file is pending, the release still holds.
            $eingangsrechnung->update(['status' => 'freigegeben']);

            return back()->with('status', 'Rechnung zurück auf freigegeben. Sie kann wieder bezahlt werden.');
        }
        $eingangsrechnung->update(['status' => 'offen', 'zahlungslauf_id' => null, 'freigabe1_von' => null, 'freigabe1_am' => null, 'freigabe2_von' => null, 'freigabe2_am' => null]);

        return back()->with('status', 'Rechnung zurück auf offen. Lösche die alte Zahlungsdatei im E-Banking und gib die Rechnung neu frei.');
    }

    /**
     * Paid without a payment file. In cash: booked right away against the cash box.
     * By card or in the e-banking: waits for the debit in the bank statement, which is then matched by amount.
     */
    public function vonHandBezahlt(Request $request, Eingangsrechnung $eingangsrechnung): RedirectResponse
    {
        $d = $request->validate([
            'weg' => ['required', 'in:bar,bank'],
            'datum' => ['required_if:weg,bar', 'nullable', 'date', 'before_or_equal:today'],
            'kasse' => ['required_if:weg,bar', 'nullable', 'integer'],
        ], [
            'weg.required' => 'Bitte wählen, wie die Rechnung bezahlt wurde.',
            'datum.required_if' => 'Bitte das Datum der Zahlung eingeben.',
            'datum.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.',
            'kasse.required_if' => 'Bitte die Kasse wählen.',
        ], ['datum' => 'Datum', 'kasse' => 'Kasse']);

        $r = DB::transaction(function () use ($eingangsrechnung, $d) {
            $r = Eingangsrechnung::lockForUpdate()->findOrFail($eingangsrechnung->id);
            abort_unless($r->istZahlbar(), 403, 'Diese Rechnung ist nicht zum Bezahlen freigegeben.');
            if ($d['weg'] === 'bank') {
                $r->update(['status' => 'in_zahlung']);

                return $r;
            }
            $kasse = Kasse::where('aktiv', true)->find($d['kasse'])
                ?? throw ValidationException::withMessages(['kasse' => 'Bitte eine Kasse aus der Liste wählen.']);
            $datum = CarbonImmutable::parse($d['datum']);
            try {
                $this->journal->pruefeAuszahlung($kasse->konto, $datum, $r->betrag_rappen, 'datum');
                $buchung = $this->journal->buche($datum, mb_substr("Barzahlung Rechnung {$r->lieferant}", 0, 200), [
                    ['konto' => Konto::mitRolle('verbindlichkeiten'), 'soll' => $r->betrag_rappen],
                    ['konto' => $kasse->konto, 'haben' => $r->betrag_rappen],
                ]);
            } catch (BuchungAbgelehnt $e) {
                throw ValidationException::withMessages(['datum' => $e->getMessage()]);
            }
            $r->update(['status' => 'bezahlt', 'bezahlt_am' => $datum, 'zahlung_buchung_id' => $buchung->id]);

            return $r;
        });

        return back()->with('status', $r->status === 'bezahlt'
            ? "Barzahlung gebucht (Buchung {$r->zahlungBuchung->nummer}). Die Rechnung ist bezahlt."
            : 'Die Rechnung wartet auf die Belastung im Kontoauszug. Danach gilt sie als bezahlt.');
    }

    /** Undoes a cash payment entered by mistake: the entry is reversed and the invoice is released again. */
    public function barzahlungAufheben(Eingangsrechnung $eingangsrechnung): RedirectResponse
    {
        try {
            DB::transaction(function () use ($eingangsrechnung) {
                // Locked and checked again, so a double click cannot reverse the entry twice.
                $r = Eingangsrechnung::lockForUpdate()->findOrFail($eingangsrechnung->id);
                abort_unless($r->status === 'bezahlt' && $r->zahlung_buchung_id !== null, 403);
                $this->journal->storniere($r->zahlungBuchung, 'Barzahlung aufgehoben');
                $r->update(['status' => 'freigegeben', 'bezahlt_am' => null, 'zahlung_buchung_id' => null]);
            });
        } catch (BuchungAbgelehnt $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return back()->with('status', 'Barzahlung aufgehoben und storniert. Die Rechnung ist wieder freigegeben.');
    }

    public function stornieren(Eingangsrechnung $eingangsrechnung): RedirectResponse
    {
        abort_unless($eingangsrechnung->istStornierbar() && ! $this->buchhaltung->jahrFuer($eingangsrechnung->rechnungsdatum)?->istAbgeschlossen(), 403, 'Diese Rechnung lässt sich nicht mehr stornieren.');
        $eingangsrechnung->update(['status' => 'storniert']);

        return back()->with('status', 'Rechnung storniert. Die Buchung ist mit einem Storno aufgehoben.');
    }

    private function formular(?Eingangsrechnung $r): Response
    {
        $konten = Konto::where('aktiv', true)->where('art', 'aufwand')->orderBy('nummer')->get();
        $buchung = $r ? Buchung::where('quelle_type', $r->getMorphClass())->where('quelle_id', $r->id)
            ->whereNull('storno_von_id')->whereDoesntHave('storniertDurch')->latest('id')->first() : null;

        return Inertia::render('buchhaltung/rechnung', [
            'rechnung' => $r ? [
                'id' => $r->id,
                'lieferant' => $r->lieferant,
                'iban' => Iban::formatiere($r->iban),
                'referenz' => $r->referenz ? Referenz::formatiere($r->referenz) : '',
                'mitteilung' => $r->mitteilung ?? '',
                'strasse' => (string) $r->strasse,
                'hausnummer' => (string) $r->hausnummer,
                'plz' => (string) $r->plz,
                'ort' => (string) $r->ort,
                'land' => (string) $r->land,
                'betrag' => Betrag::formatiere($r->zahlbetragRappen()),
                'waehrung' => $r->zahlwaehrung(),
                'kurs' => $r->istFremdwaehrung() ? self::kursText((float) $r->kurs) : '',
                'buchwert' => Betrag::mitWaehrung($r->betrag_rappen),
                'rechnungsdatum' => $r->rechnungsdatum->toDateString(),
                'faellig_am' => $r->faellig_am->toDateString(),
                'text' => $r->text,
                'konto' => (string) $r->konto_id,
                'kostenstelle' => $r->kostenstelle_id ? (string) $r->kostenstelle_id : '',
                'status' => $r->status,
                'statusText' => Eingangsrechnung::STATUS[$r->status],
                'stand' => $r->updated_at?->getTimestamp(),
                'positionen' => $r->positionen,
                'spesen' => $r->spesenzugang_id !== null,
                'bezahltAm' => $r->bezahlt_am?->format('d.m.Y'),
                'imZahlungslauf' => $r->status === 'in_zahlung',
                'perKarte' => $r->status === 'in_zahlung' && $r->zahlungslauf_id === null,
                'zahlbar' => $r->istZahlbar() && request()->user()->darfBearbeiten(),
                'barzahlung' => $r->zahlungBuchung ? ['id' => $r->zahlungBuchung->id, 'nummer' => $r->zahlungBuchung->nummer, 'aufhebbar' => request()->user()->darfBearbeiten()] : null,
                'veraenderbar' => $this->istVeraenderbar($r),
                'stornierbar' => $r->istStornierbar() && ! $this->buchhaltung->jahrFuer($r->rechnungsdatum)?->istAbgeschlossen(),
                'freigabe' => [
                    'benoetigt' => Eingangsrechnung::benoetigteFreigaben(),
                    'erteilt' => collect([[$r->freigabe1, $r->freigabe1_am], [$r->freigabe2, $r->freigabe2_am]])
                        ->filter(fn ($f) => $f[1] !== null)
                        ->map(fn ($f) => ['name' => $f[0]?->name ?? 'unbekannt', 'am' => $f[1]->format('d.m.Y H:i')])->values(),
                    'darf' => $r->darfFreigeben(request()->user()),
                    'zuruecknehmbar' => $r->istStornierbar() && ($r->freigabe1_von !== null || $r->freigabe2_von !== null) && request()->user()->darfBearbeiten(),
                ],
                'buchung' => $buchung ? ['id' => $buchung->id, 'nummer' => $buchung->nummer] : null,
                'belege' => $r->belege->map(fn (Beleg $b) => [
                    'id' => $b->id, 'dateiname' => $b->dateiname, 'bild' => str_starts_with($b->mime, 'image/'), 'entfernbar' => $b->entfernbar(),
                ]),
            ] : null,
            'konten' => $konten->mapWithKeys(fn (Konto $k) => [(string) $k->id => "{$k->nummer} {$k->name}"]),
            'pflichtKonten' => $konten->where('kostenstelle_pflicht', true)->pluck('id')->map(fn ($id) => (string) $id)->values(),
            'kostenstellen' => Kostenstelle::where('aktiv', true)->orderBy('nummer')->orderBy('name')->get()
                ->mapWithKeys(fn (Kostenstelle $k) => [(string) $k->id => $k->bezeichnung()]),
            'heute' => today()->toDateString(),
            'kassen' => $r?->istZahlbar() ? Kasse::optionen() : [],
            'waehrungen' => self::waehrungen(),
            'letzterKurs' => self::kursText((float) Eingangsrechnung::where('waehrung', 'EUR')->whereNotNull('kurs')->latest('id')->value('kurs')),
        ]);
    }

    private static function kursText(float $kurs): string
    {
        return $kurs > 0 ? rtrim(rtrim(number_format($kurs, 6, '.', ''), '0'), '.') : '';
    }

    private function pruefe(Request $request): array
    {
        $d = $request->validate([
            'lieferant' => ['required', 'string', 'max:100'],
            'iban' => ['nullable', 'string', 'max:42', new GueltigeIban],
            'referenz' => ['nullable', 'string', 'max:40'],
            'mitteilung' => ['nullable', 'string', 'max:140'],
            'strasse' => ['nullable', 'string', 'max:70'],
            'hausnummer' => ['nullable', 'string', 'max:16'],
            'plz' => ['nullable', 'string', 'max:16'],
            'ort' => ['nullable', 'string', 'max:35', 'required_with:strasse,plz'],
            'land' => ['nullable', 'string', 'size:2', 'alpha', 'required_with:ort'],
            'betrag' => ['required', 'string', 'max:20'],
            'waehrung' => ['nullable', 'string', Rule::in(self::waehrungen())],
            'kurs' => ['nullable', 'string', 'max:20'],
            'rechnungsdatum' => ['required', 'date'],
            'faellig_am' => ['nullable', 'date', 'after_or_equal:rechnungsdatum'],
            'text' => ['required', 'string', 'max:200'],
            'konto' => ['required', 'integer'],
            'kostenstelle' => ['nullable', 'integer'],
            'belege' => ['nullable', 'array', 'max:10'],
            'belege.*' => BelegController::regeln(),
        ], ['faellig_am.after_or_equal' => 'Die Fälligkeit liegt vor dem Rechnungsdatum.', ...BelegController::meldungen()], [
            'lieferant' => 'Rechnungssteller', 'text' => 'Wofür', 'konto' => 'Kategorie', 'strasse' => 'Strasse', 'hausnummer' => 'Nr.', 'plz' => 'PLZ', 'ort' => 'Ort', 'land' => 'Land',
        ]);
        $rappen = Betrag::lies($d['betrag']);
        if ($rappen === null || $rappen <= 0) {
            throw ValidationException::withMessages(['betrag' => 'Bitte einen Betrag grösser als null eingeben, z.B. 120 oder 120.50.']);
        }
        $waehrung = ($d['waehrung'] ?? null) ?: Betrag::waehrung();
        $fremd = null;
        $kurs = null;
        if ($waehrung !== Betrag::waehrung()) {
            // The amount entered is what the supplier gets; the book value follows from the rate.
            $kurs = self::liesKurs($d['kurs'] ?? null);
            if ($kurs === null) {
                throw ValidationException::withMessages(['kurs' => 'Bitte den Kurs eingeben: wie viel '.Betrag::waehrung()." ein {$waehrung} kostet, z.B. 0.94."]);
            }
            $fremd = $rappen;
            $rappen = (int) round($fremd * $kurs);
        }
        $this->pruefeAusland($d['iban'] ?? null, $waehrung, $d['ort'] ?? null);
        $konto = Konto::where('aktiv', true)->where('art', 'aufwand')->find($d['konto'])
            ?? throw ValidationException::withMessages(['konto' => 'Bitte eine Kategorie aus der Liste wählen.']);
        $kostenstelle = ($d['kostenstelle'] ?? null) ? Kostenstelle::where('aktiv', true)->find($d['kostenstelle']) : null;
        if (($d['kostenstelle'] ?? null) && ! $kostenstelle) {
            throw ValidationException::withMessages(['kostenstelle' => 'Bitte eine Kostenstelle aus der Liste wählen.']);
        }
        if ($konto->kostenstelle_pflicht && ! $kostenstelle) {
            throw ValidationException::withMessages(['kostenstelle' => 'Diese Kategorie verlangt eine Kostenstelle.']);
        }
        $datum = Carbon::parse($d['rechnungsdatum']);
        if ($kostenstelle && ! $kostenstelle->gilt($datum)) {
            throw ValidationException::withMessages(['kostenstelle' => "Die Kostenstelle {$kostenstelle->name} läuft am Rechnungsdatum nicht."]);
        }
        $jahr = $this->buchhaltung->jahrFuer($datum);
        if (! $jahr || $jahr->istAbgeschlossen()) {
            throw ValidationException::withMessages(['rechnungsdatum' => 'Für dieses Datum gibt es kein offenes Geschäftsjahr.']);
        }
        $referenz = ($d['referenz'] ?? null) ? strtoupper(str_replace(' ', '', $d['referenz'])) : null;
        $this->pruefeReferenz($referenz, $d['iban'] ?? null);

        return [
            'lieferant' => $d['lieferant'],
            'iban' => ($d['iban'] ?? null) ? Iban::normalisiere($d['iban']) : null,
            'referenz' => $referenz,
            'mitteilung' => $d['mitteilung'] ?? null,
            'strasse' => $d['strasse'] ?? null,
            'hausnummer' => $d['hausnummer'] ?? null,
            'plz' => $d['plz'] ?? null,
            'ort' => $d['ort'] ?? null,
            'land' => ($d['land'] ?? null) ? strtoupper($d['land']) : null,
            'betrag_rappen' => $rappen,
            'waehrung' => $fremd !== null ? $waehrung : null,
            'fremdbetrag_rappen' => $fremd,
            'kurs' => $kurs,
            'rechnungsdatum' => $datum->toDateString(),
            // Without a due date the usual 30 days apply.
            'faellig_am' => $d['faellig_am'] ?? $datum->copy()->addDays(30)->toDateString(),
            'text' => $d['text'],
            'konto_id' => $konto->id,
            'kostenstelle_id' => $kostenstelle?->id,
        ];
    }

    /** @return array{konto: string, kostenstelle: string}|null */
    /** A category per expense item; empty means the category of the whole claim. */
    /** The organisation's own currency, and for a Swiss organisation euro invoices too. */
    public static function waehrungen(): array
    {
        return array_values(array_unique([Betrag::waehrung(), 'EUR']));
    }

    /** A rate like 0.94 or 0,9412: how much of the organisation's currency one unit of the foreign currency costs. */
    public static function liesKurs(?string $text): ?float
    {
        $text = str_replace([',', ' ', "'"], ['.', '', ''], trim((string) $text));
        if (! preg_match('/^\d{1,4}(\.\d{1,6})?$/', $text) || (float) $text <= 0) {
            return null;
        }

        return (float) $text;
    }

    /** The payment file pays abroad only by SEPA: in euro, to a SEPA country, with the supplier's town and country. */
    private function pruefeAusland(?string $iban, string $waehrung, ?string $ort): void
    {
        if (! $iban || Iban::istInland($iban)) {
            return;
        }
        $hinweis = ' Lass die IBAN leer, bezahle im E-Banking und erfasse die Rechnung danach als bezahlt.';
        if (! Iban::istSepa($iban)) {
            throw ValidationException::withMessages(['iban' => 'Dieses Land gehört nicht zum SEPA-Raum, die Zahlungsdatei kann dorthin nicht zahlen.'.$hinweis]);
        }
        if ($waehrung !== 'EUR') {
            throw ValidationException::withMessages(['waehrung' => 'Ins Ausland zahlt die Zahlungsdatei nur in Euro (SEPA).'.$hinweis]);
        }
        if (! $ort) {
            throw ValidationException::withMessages(['ort' => 'Für eine Zahlung ins Ausland braucht die Bank Ort und Land des Rechnungsstellers.']);
        }
    }

    /** Banks reject a payment whose reference does not fit the account: QR-IBAN only with a QR reference, and the reverse. */
    private function pruefeReferenz(?string $referenz, ?string $iban): void
    {
        $art = $referenz ? Referenz::art($referenz) : null;
        if ($referenz && ! $art) {
            throw ValidationException::withMessages(['referenz' => 'Das ist keine gültige QR- oder RF-Referenz. Eine Kunden- oder Rechnungsnummer gehört in die Mitteilung.']);
        }
        if (! $iban) {
            return;
        }
        $qrIban = Iban::istQrIban($iban);
        if ($qrIban && $art !== 'QRR') {
            throw ValidationException::withMessages(['referenz' => 'Zu dieser QR-IBAN gehört eine QR-Referenz (27 Ziffern). Sie steht auf dem Zahlteil der Rechnung.']);
        }
        if (! $qrIban && $art === 'QRR') {
            throw ValidationException::withMessages(['iban' => 'Eine QR-Referenz geht nur mit einer QR-IBAN. Bitte die IBAN vom Zahlteil der Rechnung übernehmen.']);
        }
    }

    private function positionsKonten(Request $request, array $positionen): array
    {
        $request->validate(['positionen_konten' => ['nullable', 'array'], 'positionen_konten.*' => ['nullable', 'integer']]);
        $erlaubt = Konto::where('aktiv', true)->where('art', 'aufwand')->pluck('id')->all();
        foreach ($positionen as $i => $p) {
            $id = $request->integer("positionen_konten.$i") ?: null;
            if ($id && ! in_array($id, $erlaubt, true)) {
                throw ValidationException::withMessages(["positionen_konten.$i" => 'Bitte eine Kategorie aus der Liste wählen.']);
            }
            $positionen[$i]['konto_id'] = $id;
        }

        return $positionen;
    }

    private function vorschlag(?string $iban, ?string $lieferant): ?array
    {
        $frueher = Eingangsrechnung::where('status', '!=', 'storniert')->whereNotNull('konto_id')
            ->where(fn ($q) => $q->when($iban, fn ($q) => $q->where('iban', $iban))->when($lieferant, fn ($q) => $q->orWhere('lieferant', $lieferant)))
            ->latest('rechnungsdatum')->latest('id')->first();

        return $frueher ? ['konto' => (string) $frueher->konto_id, 'kostenstelle' => $frueher->kostenstelle_id ? (string) $frueher->kostenstelle_id : '', 'text' => $frueher->text] : null;
    }

    private function istVeraenderbar(Eingangsrechnung $r): bool
    {
        return in_array($r->status, ['offen', 'eingereicht'], true) && ! $this->buchhaltung->jahrFuer($r->rechnungsdatum)?->istAbgeschlossen();
    }

    private function veraenderbar(Eingangsrechnung $r): void
    {
        abort_unless($this->istVeraenderbar($r), 403, 'Diese Rechnung lässt sich nicht mehr ändern.');
    }
}
