<?php

namespace App\Http\Controllers;

use App\Models\Bankbuchung;
use App\Models\Beitragszahlung;
use App\Models\Beleg;
use App\Models\Buchung;
use App\Models\Buchungszeile;
use App\Models\Eingangsrechnung;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\OnlineSpende;
use App\Models\Spende;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\BuchungAbgelehnt;
use App\Services\Buchhaltung\Journal;
use App\Support\Betrag;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Journal, manual entries, ledger of an account and reversals. */
class BuchungController extends Controller
{
    // The simple view speaks of money in and out; "soll_haben" is the plain double-entry form.
    public const ARTEN = ['einnahme' => 'Einnahme', 'ausgabe' => 'Ausgabe', 'umbuchung' => 'Umbuchung', 'soll_haben' => 'Soll und Haben'];

    public function __construct(private Journal $journal, private Buchhaltung $buchhaltung) {}

    public function index(Request $request): Response
    {
        $jahr = $this->jahr($request);
        $proSeite = in_array((int) $request->query('pro_seite'), [25, 50, 100], true) ? (int) $request->query('pro_seite') : 50;
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $suche = trim((string) $request->query('q', ''));

        $buchungen = Buchung::where('geschaeftsjahr_id', $jahr->id)
            ->with(['zeilen.konto:id,nummer,name', 'zeilen.kostenstelle:id,nummer,name'])
            ->when($suche !== '', fn ($q) => $q->where(fn ($w) => $w->where('text', 'like', "%{$suche}%")
                ->when(ctype_digit($suche), fn ($w) => $w->orWhere('nummer', (int) $suche))))
            ->when($request->query('kostenstelle'), fn ($q, $k) => $q->whereHas('zeilen', fn ($z) => $z->where('kostenstelle_id', $k)))
            ->orderBy('datum', $dir)->orderBy('nummer', $dir)
            ->paginate($proSeite)->withQueryString()
            ->through(fn (Buchung $b) => $this->zeile($b));

        return Inertia::render('buchhaltung/journal', [
            'buchungen' => $buchungen,
            'jahre' => Geschaeftsjahr::orderByDesc('beginn')->get()->mapWithKeys(fn ($j) => [(string) $j->id => $j->bezeichnung()]),
            'kostenstellen' => $this->kostenstellen(false),
            'filter' => ['q' => $suche, 'jahr' => (string) $jahr->id, 'kostenstelle' => (string) $request->query('kostenstelle', ''), 'sort' => 'datum', 'dir' => $dir, 'pro_seite' => $proSeite],
            'offen' => ! $jahr->istAbgeschlossen(),
        ]);
    }

    public function show(Buchung $buchungseintrag): Response
    {
        $buchung = $buchungseintrag;
        $buchung->load(['zeilen.konto', 'zeilen.kostenstelle', 'stornoVon', 'storniertDurch', 'geschaeftsjahr', 'belege']);

        return Inertia::render('buchhaltung/buchung', [
            'buchung' => [
                ...$this->zeile($buchung),
                'jahr' => $buchung->geschaeftsjahr->bezeichnung(),
                'automatisch' => $buchung->quelle_type !== null || $this->barzahlungVon($buchung) !== null,
                'ursprung' => $this->ursprung($buchung),
                'zeilen' => $buchung->zeilen->map(fn (Buchungszeile $z) => [
                    'konto' => "{$z->konto->nummer} {$z->konto->name}",
                    'konto_id' => $z->konto_id,
                    'kostenstelle' => $z->kostenstelle?->bezeichnung(),
                    'kostenstelle_id' => $z->kostenstelle_id,
                    'soll' => $z->soll_rappen ? Betrag::formatiere($z->soll_rappen) : '',
                    'haben' => $z->haben_rappen ? Betrag::formatiere($z->haben_rappen) : '',
                ]),
                'storno_von' => $buchung->stornoVon ? ['id' => $buchung->stornoVon->id, 'nummer' => $buchung->stornoVon->nummer] : null,
                'storniert_durch' => $buchung->storniertDurch ? ['id' => $buchung->storniertDurch->id, 'nummer' => $buchung->storniertDurch->nummer] : null,
                'belege' => $buchung->belege->concat($buchung->quelle instanceof Eingangsrechnung ? $buchung->quelle->belege : [])->map(fn (Beleg $b) => [
                    'id' => $b->id,
                    'dateiname' => $b->dateiname,
                    'groesse' => $b->bytes >= 1048576 ? number_format($b->bytes / 1048576, 1, '.', '').' MB' : max(1, (int) round($b->bytes / 1024)).' KB',
                    'bild' => str_starts_with($b->mime, 'image/'),
                    'entfernbar' => $b->entfernbar(),
                ]),
                'offen' => ! $buchung->geschaeftsjahr->istAbgeschlossen(),
                'stornierbar' => ! $buchung->storno_von_id && ! $buchung->storniertDurch && ! $buchung->geschaeftsjahr->istAbgeschlossen() && ! $this->barzahlungVon($buchung),
            ],
        ]);
    }

