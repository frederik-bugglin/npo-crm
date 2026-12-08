<?php

namespace Tests\Support;

/** Checks the parts of PDF/A-3B that our renderer controls; a full validation needs veraPDF. */
trait PdfA
{
    protected function assertArchivtauglich(string $pdf): void
    {
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertMatchesRegularExpression('#/OutputIntents\s*\[#', $pdf, 'Output intent (colour profile) fehlt');

        $xmp = '';
        if (preg_match('#/Type\s*/Metadata.*?stream\r?\n(.*?)endstream#s', $pdf, $m)) {
            $xmp = @gzuncompress($m[1]) ?: $m[1];
        }
        $this->assertStringContainsString('pdfaid:part>3<', $xmp, 'PDF/A-Kennung fehlt');
        $this->assertStringContainsString('pdfaid:conformance>B<', $xmp);

        // Standard fonts (Type1 without file) are never embedded.
        $this->assertDoesNotMatchRegularExpression('#/Subtype\s*/Type1\b#', $pdf, 'Nicht eingebettete Standardschrift');
        $beschreibungen = preg_match_all('#/Type\s*/FontDescriptor#', $pdf);
        $this->assertGreaterThan(0, $beschreibungen);
        $this->assertSame($beschreibungen, preg_match_all('#/FontFile2\s#', $pdf), 'Nicht jede Schrift ist eingebettet');
    }
}
