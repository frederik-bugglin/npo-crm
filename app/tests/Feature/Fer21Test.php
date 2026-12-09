<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Buchhaltung\Berichte;
use App\Services\Buchhaltung\Journal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\PdfA;
use Tests\TestCase;

class Fer21Test extends TestCase
{
    use PdfA, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function buche(string $soll, string $haben, int $rappen, ?Kostenstelle $ks = null): void
    {
        $s = Konto::where('nummer', $soll)->sole();
        $h = Konto::where('nummer', $haben)->sole();
        app(Journal::class)->buche(CarbonImmutable::parse('2026-03-01'), 'Test', [
            ['konto' => $s, 'soll' => $rappen, 'kostenstelle' => $s->istErfolgskonto() ? $ks : null],
            ['konto' => $h, 'haben' => $rappen, 'kostenstelle' => $h->istErfolgskonto() ? $ks : null],
        ]);
    }

    /** @return array<string, int> */
    private function werte(array $zeilen): array
    {
        return array_column($zeilen, 'betrag', 'key');
    }

    public function test_the_fer21_statements_split_expenses_by_function_and_add_up(): void
    {
        $personal = Konto::where('nummer', '5000')->sole();
        $this->put("/buchhaltung/konten/{$personal->id}", ['nummer' => '5000', 'name' => $personal->name, 'art' => 'aufwand', 'funktionen' => ['leistung' => 70, 'mittelbeschaffung' => 10]])
            ->assertSessionHasErrors('funktionen');
        $this->put("/buchhaltung/konten/{$personal->id}", ['nummer' => '5000', 'name' => $personal->name, 'art' => 'aufwand', 'funktionen' => ['leistung' => 70, 'mittelbeschaffung' => 10, 'administration' => 20]])
            ->assertSessionHasNoErrors();
        $this->post('/buchhaltung/kostenstellen', ['name' => 'Wasserfonds', 'art' => 'fonds', 'funktion' => 'leistung'])->assertSessionHasNoErrors();
        $fonds = Kostenstelle::sole();

        $this->buche('1020', '3100', 100000);          // free donation
        $this->buche('1020', '3100', 50000, $fonds);   // restricted donation
        $this->buche('4000', '1020', 30000);           // project: service delivery by default
        $this->buche('6500', '1020', 20000);           // administration, not assigned yet
        $this->buche('5000', '1020', 100000);          // staff 70/10/20
        $this->buche('6000', '1020', 10000, $fonds);   // fund spending: the fund's function wins
        $this->buche('1500', '1020', 40000);           // investment

        $r = app(Berichte::class)->fer21(Geschaeftsjahr::sole());
        $b = $this->werte($r['betrieb']);
        $this->assertSame(50000, $b['e-zweck']);
        $this->assertSame(100000, $b['e-frei']);
        $this->assertSame(110000, $b['a-leistung']);
        $this->assertSame(10000, $b['a-mittelbeschaffung']);
        $this->assertSame(40000, $b['a-administration']);
        $this->assertSame(-10000, $b['betriebsergebnis']);
        $this->assertSame(-40000, $b['fondsveraenderung']);
        $this->assertSame(-50000, $b['ergebnis']);
        $this->assertSame(20000, $r['ohne_funktion']);

        $g = $this->werte($r['geldfluss']);
        $this->assertSame(-10000, $g['g-betrieb']);
        $this->assertSame(-40000, $g['g-investition']);
        $this->assertSame(0, $g['g-finanzierung']);
        $this->assertSame($g['g-ende'], $g['g-anfang'] + $g['g-veraenderung']);
        $this->assertSame(-50000, $g['g-ende']);

        $a = $this->werte($r['bilanz']['aktiven']);
        $p = $this->werte($r['bilanz']['passiven']);
        $this->assertSame($a['aktiven'], $p['passiven']);
        $this->assertSame(40000, $p['fonds']);
        $this->assertSame(-50000, $p['org']);
        $this->assertSame(['anfang' => 0, 'ergebnis' => -50000, 'ende' => -50000], $r['kapital']['organisation']);
    }

    public function test_the_page_shows_fer21_with_texts_and_the_pdf_is_archivable(): void
    {
        $this->buche('1020', '3100', 100000);
        $jahr = Geschaeftsjahr::sole();
        $this->put("/buchhaltung/jahre/{$jahr->id}/texte", ['anhang' => 'Bewertung zu Nominalwerten.', 'leistungsbericht' => 'Wir haben 3 Konzerte gegeben.'])
            ->assertSessionHasNoErrors();

        $this->get("/buchhaltung/berichte?jahr={$jahr->id}&form=fer21")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('form', 'fer21')->has('fer21.betrieb')->where('texte.anhang', 'Bewertung zu Nominalwerten.'));
        $this->get("/buchhaltung/berichte?jahr={$jahr->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('form', 'einfach')->where('fer21', null));

        $pdf = $this->get("/buchhaltung/berichte/pdf?jahr={$jahr->id}&form=fer21")->assertOk()->getContent();
        $this->assertArchivtauglich($pdf);
    }

    public function test_revision_reads_fer21_but_cannot_change_texts_or_functions(): void
    {
        $jahr = Geschaeftsjahr::sole();
        $revision = User::factory()->create(['organisation_id' => auth()->user()->organisation_id, 'rolle' => Rolle::Revision, 'gueltig_bis' => today()->addMonth()]);
        $this->actingAs($revision)->get("/buchhaltung/berichte?jahr={$jahr->id}&form=fer21")->assertOk();
        $this->actingAs($revision)->put("/buchhaltung/jahre/{$jahr->id}/texte", ['anhang' => 'x'])->assertForbidden();
        $konto = Konto::where('nummer', '5000')->sole();
        $this->actingAs($revision)->put("/buchhaltung/konten/{$konto->id}", ['nummer' => '5000', 'name' => 'x', 'art' => 'aufwand', 'funktionen' => ['leistung' => 100]])
            ->assertForbidden();
    }
}