    public function create(): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $konten = Konto::where('aktiv', true)->orderBy('nummer')->get();
        $liste = fn ($arten) => $konten->whereIn('art', $arten)->mapWithKeys(fn (Konto $k) => [(string) $k->id => "{$k->nummer} {$k->name}"])->all();

        return Inertia::render('buchhaltung/buchen', [
            'arten' => self::ARTEN,
            'geld' => $liste(['aktiv']),
            'ertrag' => $liste(['ertrag']),
            'aufwand' => $liste(['aufwand']),
            'alle' => $liste(['aktiv', 'passiv', 'ertrag', 'aufwand']),
            'bank' => (string) Konto::mitRolle('bank')?->id,
            'kostenstellen' => $this->kostenstellen(true),
            'pflichtKonten' => $konten->where('kostenstelle_pflicht', true)->pluck('id')->map(fn ($id) => (string) $id)->values(),
            'heute' => today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $d = $request->validate([
            'art' => ['required', Rule::in(array_keys(self::ARTEN))],
            'datum' => ['required', 'date'],
            'text' => ['required', 'string', 'max:200'],
            'betrag' => ['required', 'string', 'max:20'],
            'soll' => ['required', 'integer', 'different:haben'],
            'haben' => ['required', 'integer'],
            'kostenstelle' => ['nullable', 'integer'],
            'belege' => ['nullable', 'array', 'max:10'],
            'belege.*' => BelegController::regeln(),
        ], ['soll.different' => 'Wähle zwei verschiedene Konten.', ...BelegController::meldungen()], [
            'datum' => 'Datum', 'text' => 'Buchungstext', 'betrag' => 'Betrag', 'soll' => 'Konto', 'haben' => 'Konto',
        ]);
        $rappen = Betrag::lies($d['betrag']);
        if ($rappen === null || $rappen <= 0) {
            throw ValidationException::withMessages(['betrag' => 'Bitte einen Betrag grösser als null eingeben, z.B. 120 oder 120.50.']);
        }
        $soll = Konto::where('aktiv', true)->find($d['soll']);
        $haben = Konto::where('aktiv', true)->find($d['haben']);
        if (! $soll || ! $haben) {
            throw ValidationException::withMessages(['soll' => 'Bitte Konten aus dem Kontenplan wählen.']);
        }

        $kostenstelle = null;
        if ($d['kostenstelle'] ?? null) {
            $kostenstelle = Kostenstelle::where('aktiv', true)->find($d['kostenstelle'])
                ?? throw ValidationException::withMessages(['kostenstelle' => 'Bitte eine Kostenstelle aus der Liste wählen.']);
            if (! $soll->istErfolgskonto() && ! $haben->istErfolgskonto()) {
                throw ValidationException::withMessages(['kostenstelle' => 'Kostenstellen gibt es nur bei Einnahmen und Ausgaben.']);
            }
        }
        // The cost centre goes on the income or expense side of the entry.
        $ks = fn (Konto $k) => $k->istErfolgskonto() ? $kostenstelle : null;

        try {
            $b = $this->journal->buche(CarbonImmutable::parse($d['datum']), $d['text'], [
                ['konto' => $soll, 'soll' => $rappen, 'kostenstelle' => $ks($soll)],
                ['konto' => $haben, 'haben' => $rappen, 'kostenstelle' => $ks($haben)],
            ]);
        } catch (BuchungAbgelehnt $e) {
            throw ValidationException::withMessages([$e->feld => $e->getMessage()]);
        }
        foreach ($request->file('belege', []) as $datei) {
            Beleg::ablegen($datei, $b);
        }

        return to_route('buchhaltung.journal', ['jahr' => $b->geschaeftsjahr_id])->with('status', "Buchung {$b->nummer} gespeichert.");
    }

    public function storno(Request $request, Buchung $buchungseintrag): RedirectResponse
    {
        $buchung = $buchungseintrag;
        $grund = $request->validate(['grund' => ['nullable', 'string', 'max:100']])['grund'] ?? null;
        if ($bar = $this->barzahlungVon($buchung)) {
            return back()->with('fehler', "Diese Buchung gehört zur Barzahlung der Rechnung von {$bar->lieferant}. Hebe die Barzahlung dort auf.");
        }
        try {
            $s = $this->journal->storniere($buchung, $grund);
        } catch (BuchungAbgelehnt $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return to_route('buchhaltung.buchung', $s)->with('status', "Buchung {$buchung->nummer} storniert.");
    }

    /** Ledger of one account in one year, with running balance. */
    public function kontoblatt(Request $request, Konto $konto): Response
    {
        $jahr = $this->jahr($request);
        $saldo = (int) $jahr->eroeffnungssalden()->where('konto_id', $konto->id)->value('saldo_rappen');
        $eroeffnung = $saldo;
        $zeilen = Buchungszeile::where('konto_id', $konto->id)
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->where('buchungen.geschaeftsjahr_id', $jahr->id)
            ->orderBy('buchungen.datum')->orderBy('buchungen.nummer')
            ->get(['buchungszeilen.*', 'buchungen.datum', 'buchungen.nummer', 'buchungen.text'])
            ->map(function ($z) use (&$saldo) {
                $saldo += $z->soll_rappen - $z->haben_rappen;

                return [
                    'buchung_id' => $z->buchung_id,
                    'nummer' => $z->nummer,
                    'datum' => CarbonImmutable::parse($z->datum)->format('d.m.Y'),
                    'text' => $z->text,
                    'soll' => $z->soll_rappen ? Betrag::formatiere($z->soll_rappen) : '',
                    'haben' => $z->haben_rappen ? Betrag::formatiere($z->haben_rappen) : '',
                    'saldo' => $this->saldoText($saldo),
                ];
            });

        return Inertia::render('buchhaltung/kontoblatt', [
            'konto' => ['id' => $konto->id, 'nummer' => $konto->nummer, 'name' => $konto->name, 'bilanz' => $konto->istBilanzkonto()],
            'jahr' => (string) $jahr->id,
            'jahre' => Geschaeftsjahr::orderByDesc('beginn')->get()->mapWithKeys(fn ($j) => [(string) $j->id => $j->bezeichnung()]),
            'eroeffnung' => $this->saldoText($eroeffnung),
            'zeilen' => $zeilen,
            'schluss' => $this->saldoText($saldo),
        ]);
    }

    /** Balance as shown: amount with "S" (debit) or "H" (credit), the convention in Swiss bookkeeping. */
    private function saldoText(int $saldo): string
    {
        return $saldo === 0 ? '0.00' : Betrag::formatiere(abs($saldo)).($saldo > 0 ? ' S' : ' H');
    }

    private function zeile(Buchung $b): array
    {
        $soll = $b->zeilen->where('soll_rappen', '>', 0)->map(fn ($z) => $z->konto->nummer)->unique()->implode(', ');
        $haben = $b->zeilen->where('haben_rappen', '>', 0)->map(fn ($z) => $z->konto->nummer)->unique()->implode(', ');

        return [
            'id' => $b->id,
            'kostenstelle' => $b->zeilen->map(fn ($z) => $z->kostenstelle?->bezeichnung())->filter()->unique()->implode(', '),
            'nummer' => $b->nummer,
            'datum' => $b->datum->format('d.m.Y'),
            'text' => $b->text,
            'betrag' => Betrag::formatiere($b->betragRappen()),
            'konten' => "{$soll} an {$haben}",
            'storno' => $b->storno_von_id !== null,
        ];
    }

    /** The invoice whose cash payment this entry is, if any: such an entry is undone from the invoice. */
    private function barzahlungVon(Buchung $b): ?Eingangsrechnung
    {
        return $b->storno_von_id ? null : Eingangsrechnung::where('zahlung_buchung_id', $b->id)->first();
    }

    /** Where an automatic entry comes from, as a link into the CRM. */
    private function ursprung(Buchung $b): ?array
    {
        $q = $b->quelle_type ? $b->quelle : null;
        if ($bar = $this->barzahlungVon($b)) {
            return ['text' => "Barzahlung der Rechnung von {$bar->lieferant}", 'url' => "/buchhaltung/rechnungen/{$bar->id}"];
        }

        return match (true) {
            $q instanceof Bankbuchung => ['text' => 'Zahlung im Kontoauszug', 'url' => "/zahlungen/{$q->id}"],
            $q instanceof OnlineSpende => ['text' => 'Online-Spende', 'url' => "/online-spenden/{$q->id}"],
            $q instanceof Spende => ['text' => 'Spende beim Kontakt', 'url' => "/kontakte/{$q->kontakt_id}/edit"],
            $q instanceof Beitragszahlung => ['text' => 'Beitragszahlung', 'url' => '/beitraege'],
            $q instanceof Eingangsrechnung => ['text' => "Rechnung von {$q->lieferant}", 'url' => "/buchhaltung/rechnungen/{$q->id}"],
            $b->quelle_type !== null => ['text' => 'Ursprung nicht mehr vorhanden', 'url' => null],
            default => null,
        };
    }

    /** @return array<string, string> id => label, only active ones when booking */
    private function kostenstellen(bool $nurAktive): array
    {
        return Kostenstelle::when($nurAktive, fn ($q) => $q->where('aktiv', true))->orderBy('nummer')->orderBy('name')->get()
            ->mapWithKeys(fn (Kostenstelle $k) => [(string) $k->id => $k->bezeichnung()])->all();
    }

    private function jahr(Request $request): Geschaeftsjahr
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $id = $request->query('jahr');

        return ($id ? Geschaeftsjahr::find($id) : null)
            ?? $this->buchhaltung->jahrFuer(today())
            ?? Geschaeftsjahr::orderByDesc('beginn')->firstOrFail();
    }
}
