<?php

namespace App\Http\Controllers;

use App\Models\Bescheinigung;
use App\Models\Organisation;
use App\Models\Sendung;
use App\Models\Spende;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use App\Services\Versand\Versand;
use App\Support\Betrag;
use App\Support\PdfTeile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Yearly donation receipts: preview with things to check, issue, correct, print and send. */
class BescheinigungController extends Controller
{
    public const STATUS = [
        'neu' => 'Wird ausgestellt',
        'ausgestellt' => 'Ausgestellt',
        'geaendert' => 'Geändert seit Ausstellung',
        'unter_minimum' => 'Unter dem Mindestbetrag',
        'ohne_zuwendung' => 'Keine gültigen Zuwendungen mehr',
        'widerrufen' => 'Widerrufen, Person informieren',
    ];

    public function __construct(private Bescheinigungslauf $lauf) {}

    public function index(Request $request): Response
    {
        // Until summer the receipts of the past year are the current task.
        $standard = today()->month <= 6 ? today()->year - 1 : today()->year;
        $jahr = (int) ($request->query('jahr') ?: $standard);
        $vorschau = $this->lauf->vorschau($jahr);
        $zeilen = $vorschau['zeilen'];
        $gueltige = Bescheinigung::gueltig()->where('jahr', $jahr);

        $jahre = Spende::query()->selectRaw('DISTINCT '.$this->jahrSql('datum').' AS j')->pluck('j')->map(fn ($j) => (int) $j)
            ->push($standard, $jahr)->unique()->sortDesc()->values();

        return Inertia::render('bescheinigungen/index', [
            'jahr' => $jahr,
            'jahre' => $jahre->mapWithKeys(fn ($j) => [(string) $j => (string) $j])->all(),
            'zeilen' => $zeilen->map(fn ($z) => [
                'kontakt_id' => $z['kontakt']->id,
                'name' => $z['kontakt']->listenname(),
                'betrag' => Betrag::formatiere($z['betrag_rappen']),
                'anzahl' => $z['anzahl'],
                'status' => $z['status'],
                'status_text' => self::STATUS[$z['status']],
                'hinweise' => $z['hinweise'],
                'bescheinigung' => $z['bescheinigung'] ? [
                    'id' => $z['bescheinigung']->id,
                    'nummer' => $z['bescheinigung']->nummer,
                    'version' => $z['bescheinigung']->version,
                    'betrag' => Betrag::formatiere($z['bescheinigung']->betrag_rappen),
                ] : null,
            ]),
            'zahlen' => [
                ...collect(array_keys(self::STATUS))->mapWithKeys(fn ($s) => [$s => $zeilen->where('status', $s)->count()])->all(),
                'offene_pruefungen' => $vorschau['offene_pruefungen'],
                'total' => Betrag::formatiere($vorschau['total_rappen']),
                'unversendet' => (clone $gueltige)->whereNotIn('id', Sendung::where('art', 'spendenbescheinigung')->select('bezug_id'))->count(),
                'gueltig' => (clone $gueltige)->count(),
            ],
            'minimum' => Betrag::formatiere(Organisation::aktuelle()->bescheinigung_minimum_rappen),
        ]);
    }

    public function erstellen(Request $request): RedirectResponse
    {
        $jahr = $this->jahr($request);
        $neu = $this->lauf->erstelle($jahr);

        return back()->with('status', $neu->isEmpty()
            ? 'Keine neuen Bescheinigungen nötig.'
            : "{$neu->count()} Bescheinigungen {$jahr} ausgestellt. Verschicke sie mit «Bescheinigungen versenden».");
    }

    /** New versions for every receipt whose donations changed after it was issued. */
    public function korrigieren(Request $request): RedirectResponse
    {
        $jahr = $this->jahr($request);
        $geaendert = $this->lauf->vorschau($jahr)['zeilen']->where('status', 'geaendert');
        $neu = $geaendert->map(fn ($z) => $this->lauf->korrigiere($z['bescheinigung']))->filter();

        return back()->with('status', $neu->isEmpty()
            ? 'Keine Bescheinigung musste korrigiert werden.'
            : "{$neu->count()} korrigierte Bescheinigungen ausgestellt. Sie ersetzen die früheren und gehen beim nächsten Versand mit.");
    }

    /** Revokes receipts whose donations were all reversed; they are no longer sent or printed. */
    public function widerrufen(Request $request): RedirectResponse
    {
        $zahl = $this->lauf->widerrufe($this->jahr($request))->count();

        return back()->with('status', $zahl === 0
            ? 'Keine Bescheinigung musste widerrufen werden.'
            : "{$zahl} Bescheinigungen widerrufen. Informiere die Betroffenen persönlich, dass die frühere Bescheinigung nicht mehr gilt.");
    }

    public function pdf(Request $request): HttpResponse
    {
        $jahr = $this->jahr($request);
        $liste = Bescheinigung::gueltig()->where('jahr', $jahr)->with('kontakt')->get()->sortBy(fn ($b) => $b->kontakt->listenname())->values();
        abort_if($liste->isEmpty(), 404);

        $teil = $request->integer('teil') ?: null;

        return $this->alsPdf($this->lauf->pdf(PdfTeile::teil($liste, $teil)), "spendenbescheinigungen-{$jahr}".($teil ? "-teil-{$teil}" : '').'.pdf');
    }

    public function einzelPdf(Bescheinigung $bescheinigung): HttpResponse
    {
        return $this->alsPdf($this->lauf->pdf(collect([$bescheinigung])), "spendenbescheinigung-{$bescheinigung->nummer}-{$bescheinigung->version}.pdf");
    }

    public function versenden(Request $request, Versand $versand): RedirectResponse
    {
        $jahr = $this->jahr($request);
        $zahl = $versand->vormerken('spendenbescheinigung', Bescheinigung::gueltig()->where('jahr', $jahr)->with('kontakt')->get());

        return back()->with('status', VersandController::zusammenfassung($zahl, 'Bescheinigungen'));
    }

    private function jahr(Request $request): int
    {
        return (int) $request->validate(['jahr' => ['required', 'integer', 'between:2000,2100']])['jahr'];
    }

    private function alsPdf(string $pdf, string $name): HttpResponse
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'"']);
    }

    private function jahrSql(string $spalte): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%Y', {$spalte}) AS INTEGER)",
            default => "YEAR({$spalte})",
        };
    }
}
