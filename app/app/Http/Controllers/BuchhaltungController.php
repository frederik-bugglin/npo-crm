<?php

namespace App\Http\Controllers;

use App\Models\Bankbuchung;
use App\Models\Buchungszeile;
use App\Models\Eingangsrechnung;
use App\Models\Eroeffnungssaldo;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Organisation;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\Verbuchung;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Setting up the books: start, chart of accounts, opening balances. */
class BuchhaltungController extends Controller
{
    public const MONATE = [1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April', 5 => 'Mai', 6 => 'Juni', 7 => 'Juli', 8 => 'August', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember'];

    public function __construct(private Buchhaltung $buchhaltung) {}

    public function index(): Response
    {
        $o = Organisation::aktuelle();
        if (! Buchhaltung::istEingerichtet($o)) {
            return Inertia::render('buchhaltung/einrichten', ['monate' => self::MONATE, 'jahr' => now()->year]);
        }

        return Inertia::render('buchhaltung/index', [
            'jahre' => Geschaeftsjahr::orderByDesc('beginn')->get()->map(fn (Geschaeftsjahr $j) => [
                'id' => $j->id,
                'bezeichnung' => $j->bezeichnung(),
                'zeitraum' => $j->beginn->format('d.m.Y').' bis '.$j->ende->format('d.m.Y'),
                'abgeschlossen' => $j->istAbgeschlossen(),
            ]),
            'konten' => Konto::count(),
            'eroeffnung' => $this->buchhaltung->erstesJahr()->eroeffnungssalden()->exists(),
            'debitoren' => $o->debitoren_fuehren,
            'freigabeZwei' => (bool) $o->freigabe_zwei,
            'naechstes' => auth()->user()->darfBearbeiten() ? $this->naechstes() : [],
        ]);
    }

    /** What is waiting for the treasurer, most urgent first; only entries with something to do. */
    private function naechstes(): array
    {
        $rechnungen = fn () => Eingangsrechnung::query();
        $mehrzahl = fn (int $n, string $eins, string $mehr) => $n === 1 ? $eins : $mehr;
        $eintraege = [];

        $ueberfaellig = $rechnungen()->whereIn('status', ['offen', 'freigegeben'])->whereDate('faellig_am', '<', today())->count();
        if ($ueberfaellig) {
            $eintraege[] = ['href' => '/buchhaltung/rechnungen', 'anzahl' => $ueberfaellig, 'dringend' => true,
                'titel' => $mehrzahl($ueberfaellig, 'Rechnung überfällig', 'Rechnungen überfällig'), 'text' => 'Fälligkeit verpasst, bald bezahlen.'];
        }
        $ungeklaert = Bankbuchung::pruefliste()->count();
        if ($ungeklaert) {
            $eintraege[] = ['href' => '/zahlungen', 'anzahl' => $ungeklaert, 'dringend' => false,
                'titel' => $mehrzahl($ungeklaert, 'Zahlung ungeklärt', 'Zahlungen ungeklärt'), 'text' => 'Aus dem Kontoauszug, noch keiner Person oder keinem Zweck zugeordnet.'];
        }
        $spesen = $rechnungen()->where('status', 'eingereicht')->count();
        if ($spesen) {
            $eintraege[] = ['href' => '/buchhaltung/rechnungen', 'anzahl' => $spesen, 'dringend' => false,
                'titel' => $mehrzahl($spesen, 'Spesenabrechnung zu prüfen', 'Spesenabrechnungen zu prüfen'), 'text' => 'Eingereicht über den persönlichen Link, Quittungen ansehen und buchen.'];
        }
        $freigabe = $rechnungen()->where('status', 'offen')->count();
        if ($freigabe) {
            $eintraege[] = ['href' => '/buchhaltung/rechnungen', 'anzahl' => $freigabe, 'dringend' => false,
                'titel' => $mehrzahl($freigabe, 'Rechnung zur Freigabe', 'Rechnungen zur Freigabe'), 'text' => 'Erfasst, aber noch nicht zum Bezahlen freigegeben.'];
        }
        $zahlbar = $rechnungen()->where('status', 'freigegeben')->whereNotNull('iban');
        $anzahl = (clone $zahlbar)->count();
        if ($anzahl) {
            $eintraege[] = ['href' => '/buchhaltung/rechnungen', 'anzahl' => $anzahl, 'dringend' => false,
                'titel' => $mehrzahl($anzahl, 'Zahlung bereit', 'Zahlungen bereit'), 'text' => 'Freigegeben, zusammen '.Betrag::mitWaehrung((int) $zahlbar->sum('betrag_rappen')).'. Zahlungsdatei für das E-Banking erstellen.'];
        }
        if (! $this->buchhaltung->erstesJahr()->eroeffnungssalden()->exists()) {
            $eintraege[] = ['href' => '/buchhaltung/eroeffnung', 'anzahl' => null, 'dringend' => false,
                'titel' => 'Anfangsbestände erfassen', 'text' => 'Bank, Kasse und weitere Bestände zu Beginn des ersten Geschäftsjahrs.'];
        }

        return $eintraege;
    }

