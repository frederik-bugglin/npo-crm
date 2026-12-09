<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\Unterzeichnende;
use App\Support\Folgeseiten;
use DOMElement;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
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

        return $this->pdf($html, $organisation, count($briefe) === 1 ? ($briefe[0]['betreff'] ?? 'Brief') : 'Briefe');
    }

    /** A plain A4 document from a view, e.g. the data export for a person. */
    public function seite(Organisation $organisation, string $view, array $daten): string
    {
        return $this->pdf(view($view, ['organisation' => $organisation, ...$daten])->render(), $organisation, $daten['titel'] ?? $organisation->name);
    }

    public function zahlteil(QrBill $rechnung, string $sprache = 'de'): string
    {
        // Own layout instead of the library's HTML output, which relies on CSS dompdf does not support.
        return view('pdf.zahlteil', [
            'rechnung' => $rechnung,
            'sprache' => in_array($sprache, ['de', 'fr', 'it', 'en'], true) ? $sprache : 'de',
        ])->render();
    }

    /**
     * Every font in an archival PDF must be embedded. The standard PDF fonts are not, so their names
     * point to embeddable files: Liberation Sans for Helvetica and Arial (metrically identical and
     * allowed for the Swiss QR payment part), DejaVu for serif and monospaced text.
     */
    private const SCHRIFTEN = [
        'sans' => ['families' => ['liberation sans', 'helvetica', 'arial', 'sans-serif'], 'dateien' => [
            'normal normal' => 'liberation/LiberationSans-Regular.ttf', 'bold normal' => 'liberation/LiberationSans-Bold.ttf',
            'normal italic' => 'liberation/LiberationSans-Italic.ttf', 'bold italic' => 'liberation/LiberationSans-BoldItalic.ttf',
        ]],
        'serif' => ['families' => ['times', 'times-roman', 'serif'], 'dateien' => [
            'normal normal' => '@DejaVuSerif.ttf', 'bold normal' => '@DejaVuSerif-Bold.ttf',
            'normal italic' => '@DejaVuSerif-Italic.ttf', 'bold italic' => '@DejaVuSerif-BoldItalic.ttf',
        ]],
        'mono' => ['families' => ['courier', 'monospace'], 'dateien' => [
            'normal normal' => '@DejaVuSansMono.ttf', 'bold normal' => '@DejaVuSansMono-Bold.ttf',
            'normal italic' => '@DejaVuSansMono-Oblique.ttf', 'bold italic' => '@DejaVuSansMono-BoldOblique.ttf',
        ]],
    ];

    private function pdf(string $html, Organisation $organisation, string $titel): string
    {
        $cache = storage_path('framework/dompdf');
        File::ensureDirectoryExists($cache);

        $optionen = new Options;
        $optionen->setIsRemoteEnabled(false);
        $optionen->setFontDir($cache);
        $optionen->setFontCache($cache);
        $optionen->setTempDir($cache);
        $optionen->setChroot([storage_path('app/private'), resource_path('fonts'), $this->dompdfSchriften()]);
        $optionen->setDefaultFont('Liberation Sans');
        $optionen->setIsPdfAEnabled(true);
        $optionen->setDefaultPaperSize('a4');

        $dompdf = new Dompdf($optionen);
        $metriken = $dompdf->getFontMetrics();
        foreach (self::SCHRIFTEN as $gruppe) {
            foreach ($gruppe['dateien'] as $stil => $datei) {
                [$gewicht, $schnitt] = explode(' ', $stil);
                $pfad = str_starts_with($datei, '@') ? $this->dompdfSchriften().'/'.substr($datei, 1) : resource_path('fonts/'.$datei);
                foreach ($gruppe['families'] as $familie) {
                    $metriken->registerFont(['family' => $familie, 'weight' => $gewicht, 'style' => $schnitt], $pfad);
                }
            }
        }
        $this->hausschriften($metriken, $organisation);
        $dompdf->addInfo('Title', $titel);
        $dompdf->addInfo('Author', $organisation->name);
        $dompdf->addInfo('Creator', 'npo-crm');
        // Remember where each letter starts, then head its continuation pages.
        $anfaenge = [];
        $links = ((int) $organisation->design()->rand + 5) * 72 / 25.4;
        $kopfSchrift = array_key_first($organisation->design()->schriftfamilien()) ?? 'Liberation Sans';
        $dompdf->setCallbacks([
            ['event' => 'begin_frame', 'f' => function (Frame $frame, Canvas $canvas) use (&$anfaenge) {
                $node = $frame->get_node();
                // Continuation pages carry a copy of the element, so letters are told apart by their number.
                if ($node instanceof DOMElement && $node->hasAttribute('data-brief')) {
                    $anfaenge[(int) $node->getAttribute('data-brief')] ??= ['seite' => $canvas->get_page_number(), 'text' => $node->getAttribute('data-kopfzeile'), 'format' => $node->getAttribute('data-seite') ?: 'Seite :seite von :total'];
                }
            }],
            ['event' => 'end_document', 'f' => function (int $seite, int $total, Canvas $canvas, FontMetrics $metriken) use (&$anfaenge, $links, $kopfSchrift) {
                $text = Folgeseiten::kopfzeile(array_column(array_map(fn ($a) => [...$a, 'eintrag' => ['text' => $a['text'], 'format' => $a['format']]], $anfaenge), 'eintrag', 'seite'), $seite, $total);
                if ($text !== null) {
                    // Aligned with the letter text, 9 mm from the top, inside the top margin of continuation pages.
                    $canvas->text($links, 25.5, $text, $metriken->getFont($kopfSchrift), 8, [0.33, 0.33, 0.33]);
                }
            }],
        ]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * The organisation's own fonts, under the family names its templates ask for. Italic falls back to the upright
     * file: a style that is not registered would switch to the fallback font in the middle of a line.
     */
    private function hausschriften(FontMetrics $metriken, Organisation $organisation): void
    {
        foreach ($organisation->design()->schriftfamilien() as $familie => [$normal, $fett]) {
            foreach ([['normal', $normal], ['bold', $fett]] as [$gewicht, $pfad]) {
                foreach (['normal', 'italic'] as $schnitt) {
                    $metriken->registerFont(['family' => $familie, 'weight' => $gewicht, 'style' => $schnitt], $pfad);
                }
            }
        }
    }

    private function dompdfSchriften(): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts');
    }
}
