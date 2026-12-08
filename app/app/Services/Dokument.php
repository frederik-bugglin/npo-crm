<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\Unterzeichnende;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Sprain\SwissQrBill\QrBill;

/**
 * Renders letters as PDF in the organisation's look. Pure PHP (dompdf), so it runs on shared hosting.
 * A letter is: sender, address window, place and date, subject, paragraphs, optional extra content
 * (tables, legal notes) and optionally a QR payment part at the bottom of the last page.
 */
class Dokument
{
    /**
     * @param  array{empfaenger: string[], betreff: string, absaetze: string[], art?: string, datum?: string, zusatz?: string, zahlteil?: QrBill|null, sprache?: string, unterschriften?: array}  $brief
     */
    public function brief(Organisation $organisation, array $brief): string
    {
        return $this->briefe($organisation, [$brief]);
    }

    /**
     * Adds the signers chosen for this kind of letter (key "art"), unless the letter brings its own.
     * Without any signer the organisation's name closes the letter.
     */
    public function mitUnterschriften(array $brief, ?Organisation $organisation = null): array
    {
        $art = $brief['art'] ?? 'brief';
        $brief['foto_platz'] ??= Unterzeichnende::fotoPlatz($art, $organisation);
        if (! array_key_exists('unterschriften', $brief)) {
            $brief['unterschriften'] = Unterzeichnende::fuerBrief(Unterzeichnende::fuer($art, $organisation), $brief['foto_platz']);
        }

        return $brief;
    }

    /** Several letters in one PDF, each starting on a new page (for printing a whole run). */
    public function briefe(Organisation $organisation, array $briefe): string
    {
        $seiten = array_map(fn (array $b) => [
            ...$this->mitUnterschriften($b, $organisation),
            'datum' => $b['datum'] ?? now()->format('d.m.Y'),
            'zahlteil_html' => isset($b['zahlteil']) && $b['zahlteil'] ? $this->zahlteil($b['zahlteil'], $b['sprache'] ?? 'de') : null,
        ], $briefe);

        $html = view('pdf.brief', [
            'organisation' => $organisation,
            'design' => $organisation->design(),
            'briefe' => $seiten,
        ])->render();

        return $this->pdf($html, $organisation);
    }

    /** A plain A4 document from a view, e.g. the data export for a person. */
    public function seite(Organisation $organisation, string $view, array $daten): string
    {
        return $this->pdf(view($view, ['organisation' => $organisation, ...$daten])->render(), $organisation);
    }

    public function zahlteil(QrBill $rechnung, string $sprache = 'de'): string
    {
        // Own layout instead of the library's HTML output, which relies on CSS dompdf does not support.
        return view('pdf.zahlteil', [
            'rechnung' => $rechnung,
            'sprache' => in_array($sprache, ['de', 'fr', 'it', 'en'], true) ? $sprache : 'de',
        ])->render();
    }

    private function pdf(string $html, Organisation $organisation): string
    {
        $cache = storage_path('framework/dompdf');
        File::ensureDirectoryExists($cache);

        $optionen = new Options;
        $optionen->setIsRemoteEnabled(false);
        $optionen->setFontDir($cache);
        $optionen->setFontCache($cache);
        $optionen->setTempDir($cache);
        $optionen->setChroot([storage_path('app/private'), resource_path('fonts')]);
        $optionen->setDefaultFont('Helvetica');
        $optionen->setDefaultPaperSize('a4');

        $dompdf = new Dompdf($optionen);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
