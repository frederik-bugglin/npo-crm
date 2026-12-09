<?php

namespace App\Http\Controllers;

use App\Models\Beleg;
use App\Models\Buchungszeile;
use App\Models\Geschaeftsjahr;
use App\Models\Kasse;
use App\Models\Kassenabschluss;
use App\Models\Kassensturz;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\BuchungAbgelehnt;
use App\Services\Buchhaltung\Journal;
use App\Support\Betrag;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Cash book: several cash boxes, each with its running balance, entries with receipts and transfers to and from the bank. */
class KasseController extends Controller
{
    public const ARTEN = ['einnahme' => 'Einnahme', 'ausgabe' => 'Ausgabe', 'einzahlung' => 'Auf die Bank einzahlen', 'bezug' => 'Von der Bank beziehen'];

    public function __construct(private Journal $journal, private Buchhaltung $buchhaltung) {}

    public function index(): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        Kasse::haupt();
        $jahr = $this->buchhaltung->jahrFuer(today()) ?? Geschaeftsjahr::orderByDesc('beginn')->first();

        return Inertia::render('buchhaltung/kassen', [
            'kassen' => Kasse::with('konto')->orderByDesc('aktiv')->orderBy('id')->get()->map(fn (Kasse $k) => [
                'id' => $k->id,
                'name' => $k->name,
                'konto' => "{$k->konto->nummer} {$k->konto->name}",
                'verantwortlich' => $k->verantwortlich,
                'aktiv' => $k->aktiv,
                'bestand' => Betrag::formatiere($this->journal->saldo($k->konto, $jahr, today())),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $d = $this->stammdaten($request);
        $k = Kasse::eroeffne($d['name'], $d['verantwortlich'] ?? null);

        return to_route('buchhaltung.kasse', $k)->with('status', "Kasse {$k->name} eröffnet, mit eigenem Konto {$k->konto->nummer}.");
    }

    public function update(Request $request, Kasse $kasse): RedirectResponse
    {
        $d = $this->stammdaten($request, $kasse->id);
        $kasse->update(['name' => $d['name'], 'verantwortlich' => $d['verantwortlich'] ?? null]);

        return back()->with('status', 'Kasse gespeichert.');
    }

    public function show(Request $request, Kasse $kasse): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $jahr = ($request->query('jahr') ? Geschaeftsjahr::find($request->query('jahr')) : null)
            ?? $this->buchhaltung->jahrFuer(today()) ?? Geschaeftsjahr::orderByDesc('beginn')->firstOrFail();
        $konto = $kasse->konto;
        $bestand = $this->journal->anfangssaldo($konto, $jahr);
        $eroeffnung = $bestand;

        $zeilen = Buchungszeile::where('konto_id', $konto->id)
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->where('buchungen.geschaeftsjahr_id', $jahr->id)
            ->orderBy('buchungen.datum')->orderBy('buchungen.nummer')
            ->get(['buchungszeilen.*', 'buchungen.datum', 'buchungen.nummer', 'buchungen.text']);
        $gegen = Buchungszeile::whereIn('buchung_id', $zeilen->pluck('buchung_id'))->where('konto_id', '!=', $konto->id)->with('konto')->get()->groupBy('buchung_id');
        $belege = Beleg::whereIn('buchung_id', $zeilen->pluck('buchung_id'))->selectRaw('buchung_id, COUNT(*) AS n')->groupBy('buchung_id')->pluck('n', 'buchung_id');

        $bewegungen = $zeilen->map(function ($z) use (&$bestand, $gegen, $belege) {
            $bestand += $z->soll_rappen - $z->haben_rappen;

            return [
                'buchung_id' => $z->buchung_id,
                'nummer' => $z->nummer,
                'datum' => CarbonImmutable::parse($z->datum)->format('Y-m-d'),
                'text' => $z->text,
                'gegenkonto' => $gegen->get($z->buchung_id)?->map(fn ($g) => "{$g->konto->nummer} {$g->konto->name}")->unique()->join(', '),
                'ein' => $z->soll_rappen ? Betrag::formatiere($z->soll_rappen) : '',
                'aus' => $z->haben_rappen ? Betrag::formatiere($z->haben_rappen) : '',
                'bestand' => Betrag::formatiere($bestand),
                'belege' => (int) ($belege[$z->buchung_id] ?? 0),
            ];
        });

        $konten = Konto::where('aktiv', true)->orderBy('nummer')->get();
        $liste = fn (string $art) => $konten->where('art', $art)->mapWithKeys(fn (Konto $k) => [(string) $k->id => "{$k->nummer} {$k->name}"])->all();

        return Inertia::render('buchhaltung/kasse', [
            'kasse' => ['id' => $kasse->id, 'name' => $kasse->name, 'verantwortlich' => $kasse->verantwortlich, 'konto' => "{$konto->nummer} {$konto->name}", 'konto_id' => $konto->id],
            'jahr' => (string) $jahr->id,
            'jahre' => Geschaeftsjahr::orderByDesc('beginn')->get()->mapWithKeys(fn ($j) => [(string) $j->id => $j->bezeichnung()]),
            'offen' => ! $jahr->istAbgeschlossen(),
            'eroeffnung' => Betrag::formatiere($eroeffnung),
            'bestand' => Betrag::formatiere($bestand),
            'bewegungen' => $bewegungen->reverse()->values(),
            'arten' => self::ARTEN,
            'ertrag' => $liste('ertrag'),
            'aufwand' => $liste('aufwand'),
            'kostenstellen' => Kostenstelle::where('aktiv', true)->orderBy('nummer')->orderBy('name')->get()
                ->mapWithKeys(fn (Kostenstelle $k) => [(string) $k->id => $k->bezeichnung()]),
            'pflichtKonten' => $konten->where('kostenstelle_pflicht', true)->pluck('id')->map(fn ($id) => (string) $id)->values(),
            'heute' => today()->toDateString(),
            'sollHeute' => $this->bestandAm($kasse, today()),
            'abgeschlossenBis' => Kassenabschluss::where('kasse_id', $kasse->id)->max('bis'),
            'stueckelung' => Kassensturz::STUECKELUNG,
            'stuerze' => Kassensturz::where('kasse_id', $kasse->id)->orderByDesc('datum')->orderByDesc('id')->limit(5)->get()->map(fn (Kassensturz $s) => [
                'id' => $s->id,
                'datum' => $s->datum->toDateString(),
                'ist' => Betrag::formatiere($s->ist_rappen),
                'differenz' => $s->differenzRappen() === 0 ? null : 'CHF '.Betrag::formatiere(abs($s->differenzRappen())).($s->differenzRappen() > 0 ? ' zu viel' : ' fehlten'),
                'begruendung' => $s->begruendung,
            ]),
            'abschluesse' => Kassenabschluss::where('kasse_id', $kasse->id)->orderByDesc('bis')->limit(12)->get()->map(fn (Kassenabschluss $a) => [
                'id' => $a->id,
                'bis' => $a->bis->toDateString(),
                'bestand' => Betrag::formatiere($a->bestand_rappen),
            ]),
            'vorschlagBis' => today()->startOfMonth()->subDay()->toDateString(),
        ]);
    }

    /** Count the cash: the counted amount is compared with the booked balance, a difference is booked with its reason. */
    public function kassensturz(Request $request, Kasse $kasse): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet() && $kasse->aktiv, 404);
        $d = $request->validate([
            'stueck' => ['required', 'array'],
            'stueck.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'begruendung' => ['nullable', 'string', 'max:200'],
        ], ['stueck.*.integer' => 'Bitte nur ganze Stückzahlen eingeben.', 'stueck.*.min' => 'Bitte nur ganze Stückzahlen eingeben.']);
        $zaehlung = [];
        foreach (Kassensturz::STUECKELUNG as $wert) {
            if ($n = (int) ($d['stueck'][$wert] ?? 0)) {
                $zaehlung[(string) $wert] = $n;
            }
        }
        $ist = array_sum(array_map(fn ($wert, $n) => (int) $wert * $n, array_keys($zaehlung), $zaehlung));
        $soll = $this->bestandAm($kasse, today());
        $differenz = $ist - $soll;
        if ($differenz !== 0 && trim($d['begruendung'] ?? '') === '') {
            throw ValidationException::withMessages(['begruendung' => 'Bei einer Differenz bitte kurz begründen, z.B. «Wechselgeld falsch herausgegeben».']);
        }

        DB::transaction(function () use ($kasse, $zaehlung, $ist, $soll, $differenz, $d, $request) {
            $buchung = null;
            if ($differenz !== 0) {
                $konto = $this->kassendifferenzen();
                $betrag = abs($differenz);
                $zeilen = $differenz > 0
                    ? [['konto' => $kasse->konto, 'soll' => $betrag], ['konto' => $konto, 'haben' => $betrag]]
                    : [['konto' => $konto, 'soll' => $betrag], ['konto' => $kasse->konto, 'haben' => $betrag]];
                try {
                    $buchung = $this->journal->buche(today(), "Kassendifferenz {$kasse->name}: ".trim($d['begruendung']), $zeilen);
                } catch (BuchungAbgelehnt $e) {
                    throw ValidationException::withMessages(['begruendung' => $e->getMessage()]);
                }
            }
            Kassensturz::create([
                'kasse_id' => $kasse->id, 'datum' => today(), 'zaehlung' => $zaehlung, 'ist_rappen' => $ist, 'soll_rappen' => $soll,
                'begruendung' => $differenz !== 0 ? trim($d['begruendung']) : null, 'buchung_id' => $buchung?->id, 'erfasst_von' => $request->user()->id,
            ]);
        });

        return back()->with('status', $differenz === 0
            ? 'Kassensturz gespeichert: Die Kasse stimmt.'
            : 'Kassensturz gespeichert, Differenz von CHF '.Betrag::formatiere(abs($differenz)).' gebucht.');
    }