    public function einrichten(Request $request): RedirectResponse
    {
        abort_if(Buchhaltung::istEingerichtet(), 409);
        $d = $request->validate([
            'jahr' => ['required', 'integer', 'between:2000,2100'],
            'monat' => ['required', 'integer', 'between:1,12'],
        ], [], ['jahr' => 'erstes Geschäftsjahr', 'monat' => 'Beginn des Geschäftsjahrs']);
        $this->buchhaltung->einrichten(Organisation::aktuelle(), (int) $d['jahr'], (int) $d['monat']);

        return to_route('buchhaltung.eroeffnung')->with('status', 'Buchhaltung eingerichtet. Erfasse jetzt die Anfangsbestände.');
    }

    public function einstellungen(Request $request): RedirectResponse
    {
        $d = $request->validate(['debitoren' => ['boolean'], 'freigabe_zwei' => ['boolean']]);
        $o = Organisation::aktuelle();
        $meldungen = [];
        if (array_key_exists('freigabe_zwei', $d)) {
            // Only the administration decides how many people release a payment, not the cashier it binds.
            abort_unless($request->user()->istAdministration(), 403);
            if ((bool) $d['freigabe_zwei'] !== (bool) $o->freigabe_zwei) {
                $o->update(['freigabe_zwei' => (bool) $d['freigabe_zwei']]);
                $meldungen[] = $o->freigabe_zwei ? 'Zahlungen brauchen jetzt die Freigabe von zwei Personen.' : 'Zahlungen brauchen jetzt eine Freigabe.';
            }
        }
        if (array_key_exists('debitoren', $d) && (bool) $d['debitoren'] !== $o->debitoren_fuehren) {
            $o->update(['debitoren_fuehren' => (bool) $d['debitoren']]);
            // Membership fees in open years are booked again the new way; closed years stay as they are.
            $z = app(Verbuchung::class)->alles();
            $meldungen[] = ($o->debitoren_fuehren ? 'Offene Beiträge stehen jetzt als Debitoren in der Bilanz.' : 'Beiträge werden jetzt erst bei der Zahlung gebucht.')
                ." {$z['gebucht']} Buchungen nachgeführt.";
        }

        return back()->with('status', $meldungen ? implode(' ', $meldungen) : 'Nichts geändert.');
    }

    public function konten(): Response
    {
        $this->eingerichtet();

        return Inertia::render('buchhaltung/konten', [
            'gruppen' => collect(Konto::ARTEN)->map(fn ($titel, $art) => [
                'art' => $art,
                'titel' => $titel,
                'konten' => Konto::where('art', $art)->orderBy('nummer')->get()->map(fn (Konto $k) => [
                    'id' => $k->id, 'nummer' => $k->nummer, 'name' => $k->name, 'aktiv' => $k->aktiv, 'pflicht' => $k->kostenstelle_pflicht,
                    'rolle' => $k->rolle ? Konto::ROLLEN[$k->rolle] : null,
                ]),
            ])->values(),
        ]);
    }

