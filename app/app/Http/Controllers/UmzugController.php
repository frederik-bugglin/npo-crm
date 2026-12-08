<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Services\Umzug\CsvImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Import from other software in three steps: upload, assign columns and check, import. */
class UmzugController extends Controller
{
    public function __construct(private CsvImport $import) {}

    public function index(): Response
    {
        return Inertia::render('umzug/index', ['arten' => CsvImport::ARTEN]);
    }

    public function hochladen(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'datei' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
            'art' => ['required', Rule::in(array_keys(CsvImport::ARTEN))],
        ], ['datei.mimes' => 'Bitte eine CSV-Datei hochladen. In Excel: «Speichern unter» und «CSV UTF-8» wählen.']);
        $id = (string) Str::uuid();
        $request->file('datei')->storeAs($this->ordner(), "{$id}.csv", 'local');

        $gelesen = $this->import->lesen(Storage::disk('local')->path($this->pfad($id)));
        if ($gelesen['kopf'] === [] || $gelesen['zeilen'] === []) {
            Storage::disk('local')->delete($this->pfad($id));

            return back()->withErrors(['datei' => 'Die Datei enthält keine Zeilen unter der Kopfzeile.']);
        }
        if (count($gelesen['zeilen']) > CsvImport::MAX_ZEILEN) {
            Storage::disk('local')->delete($this->pfad($id));

            return back()->withErrors(['datei' => 'Höchstens '.CsvImport::MAX_ZEILEN.' Zeilen pro Datei. Teile die Datei auf.']);
        }

        return redirect("/umzug/{$id}?art={$daten['art']}");
    }

    public function pruefen(Request $request, string $datei): Response
    {
        $art = $this->art($request);
        $gelesen = $this->lies($datei);
        $zuordnung = $this->zuordnung($request, $gelesen['kopf'], $art);
        $geprueft = $this->import->pruefen($gelesen['zeilen'], $zuordnung, $art);

        return Inertia::render('umzug/pruefen', [
            'datei' => $datei,
            'art' => $art,
            'artName' => CsvImport::ARTEN[$art],
            'kopf' => $gelesen['kopf'],
            'beispiel' => $gelesen['zeilen'][0] ?? [],
            'zuordnung' => collect($gelesen['kopf'])->keys()->mapWithKeys(fn ($i) => [$i => $zuordnung[$i] ?? ''])->all(),
            'ziele' => collect(CsvImport::ZIELE[$art])->map(fn ($z) => $z[0])->all(),
            'zahlen' => [
                'zeilen' => $geprueft->count(),
                'ok' => $geprueft->filter(fn ($z) => $z['fehler'] === [] && $z['dublette'] === null)->count(),
                'dubletten' => $geprueft->filter(fn ($z) => $z['fehler'] === [] && $z['dublette'] !== null)->count(),
                'fehler' => $geprueft->filter(fn ($z) => $z['fehler'] !== [])->count(),
            ],
            'neueTypen' => $art === 'kontakte' ? $this->import->neueTypen($geprueft) : [],
            'probleme' => $geprueft->filter(fn ($z) => $z['fehler'] !== [] || $z['dublette'] !== null)->take(100)->map(fn ($z) => [
                'nr' => $z['nr'],
                'name' => trim(($z['werte']['nachname'] ?? '').' '.($z['werte']['vorname'] ?? '')) ?: ($z['werte']['firma'] ?? $z['werte']['email'] ?? '–'),
                'fehler' => $z['fehler'],
                'dublette' => $z['dublette'],
            ])->values(),
            'vorschau' => $geprueft->filter(fn ($z) => $z['fehler'] === [])->take(5)->map(fn ($z) => array_filter(
                collect($z['werte'])->only(array_keys(CsvImport::ZIELE[$art]))->all(), fn ($v) => $v !== null && $v !== '',
            ))->values(),
        ]);
    }

    public function importieren(Request $request, string $datei): RedirectResponse
    {
        $art = $this->art($request);
        $gelesen = $this->lies($datei);
        // Claim the file first: a double click or a second tab finds it gone and imports nothing.
        $platte = Storage::disk('local');
        $laeuft = $this->pfad($datei).'.laeuft';
        abort_unless(@rename($platte->path($this->pfad($datei)), $platte->path($laeuft)), 404);
        try {
            $dubletten = $request->boolean('dubletten_anlegen');
            $geprueft = $this->import->pruefen($gelesen['zeilen'], $this->zuordnung($request, $gelesen['kopf'], $art), $art);
            $zahl = $this->import->importieren($geprueft, $art, $dubletten);
        } catch (\Throwable $e) {
            @rename($platte->path($laeuft), $platte->path($this->pfad($datei)));

            throw $e;
        }
        $platte->delete($laeuft);

        return redirect($art === 'kontakte' ? '/kontakte' : '/verdankungen')
            ->with('status', "{$zahl['angelegt']} ".($art === 'kontakte' ? 'Kontakte' : 'Spenden').' importiert.'
                .($zahl['uebersprungen'] ? ' '.($zahl['uebersprungen'] === 1 ? '1 Zeile' : "{$zahl['uebersprungen']} Zeilen").' übersprungen (Fehler oder Dubletten).' : ''));
    }

    public function verwerfen(string $datei): RedirectResponse
    {
        $this->lies($datei);
        Storage::disk('local')->delete($this->pfad($datei));

        return redirect('/umzug')->with('status', 'Datei verworfen.');
    }

    /** Empty CSV with the column names the import recognises, for people starting from a spreadsheet. */
    public function vorlage(string $art): StreamedResponse
    {
        abort_unless(isset(CsvImport::ZIELE[$art]), 404);
        $kopf = collect(CsvImport::ZIELE[$art])->map(fn ($z) => $z[0])->values()->all();

        return response()->streamDownload(function () use ($kopf) {
            echo "\xEF\xBB\xBF".implode(';', $kopf)."\r\n";
        }, "vorlage-{$art}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function art(Request $request): string
    {
        $art = (string) $request->input('art', $request->query('art', 'kontakte'));

        return isset(CsvImport::ARTEN[$art]) ? $art : 'kontakte';
    }

    /** Column mapping from the request, otherwise guessed from the header. */
    private function zuordnung(Request $request, array $kopf, string $art): array
    {
        $eingabe = $request->input('zuordnung');
        if (! is_array($eingabe)) {
            return $this->import->vorschlag($kopf, $art);
        }

        return collect($eingabe)->only(array_keys($kopf))
            ->filter(fn ($feld) => is_string($feld) && isset(CsvImport::ZIELE[$art][$feld]))->all();
    }

    private function lies(string $datei): array
    {
        abort_unless(Str::isUuid($datei) && Storage::disk('local')->exists($this->pfad($datei)), 404);

        return $this->import->lesen(Storage::disk('local')->path($this->pfad($datei)));
    }

    // Uploads live per organisation, so an id from another organisation leads nowhere.
    private function ordner(): string
    {
        return 'importe/organisation-'.Organisation::aktuelleId();
    }

    private function pfad(string $datei): string
    {
        return $this->ordner()."/{$datei}.csv";
    }
}
