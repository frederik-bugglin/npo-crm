<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Services\Dokument;
use App\Support\Erscheinungsbild;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SchriftImPdfTest extends TestCase
{
    use RefreshDatabase;

    private function mitSchrift(array $dateien): Organisation
    {
        $org = Organisation::factory()->create();
        $werte = [];
        foreach ($dateien as $schluessel => $quelle) {
            $pfad = Erscheinungsbild::ordner($org->id)."/{$schluessel}.ttf";
            Storage::disk('local')->put($pfad, file_get_contents(base_path('vendor/dompdf/dompdf/lib/fonts/'.$quelle)));
            $werte[$schluessel] = $pfad;
        }
        $org->update(['erscheinungsbild' => $werte]);

        return $org->fresh();
    }

    public function test_the_uploaded_text_font_is_embedded_in_letters(): void
    {
        $org = $this->mitSchrift(['schrift_text' => 'DejaVuSerif.ttf']);

        $pdf = app(Dokument::class)->brief($org, ['empfaenger' => ['Lea Beispiel'], 'betreff' => 'Test', 'absaetze' => ['Hallo']]);

        $this->assertStringContainsString('DejaVuSerif', $pdf);
    }

    public function test_a_bold_file_serves_bold_text_and_the_title_falls_back_to_the_text_font(): void
    {
        $org = $this->mitSchrift(['schrift_text' => 'DejaVuSerif.ttf', 'schrift_text_fett' => 'DejaVuSans-Bold.ttf']);

        // The subject is a bold heading: without a title font it takes the text font's bold file.
        $pdf = app(Dokument::class)->brief($org, ['empfaenger' => ['Lea Beispiel'], 'betreff' => 'Test', 'absaetze' => ['Hallo']]);

        $this->assertStringContainsString('DejaVuSans-Bold', $pdf);
        $this->assertStringContainsString('DejaVuSerif', $pdf);
    }

    public function test_other_documents_use_the_house_fonts_too(): void
    {
        $org = $this->mitSchrift(['schrift_text' => 'DejaVuSerif.ttf', 'schrift_titel' => 'DejaVuSansMono.ttf']);

        $pdf = app(Dokument::class)->seite($org, 'pdf.auskunft', ['name' => 'Lea Beispiel', 'bereiche' => [], 'titel' => 'Auskunft']);

        $this->assertStringContainsString('DejaVuSerif', $pdf);
        $this->assertStringContainsString('DejaVuSansMono', $pdf);
    }

    public function test_one_organisations_font_never_shows_up_in_another_ones_documents(): void
    {
        $brief = ['empfaenger' => ['Lea Beispiel'], 'betreff' => 'Test', 'absaetze' => ['Hallo']];
        // dompdf caches fonts per process by family name, so both renders run in the same process on purpose.
        app(Dokument::class)->brief($this->mitSchrift(['schrift_text' => 'DejaVuSerif.ttf']), $brief);

        $mono = app(Dokument::class)->brief($this->mitSchrift(['schrift_text' => 'DejaVuSansMono.ttf']), $brief);
        $ohne = app(Dokument::class)->brief(Organisation::factory()->create(), $brief);

        $this->assertStringContainsString('DejaVuSansMono', $mono);
        $this->assertStringNotContainsString('DejaVuSerif', $mono);
        $this->assertStringNotContainsString('DejaVu', $ohne);
    }

    public function test_without_house_fonts_documents_stay_in_helvetica(): void
    {
        $pdf = app(Dokument::class)->brief(Organisation::factory()->create(), ['empfaenger' => ['Lea Beispiel'], 'betreff' => 'Test', 'absaetze' => ['Hallo']]);

        $this->assertStringContainsString('LiberationSans', $pdf);
        $this->assertStringNotContainsString('DejaVu', $pdf);
    }
}
