<?php

namespace App\Http\Controllers;

use App\Models\Anrede;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\SelbstpflegeAnfrage;
use App\Services\Dokument;
use App\Services\Selbstpflege\Selbstpflege;
use App\Services\Versand\Versand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Rounds of "please check your details" and the list of suggested changes to accept or reject. */
class SelbstpflegeController extends Controller
{
    public const FELDNAMEN = [
        'anrede' => 'Anrede', 'titel' => 'Titel', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'firma' => 'Organisation',
        'adresszusatz' => 'Adresszusatz', 'strasse' => 'Strasse', 'postfach' => 'Postfach', 'plz' => 'PLZ', 'ort' => 'Ort',
        'land' => 'Land', 'email' => 'E-Mail', 'telefon' => 'Telefon',
    ];

    public function __construct(private Selbstpflege $selbstpflege) {}

    public function index(Request $request): Response
    {
        $auswahl = array_key_exists((string) $request->query('auswahl'), Selbstpflege::AUSWAHL) ? $request->query('auswahl') : 'mitglieder';
        $empfaenger = $this->selbstpflege->empfaenger($auswahl);

        $pruefen = SelbstpflegeAnfrage::where('status', 'eingereicht')->with('kontakt')->orderBy('eingereicht_am')->get()
            ->map(function (SelbstpflegeAnfrage $a) {
                $konflikte = $this->selbstpflege->konflikte($a);

                return [
                    'id' => $a->id,
                    'version' => $a->version(),
                    'kontakt_id' => $a->kontakt_id,
                    'name' => $a->kontakt->listenname(),
                    'eingereicht' => $a->eingereicht_am->format('Y-m-d'),
                    'nachricht' => $a->nachricht,
                    'aenderungen' => collect($a->aenderungen ?? [])->map(fn ($w, $feld) => [
                        'feld' => $feld,
                        'name' => self::FELDNAMEN[$feld] ?? $feld,
                        'alt' => $this->anzeige($feld, $w[0]),
                        'neu' => $this->anzeige($feld, $w[1]),
                        'aktuell' => in_array($feld, $konflikte, true) ? $this->anzeige($feld, (string) $a->kontakt->{$feld}) : null,
                    ])->values(),
                ];
            });

        return Inertia::render('selbstpflege/index', [
            'pruefen' => $pruefen,
            'runden' => $this->selbstpflege->runden(),
            'auswahl' => $auswahl,
            'auswahlen' => Selbstpflege::AUSWAHL,
            'empfaenger' => ['erreichbar' => $empfaenger['erreichbar']->count(), 'ohne' => $empfaenger['ohne']->count(), 'laufend' => $empfaenger['laufend'],
                'email' => $empfaenger['erreichbar']->filter(fn (Kontakt $k) => $k->istPerMailErreichbar())->count()],
            'vorschlag' => [
                'titel' => 'Angaben prüfen '.(today()->month >= 9 ? today()->year : today()->year - 1),
                'frist' => today()->addDays(21)->format('Y-m-d'),
            ],
        ]);
    }

    public function starten(Request $request, Versand $versand): RedirectResponse
    {
        $daten = $request->validate([
            'titel' => ['required', 'string', 'max:100'],
            'frist' => ['required', 'date', 'after:today'],
            'auswahl' => ['required', Rule::in(array_keys(Selbstpflege::AUSWAHL))],
        ], ['frist.after' => 'Die Frist muss in der Zukunft liegen.'], ['frist' => 'Frist']);
        $ergebnis = $this->selbstpflege->starten($versand, $daten['titel'], $daten['frist'], $daten['auswahl']);

        return back()->with('status', VersandController::zusammenfassung($ergebnis['zahl'], 'Anfragen'));
    }

    public function uebernehmen(Request $request, SelbstpflegeAnfrage $anfrage): RedirectResponse
    {
        abort_unless($anfrage->status === 'eingereicht', 409);
        $daten = $request->validate(['felder' => ['nullable', 'array'], 'felder.*' => ['string'], 'version' => ['required', 'string']]);
        if (! hash_equals($anfrage->version(), $daten['version'])) {
            return back()->with('fehler', "{$anfrage->kontakt->anzeigename()} hat die Angaben inzwischen nochmals geschickt. Prüf die neue Fassung.");
        }
        $this->selbstpflege->uebernehmen($anfrage, $daten['felder'] ?? null);

        return back()->with('status', "Angaben von {$anfrage->kontakt->anzeigename()} übernommen.");
    }

    public function ablehnen(SelbstpflegeAnfrage $anfrage): RedirectResponse
    {
        abort_unless($anfrage->status === 'eingereicht', 409);
        $this->selbstpflege->ablehnen($anfrage);

        return back()->with('status', "Änderung von {$anfrage->kontakt->anzeigename()} abgelehnt.");
    }

    /** Accepts all suggestions without a message and without conflicting edits in the CRM. */
    public function alleUebernehmen(Request $request): RedirectResponse
    {
        // Only what was on screen: requests sent again meanwhile stay in the list.
        $gesehen = $request->validate(['versionen' => ['required', 'array'], 'versionen.*' => ['string']])['versionen'];
        $klar = SelbstpflegeAnfrage::where('status', 'eingereicht')->whereNull('nachricht')->whereIn('id', array_keys($gesehen))->with('kontakt')->get()
            ->filter(fn ($a) => hash_equals($a->version(), (string) $gesehen[$a->id]) && $this->selbstpflege->konflikte($a) === []);
        $klar->each(fn ($a) => $this->selbstpflege->uebernehmen($a));
        $rest = SelbstpflegeAnfrage::where('status', 'eingereicht')->count();

        return back()->with('status', "{$klar->count()} Änderungen übernommen.".($rest ? " {$rest} mit Nachricht oder Widerspruch prüfst du einzeln." : ''));
    }

    /** Example letter of a request, to check text and layout. */
    public function vorschau(SelbstpflegeAnfrage $anfrage, Dokument $dokument): HttpResponse
    {
        return response($dokument->briefe(Organisation::aktuelle(), [$this->selbstpflege->brief($anfrage)]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="angaben-pruefen.pdf"',
        ]);
    }

    private function anzeige(string $feld, string $wert): string
    {
        return match ($feld) {
            'anrede' => Anrede::optionen()[$wert] ?? $wert,
            'land' => Kontakt::LAENDER[$wert] ?? $wert,
            default => $wert,
        };
    }
}
