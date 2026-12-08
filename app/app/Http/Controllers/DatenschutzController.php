<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Services\Datenschutz\Anonymisierung;
use App\Services\Datenschutz\Auskunft;
use App\Services\Dokument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use RuntimeException;

/** Right of access (export of a person's data) and anonymisation. */
class DatenschutzController extends Controller
{
    public function auskunftCsv(Kontakt $kontakt, Auskunft $auskunft): Response
    {
        Protokoll::schreibe('Auskunft erstellt (CSV)', $kontakt);

        return response($auskunft->csv($kontakt), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->dateiname($kontakt).'.csv"',
        ]);
    }

    public function auskunftPdf(Kontakt $kontakt, Auskunft $auskunft, Dokument $dokument): Response
    {
        Protokoll::schreibe('Auskunft erstellt (PDF)', $kontakt);
        $pdf = $dokument->seite(Organisation::aktuelle(), 'pdf.auskunft', ['name' => $kontakt->anzeigename(), 'bereiche' => $auskunft->bereiche($kontakt), 'sie' => $kontakt->anredeformFuer() === 'sie']);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$this->dateiname($kontakt).'.pdf"',
        ]);
    }

    public function anonymisieren(Kontakt $kontakt, Anonymisierung $anonymisierung): RedirectResponse
    {
        try {
            $anonymisierung->anonymisiere($kontakt);
        } catch (RuntimeException $e) {
            return back()->with('fehler', $e->getMessage());
        }

        return to_route('kontakte.edit', $kontakt)->with('status', 'Personendaten entfernt. Beträge bleiben für die Buchhaltung anonym erhalten.');
    }

    private function dateiname(Kontakt $k): string
    {
        return 'auskunft-'.Str::slug($k->anzeigename() ?: 'kontakt').'-'.now()->format('Y-m-d');
    }
}
