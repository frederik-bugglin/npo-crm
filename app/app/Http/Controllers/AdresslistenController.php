<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Protokoll;
use App\Services\Dokument;
use App\Services\Kontakte\Adresslisten;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ready-made lists of contacts with their exports: spreadsheet and address labels. */
class AdresslistenController extends Controller
{
    /** Ten full sheets per PDF, so that memory stays within shared hosting and no sheet is left half empty. */
    public const ETIKETTEN_PRO_TEIL = 240;

    public function __construct(private Adresslisten $listen) {}

    public function index(): Response
    {
        return Inertia::render('adresslisten/index', [
            'listen' => collect(Adresslisten::alle())->map(function (string $name, string $liste) {
                $kontakte = $this->listen->kontakte($liste);
                $kategorie = Adresslisten::kategorieId($liste);

                return [
                    'schluessel' => $liste,
                    'name' => $name,
                    'href' => '/kontakte?'.($kategorie ? "kategorie={$kategorie}" : 'mitgliedschaft=aktiv'),
                    'anzahl' => $kontakte->count(),
                    'etiketten' => $this->listen->etiketten($kontakte)->count(),
                ];
            })->values(),
            'etikettenProTeil' => self::ETIKETTEN_PRO_TEIL,
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        [$liste, $name] = $this->liste($request);
        $kontakte = $this->listen->kontakte($liste);
        $this->protokolliere('CSV', $liste, $name);

        return Csv::antwort($this->dateiname($name), Adresslisten::SPALTEN, $this->listen->zeilen($kontakte, Organisation::aktuelle()));
    }

    public function etiketten(Request $request, Dokument $dokument): HttpResponse|RedirectResponse
    {
        [$liste, $name] = $this->liste($request);
        $teil = max(1, $request->integer('teil', 1));
        $o = Organisation::aktuelle();
        $etiketten = $this->listen->etiketten($this->listen->kontakte($liste))
            ->forPage($teil, self::ETIKETTEN_PRO_TEIL)
            ->map(fn ($personen) => $this->listen->adresse($personen, $o))->values();
        if ($etiketten->isEmpty()) {
            return redirect()->route('adresslisten.index')->with('fehler', 'Auf dieser Liste ist niemand per Post erreichbar.');
        }
        $this->protokolliere('Etiketten', $liste, $name);

        return response($dokument->seite($o, 'pdf.etiketten', ['titel' => "Etiketten {$name}", 'boegen' => $etiketten->chunk(24)->map->values()]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="etiketten-'.$this->dateiname($name).'.pdf"',
        ]);
    }

    /** @return array{string, string} key and name; 404 for a list that does not exist (any more) */
    private function liste(Request $request): array
    {
        $liste = (string) $request->string('liste');
        $name = Adresslisten::alle()[$liste] ?? null;
        abort_if($name === null, 404);

        return [$liste, $name];
    }

    private function dateiname(string $name): string
    {
        return (Str::slug($name, '-', 'de') ?: 'adressliste').'-'.today()->format('Y-m-d');
    }

    /** Addresses leave the system here, so the audit trail says who took which list. */
    private function protokolliere(string $form, string $liste, string $name): void
    {
        Protokoll::create([
            'organisation_id' => Organisation::aktuelleId(),
            'user_id' => auth()->id(),
            'aktion' => "exportiert ({$form})",
            'objekt_typ' => 'Adressliste',
            'objekt_id' => Adresslisten::kategorieId($liste),
            'bezeichnung' => $name,
        ]);
    }
}