    public function kontoNeu(): Response
    {
        $this->eingerichtet();

        return Inertia::render('buchhaltung/konto', ['konto' => ['nummer' => '', 'name' => '', 'art' => 'aufwand', 'aktiv' => true, 'kostenstelle_pflicht' => false, 'funktionen' => null], 'arten' => Konto::ARTEN, 'funktionen' => Konto::FUNKTIONEN]);
    }

    public function kontoBearbeiten(Konto $konto): Response
    {
        return Inertia::render('buchhaltung/konto', [
            'konto' => [...$konto->only('id', 'nummer', 'name', 'art', 'aktiv', 'kostenstelle_pflicht', 'funktionen'), 'rolle' => $konto->rolle ? Konto::ROLLEN[$konto->rolle] : null],
            'arten' => Konto::ARTEN,
            'funktionen' => Konto::FUNKTIONEN,
            'loeschbar' => $this->loeschbar($konto),
        ]);
    }

    public function kontoSpeichern(Request $request): RedirectResponse
    {
        $this->eingerichtet();
        Konto::create($this->validiere($request));

        return to_route('buchhaltung.konten')->with('status', 'Konto gespeichert.');
    }

    public function kontoAktualisieren(Request $request, Konto $konto): RedirectResponse
    {
        $d = $this->validiere($request, $konto);
        // Automatic bookings rely on accounts with a role; their kind and availability stay fixed.
        if ($konto->rolle) {
            $d['art'] = $konto->art;
            $d['aktiv'] = true;
        } elseif ($d['art'] !== $konto->art && $this->bebucht($konto)) {
            throw ValidationException::withMessages(['art' => 'Das Konto hat schon Bestände oder Buchungen. Die Art lässt sich nicht mehr ändern.']);
        }
        $konto->update($d);

        return to_route('buchhaltung.konten')->with('status', 'Konto gespeichert.');
    }

    /** Books existing data and checks that every money record has its entry. */
    public function nachfuehren(Verbuchung $verbuchung): RedirectResponse
    {
        $this->eingerichtet();
        $z = $verbuchung->alles();
        $text = $z['gebucht'] === 0 ? 'Alles war schon verbucht.' : "{$z['gebucht']} Buchungen erstellt oder nachgeführt.";
        if ($z['uebersprungen'] > 0) {
            $text .= " {$z['uebersprungen']} Zahlungen liegen vor dem ersten oder in einem abgeschlossenen Geschäftsjahr und bleiben unverbucht.";
        }

        return back()->with('status', $text);
    }

    public function kontoLoeschen(Konto $konto): RedirectResponse
    {
        if (! $this->loeschbar($konto)) {
            return back()->with('fehler', 'Dieses Konto wird verwendet. Setze es stattdessen auf «nicht mehr verwenden».');
        }
        $konto->delete();

        return to_route('buchhaltung.konten')->with('status', 'Konto gelöscht.');
    }

    public function eroeffnung(): Response
    {
        $this->eingerichtet();
        $jahr = $this->buchhaltung->erstesJahr();
        $salden = $jahr->eroeffnungssalden()->pluck('saldo_rappen', 'konto_id');
        $kapital = Konto::mitRolle('kapital');

        return Inertia::render('buchhaltung/eroeffnung', [
            'jahr' => ['bezeichnung' => $jahr->bezeichnung(), 'beginn' => $jahr->beginn->format('d.m.Y'), 'abgeschlossen' => $jahr->istAbgeschlossen()],
            'konten' => Konto::whereIn('art', ['aktiv', 'passiv'])->where('aktiv', true)->whereKeyNot($kapital->id)->orderBy('nummer')->get()
                ->map(fn (Konto $k) => [
                    'id' => $k->id, 'nummer' => $k->nummer, 'name' => $k->name, 'art' => $k->art,
                    'betrag' => isset($salden[$k->id]) ? Betrag::formatiere(abs($salden[$k->id])) : '',
                ]),
            'kapital' => ['nummer' => $kapital->nummer, 'name' => $kapital->name],
        ]);
    }

