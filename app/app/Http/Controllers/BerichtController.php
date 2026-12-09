<?php

namespace App\Http\Controllers;

use App\Models\Buchung;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Services\Buchhaltung\Berichte;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\Journal;
use App\Services\Dokument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BerichtController extends Controller
{
    public function __construct(private Berichte $berichte) {}

    public function index(Request $request): Response
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $jahr = $this->jahr($request);
        $jahre = Geschaeftsjahr::orderByDesc('beginn')->get();
        $fer = $request->query('form') === 'fer21';

        return Inertia::render('buchhaltung/berichte', [
            'jahr' => ['id' => $jahr->id, 'bezeichnung' => $jahr->bezeichnung(), 'zeitraum' => $jahr->beginn->format('d.m.Y').' bis '.$jahr->ende->format('d.m.Y'), 'abgeschlossen' => $jahr->istAbgeschlossen()],
            'vorjahr' => $this->berichte->vorjahr($jahr)?->bezeichnung(),
            'jahre' => $jahre->mapWithKeys(fn (Geschaeftsjahr $j) => [(string) $j->id => $j->bezeichnung().($j->istAbgeschlossen() ? ' (abgeschlossen)' : '')]),
            'bericht' => $this->berichte->bericht($jahr),
            'fonds' => $this->berichte->fonds($jahr),
            'hindernis' => $this->berichte->hindernis($jahr),
            'aufhebbar' => $jahr->istAbgeschlossen() && ! Geschaeftsjahr::where('beginn', '>', $jahr->beginn)->whereNotNull('abgeschlossen_am')->exists(),
            'ungeklaert' => $this->ungeklaert($jahr),
            'form' => $fer ? 'fer21' : 'einfach',
            'fer21' => $fer ? $this->berichte->fer21($jahr) : null,
            'texte' => ['anhang' => (string) $jahr->anhang, 'leistungsbericht' => (string) $jahr->leistungsbericht],
        ]);
    }

    public function pdf(Request $request, Dokument $dokument): HttpResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $jahr = $this->jahr($request);
        $pdf = $request->query('form') === 'fer21' ? $dokument->seite(Organisation::aktuelle(), 'pdf.jahresrechnung-fer21', [
            'titel' => 'Jahresrechnung '.$jahr->bezeichnung(),
            'jahr' => $jahr,
            'vorjahr' => $this->berichte->vorjahr($jahr)?->bezeichnung(),
            'fer' => $this->berichte->fer21($jahr),
        ]) : $dokument->seite(Organisation::aktuelle(), 'pdf.jahresrechnung', [
            'titel' => 'Jahresrechnung '.$jahr->bezeichnung(),
            'jahr' => $jahr,
            'vorjahr' => $this->berichte->vorjahr($jahr)?->bezeichnung(),
            'bericht' => $this->berichte->bericht($jahr),
            'fonds' => $this->berichte->fonds($jahr),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="jahresrechnung-'.str_replace('/', '-', $jahr->bezeichnung()).'.pdf"',
        ]);
    }

    /** Account balances of a year, for a spreadsheet or the accountant. */
    public function saldenCsv(Request $request, Journal $journal): StreamedResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $jahr = $this->jahr($request);
        $salden = $journal->salden($jahr);
        $zeilen = Konto::orderBy('nummer')->get()->map(fn (Konto $k) => [$k->nummer, $k->name, Konto::ARTEN[$k->art], self::betrag($salden[$k->id] ?? 0)]);

        return $this->csv('saldenliste-'.$jahr->bezeichnung(), ['Konto', 'Bezeichnung', 'Art', 'Saldo (Soll positiv)'], $zeilen->all());
    }

    public function journalCsv(Request $request): StreamedResponse
    {
        abort_unless(Buchhaltung::istEingerichtet(), 404);
        $jahr = $this->jahr($request);
        $zeilen = [];
        Buchung::where('geschaeftsjahr_id', $jahr->id)->with(['zeilen.konto', 'zeilen.kostenstelle'])->orderBy('nummer')
            ->each(function (Buchung $b) use (&$zeilen) {
                foreach ($b->zeilen as $z) {
                    $zeilen[] = [$b->nummer, $b->datum->format('d.m.Y'), $b->text, $z->konto?->nummer, $z->konto?->name, $z->kostenstelle?->bezeichnung(), self::betrag($z->soll_rappen), self::betrag($z->haben_rappen)];
                }
            });

        return $this->csv('journal-'.$jahr->bezeichnung(), ['Nummer', 'Datum', 'Text', 'Konto', 'Bezeichnung', 'Kostenstelle', 'Soll', 'Haben'], $zeilen);
    }

    /** Notes and performance report of a year, part of the accounts under Swiss GAAP FER 21. */
    public function texte(Request $request, Geschaeftsjahr $geschaeftsjahr): RedirectResponse
    {
        $d = $request->validate(['anhang' => ['nullable', 'string', 'max:20000'], 'leistungsbericht' => ['nullable', 'string', 'max:20000']], [], ['anhang' => 'Anhang', 'leistungsbericht' => 'Leistungsbericht']);
        $geschaeftsjahr->update(['anhang' => $d['anhang'] ?? null, 'leistungsbericht' => $d['leistungsbericht'] ?? null]);

        return back()->with('status', 'Anhang und Leistungsbericht gespeichert.');
    }

    public function abschliessen(Geschaeftsjahr $geschaeftsjahr): RedirectResponse
    {
        try {
            $folgejahr = $this->berichte->abschliessen($geschaeftsjahr);
        } catch (InvalidArgumentException $e) {
            return back()->with('fehler', $e->getMessage());
        }
        Protokoll::schreibe('Geschäftsjahr abgeschlossen', $geschaeftsjahr);

        return back()->with('status', 'Geschäftsjahr '.$geschaeftsjahr->bezeichnung().' abgeschlossen. '.$folgejahr->bezeichnung().' beginnt mit den Schlussbeständen.');
    }

    public function aufheben(Geschaeftsjahr $geschaeftsjahr): RedirectResponse
    {
        try {
            $this->berichte->aufheben($geschaeftsjahr);
        } catch (InvalidArgumentException $e) {
            return back()->with('fehler', $e->getMessage());
        }
        Protokoll::schreibe('Abschluss aufgehoben', $geschaeftsjahr);

        return back()->with('status', 'Abschluss aufgehoben. Schliesse das Jahr nach den Korrekturen wieder ab, damit das Folgejahr die neuen Bestände übernimmt.');
    }

    private function jahr(Request $request): Geschaeftsjahr
    {
        $id = $request->query('jahr');
        if ($id) {
            return Geschaeftsjahr::findOrFail($id);
        }

        return app(Buchhaltung::class)->jahrFuer(today()) ?? Geschaeftsjahr::orderByDesc('beginn')->firstOrFail();
    }

    /** Balance of the clearing account: payments still waiting for a purpose. */
    private function ungeklaert(Geschaeftsjahr $jahr): int
    {
        $konto = Konto::mitRolle('ungeklaert');

        return $konto ? app(Journal::class)->saldo($konto, $jahr) : 0;
    }

    private static function betrag(int $rappen): string
    {
        return number_format($rappen / 100, 2, '.', '');
    }

    /** Semicolon CSV with BOM for Excel; text cells cannot start a formula. */
    private function csv(string $name, array $kopf, array $zeilen): StreamedResponse
    {
        $schutz = fn ($w) => is_string($w) && $w !== '' && ! is_numeric($w) && in_array($w[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$w : $w;

        return response()->streamDownload(function () use ($kopf, $zeilen, $schutz) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $kopf, ';');
            foreach ($zeilen as $z) {
                fputcsv($out, array_map($schutz, $z), ';');
            }
            fclose($out);
        }, str_replace('/', '-', $name).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