    /** Close the cash box up to a date: the balance is fixed and entries on or before it are refused. */
    public function abschliessen(Request $request, Kasse $kasse): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $letzter = Kassenabschluss::where('kasse_id', $kasse->id)->max('bis');
        $d = $request->validate(['bis' => array_filter(['required', 'date', 'before_or_equal:today', $letzter ? 'after:'.$letzter : null])], [
            'bis.before_or_equal' => 'Abschliessen lässt sich nur, was schon vorbei ist.',
            'bis.after' => 'Die Kasse ist bis zu diesem Datum schon abgeschlossen.',
        ], ['bis' => 'Abschluss per']);
        $bis = CarbonImmutable::parse($d['bis']);
        if (! $this->buchhaltung->jahrFuer($bis)) {
            throw ValidationException::withMessages(['bis' => 'Das Datum liegt vor dem ersten Geschäftsjahr der Buchhaltung.']);
        }
        $a = Kassenabschluss::create(['kasse_id' => $kasse->id, 'bis' => $bis, 'bestand_rappen' => $this->bestandAm($kasse, $bis), 'erfasst_von' => $request->user()->id]);

        return back()->with('status', "{$kasse->name} abgeschlossen per {$bis->format('d.m.Y')}, Bestand CHF ".Betrag::formatiere($a->bestand_rappen).'.');
    }

    /** Reopen the latest closing, e.g. to correct a forgotten receipt. Earlier closings stay. */
    public function abschlussAufheben(Kasse $kasse): RedirectResponse
    {
        $a = Kassenabschluss::where('kasse_id', $kasse->id)->orderByDesc('bis')->firstOrFail();
        $a->delete();

        return back()->with('status', 'Abschluss per '.$a->bis->format('d.m.Y').' aufgehoben.');
    }

    /** @return array{0: int, 1: CarbonImmutable} the lowest balance after a date, given the balance on it, and when */
    private function tiefsterBestandNach(Konto $konto, CarbonImmutable $datum, int $bestand): array
    {
        $tiefst = [$bestand, $datum];
        $zeilen = Buchungszeile::where('konto_id', $konto->id)
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->where('buchungen.datum', '>', $datum->toDateString())
            ->orderBy('buchungen.datum')
            ->get(['buchungszeilen.soll_rappen', 'buchungszeilen.haben_rappen', 'buchungen.datum']);
        foreach ($zeilen as $z) {
            $bestand += $z->soll_rappen - $z->haben_rappen;
            if ($bestand < $tiefst[0]) {
                $tiefst = [$bestand, CarbonImmutable::parse($z->datum)];
            }
        }

        return $tiefst;
    }

    private function bestandAm(Kasse $kasse, \DateTimeInterface $datum): int
    {
        $jahr = $this->buchhaltung->jahrFuer($datum);

        return $jahr ? $this->journal->saldo($kasse->konto, $jahr, $datum) : 0;
    }

    /** The account for cash differences; books set up before it existed get it on first use. */
    private function kassendifferenzen(): Konto
    {
        return Konto::mitRolle('kassendifferenzen') ?? Konto::create([
            'nummer' => Konto::where('nummer', '6890')->exists() ? '6891' : '6890',
            'name' => 'Kassendifferenzen', 'art' => 'aufwand', 'rolle' => 'kassendifferenzen',
        ]);
    }

    /** An entry in the cash book: income, expense, or a transfer to or from the bank. */
    public function buchen(Request $request, Kasse $kasse): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet() && $kasse->aktiv, 404);
        $d = $request->validate([
            'art' => ['required', Rule::in(array_keys(self::ARTEN))],
            'datum' => ['required', 'date', 'before_or_equal:today'],
            'text' => ['required', 'string', 'max:200'],
            'betrag' => ['required', 'string', 'max:20'],
            'konto' => [Rule::requiredIf(in_array($request->input('art'), ['einnahme', 'ausgabe'], true)), 'nullable', 'integer'],
            'kostenstelle' => ['nullable', 'integer'],
            'belege' => ['nullable', 'array', 'max:10'],
            'belege.*' => BelegController::regeln(),
        ], ['datum.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.', 'konto.required' => 'Bitte ein Konto wählen.', ...BelegController::meldungen()],
            ['datum' => 'Datum', 'text' => 'Text', 'betrag' => 'Betrag', 'konto' => 'Konto']);
        $rappen = Betrag::lies($d['betrag']);
        if ($rappen === null || $rappen <= 0) {
            throw ValidationException::withMessages(['betrag' => 'Bitte einen Betrag grösser als null eingeben, z.B. 20 oder 12.50.']);
        }

        $kassenkonto = $kasse->konto;
        $gegen = match ($d['art']) {
            'einnahme' => Konto::where('aktiv', true)->where('art', 'ertrag')->find($d['konto']),
            'ausgabe' => Konto::where('aktiv', true)->where('art', 'aufwand')->find($d['konto']),
            default => Konto::mitRolle('bank'),
        };
        if (! $gegen) {
            throw ValidationException::withMessages(['konto' => 'Bitte ein Konto aus der Liste wählen.']);
        }
        $kostenstelle = null;
        if (($d['kostenstelle'] ?? null) && in_array($d['art'], ['einnahme', 'ausgabe'], true)) {
            $kostenstelle = Kostenstelle::where('aktiv', true)->find($d['kostenstelle'])
                ?? throw ValidationException::withMessages(['kostenstelle' => 'Bitte eine Kostenstelle aus der Liste wählen.']);
        }

        $datum = CarbonImmutable::parse($d['datum']);
        $hinein = in_array($d['art'], ['einnahme', 'bezug'], true);
        if (! $hinein) {
            // A cash box cannot hand out more than it holds, on that day or on any later day already booked.
            $jahr = $this->buchhaltung->jahrFuer($datum);
            $vorhanden = $jahr ? $this->journal->saldo($kassenkonto, $jahr, $datum) : 0;
            if ($rappen > $vorhanden) {
                throw ValidationException::withMessages(['betrag' => 'In der Kasse sind am '.$datum->format('d.m.Y').' nur CHF '.Betrag::formatiere(max(0, $vorhanden)).'.']);
            }
            [$tiefst, $am] = $this->tiefsterBestandNach($kassenkonto, $datum, $vorhanden);
            if ($rappen > $tiefst) {
                throw ValidationException::withMessages(['betrag' => 'Damit wäre die Kasse am '.$am->format('d.m.Y').' im Minus: Dort sind nur CHF '.Betrag::formatiere(max(0, $tiefst)).'.']);
            }
        }

        try {
            $b = $this->journal->buche($datum, $d['text'], $hinein
                ? [['konto' => $kassenkonto, 'soll' => $rappen], ['konto' => $gegen, 'haben' => $rappen, 'kostenstelle' => $kostenstelle]]
                : [['konto' => $gegen, 'soll' => $rappen, 'kostenstelle' => $kostenstelle], ['konto' => $kassenkonto, 'haben' => $rappen]]);
        } catch (BuchungAbgelehnt $e) {
            throw ValidationException::withMessages([$e->feld => $e->getMessage()]);
        }
        foreach ($request->file('belege', []) as $datei) {
            Beleg::ablegen($datei, $b);
        }

        return back()->with('status', self::ARTEN[$d['art']]." gebucht (Buchung {$b->nummer}).");
    }

    private function stammdaten(Request $request, ?int $ausser = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('kassen', 'name')->where('organisation_id', $request->user()->organisation_id)->ignore($ausser)],
            'verantwortlich' => ['nullable', 'string', 'max:100'],
        ], ['name.unique' => 'Eine Kasse mit diesem Namen gibt es schon.'], ['name' => 'Name', 'verantwortlich' => 'Verantwortlich']);
    }
}