    public function eroeffnungSpeichern(Request $request): RedirectResponse
    {
        $this->eingerichtet();
        $eingaben = (array) $request->input('betraege', []);
        $betraege = [];
        $fehler = [];
        foreach ($eingaben as $id => $text) {
            $rappen = Betrag::lies(is_string($text) ? trim($text) : $text);
            if ($text !== null && trim((string) $text) !== '' && ($rappen === null || $rappen < 0)) {
                $fehler["betraege.{$id}"] = 'Bitte einen Betrag wie 1250 oder 1250.50 eingeben.';
            }
            $betraege[(int) $id] = $rappen ?? 0;
        }
        if ($fehler) {
            throw ValidationException::withMessages($fehler);
        }
        $this->buchhaltung->eroeffnungSpeichern($this->buchhaltung->erstesJahr(), $betraege);

        return to_route('buchhaltung.index')->with('status', 'Anfangsbestände gespeichert.');
    }

    /** The split of an expense account by function; empty means not decided yet. */
    private function funktionen(Request $request): ?array
    {
        $request->validate(['funktionen' => ['nullable', 'array'], 'funktionen.*' => ['nullable', 'integer', 'between:0,100']],
            ['funktionen.*.integer' => 'Bitte ganze Prozent eingeben.', 'funktionen.*.between' => 'Prozent zwischen 0 und 100.']);
        $anteile = [];
        foreach (array_keys(Konto::FUNKTIONEN) as $f) {
            if ($p = (int) $request->input("funktionen.$f")) {
                $anteile[$f] = $p;
            }
        }
        if ($anteile !== [] && array_sum($anteile) !== 100) {
            throw ValidationException::withMessages(['funktionen' => 'Die Anteile müssen zusammen 100 Prozent ergeben, jetzt sind es '.array_sum($anteile).'.']);
        }

        return $anteile ?: null;
    }

    private function validiere(Request $request, ?Konto $konto = null): array
    {
        $d = $request->validate([
            'nummer' => ['required', 'string', 'regex:/^\d{3,6}$/', Rule::unique('konten')->where('organisation_id', Organisation::aktuelleId())->ignore($konto?->id)],
            'name' => ['required', 'string', 'max:100'],
            'art' => ['required', Rule::in(array_keys(Konto::ARTEN))],
            'aktiv' => ['boolean'],
            'kostenstelle_pflicht' => ['boolean'],
        ], ['nummer.regex' => 'Die Kontonummer besteht aus 3 bis 6 Ziffern, z.B. 6520.', 'nummer.unique' => 'Diese Kontonummer gibt es schon.'], ['nummer' => 'Kontonummer', 'name' => 'Bezeichnung', 'art' => 'Art']);
        $d['aktiv'] = $request->boolean('aktiv', true);
        $d['kostenstelle_pflicht'] = $request->boolean('kostenstelle_pflicht') && in_array($konto?->art ?? $d['art'], ['ertrag', 'aufwand'], true);
        $d['funktionen'] = ($konto?->art ?? $d['art']) === 'aufwand' ? $this->funktionen($request) : null;

        return $d;
    }

    private function loeschbar(Konto $konto): bool
    {
        return ! $konto->rolle && ! $this->bebucht($konto);
    }

    private function bebucht(Konto $konto): bool
    {
        return Eroeffnungssaldo::where('konto_id', $konto->id)->exists() || Buchungszeile::where('konto_id', $konto->id)->exists();
    }

    private function eingerichtet(): void
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
    }
}
