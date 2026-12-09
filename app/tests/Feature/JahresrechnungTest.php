<?php

namespace Tests\Feature;

use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Geschaeftsjahr;
use App\Models\Kontakt;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\Spende;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Support\PdfA;
use Tests\TestCase;

class JahresrechnungTest extends TestCase
{
    use PdfA;
    use RefreshDatabase;

    private Kontakt $kontakt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-15');
        $this->actingAs(User::factory()->create());
        $this->kontakt = Kontakt::factory()->create();
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function jahr(int $j): Geschaeftsjahr
    {
        return Geschaeftsjahr::whereYear('beginn', $j)->firstOrFail();
    }

    private function saldo(string $rolle, int $jahr): int
    {
        return app(Journal::class)->saldo(Konto::mitRolle($rolle), $this->jahr($jahr));
    }

    private function barspende(int $rappen, string $datum, ?string $zweck = null): void
    {
        Spende::create(['kontakt_id' => $this->kontakt->id, 'betrag_rappen' => $rappen, 'datum' => $datum, 'zahlungsart' => 'bar', 'herkunft' => 'manuell', 'zweck' => $zweck]);
    }

    public function test_with_receivables_the_invoice_books_the_fee_and_payments_clear_it(): void
    {
        $this->put('/buchhaltung/einstellungen', ['debitoren' => true]);
        $r = Beitragsrechnung::factory()->create(['kontakt_id' => $this->kontakt->id, 'jahr' => 2026, 'betrag_rappen' => 8000, 'rechnungsdatum' => '2026-02-01', 'faellig_am' => '2026-03-01']);
        $this->assertSame(8000, $this->saldo('debitoren', 2026));
        $this->assertSame(-8000, $this->saldo('beitraege', 2026));

        Beitragszahlung::create(['beitragsrechnung_id' => $r->id, 'betrag_rappen' => 3000, 'datum' => '2026-04-01', 'herkunft' => 'bar']);
        $this->assertSame(5000, $this->saldo('debitoren', 2026));
        $this->assertSame(-8000, $this->saldo('beitraege', 2026), 'the payment does not count the fee twice');
        $this->assertSame(3000, $this->saldo('kasse', 2026));

        // A waived invoice keeps only what was paid as income.
        $r->update(['status' => 'erlassen']);
        $this->assertSame(0, $this->saldo('debitoren', 2026));
        $this->assertSame(-3000, $this->saldo('beitraege', 2026));
    }

    public function test_switching_receivables_off_books_fees_on_payment_again(): void
    {
        $this->put('/buchhaltung/einstellungen', ['debitoren' => true]);
        $r = Beitragsrechnung::factory()->create(['kontakt_id' => $this->kontakt->id, 'jahr' => 2026, 'betrag_rappen' => 8000, 'rechnungsdatum' => '2026-02-01', 'faellig_am' => '2026-03-01']);
        Beitragszahlung::create(['beitragsrechnung_id' => $r->id, 'betrag_rappen' => 8000, 'datum' => '2026-04-01', 'herkunft' => 'bar']);

        $this->put('/buchhaltung/einstellungen', ['debitoren' => false]);
        $this->assertSame(0, $this->saldo('debitoren', 2026));
        $this->assertSame(-8000, $this->saldo('beitraege', 2026));
    }

    public function test_report_balances_with_the_result_and_shows_funds(): void
    {
        $orgel = Kostenstelle::create(['name' => 'Orgel', 'art' => 'fonds']);
        $this->barspende(50000, '2026-03-01', 'Orgel');
        $this->barspende(2000, '2026-05-01');

        $this->get('/buchhaltung/berichte?jahr='.$this->jahr(2026)->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('buchhaltung/berichte')
            ->where('bericht.ergebnis', 52000)
            ->where('bericht.gruppen.0.summe', 52000)
            ->where('bericht.gruppen.1.summe', 52000)
            ->where('fonds.0.id', $orgel->id)
            ->where('fonds.0.zugang', 50000)
            ->where('fonds.0.ende', 50000)
            ->where('hindernis', null));
    }

    public function test_closing_carries_balances_and_result_into_the_next_year_and_can_be_undone(): void
    {
        $this->barspende(10000, '2026-06-01');
        $jahr = $this->jahr(2026);

        $this->post("/buchhaltung/jahre/{$jahr->id}/abschluss")->assertSessionHas('status');
        $this->assertTrue($jahr->fresh()->istAbgeschlossen());
        $this->assertSame(10000, $this->saldo('kasse', 2027));
        $this->assertSame(-10000, $this->saldo('kapital', 2027));
        $this->assertSame(0, $this->saldo('spenden', 2027));

        // The closed year takes no more entries.
        try {
            $this->barspende(500, '2026-07-01');
            $this->fail('A cash donation in a closed year must be refused.');
        } catch (ValidationException) {
        }
        $this->assertSame(10000, $this->saldo('kasse', 2026));

        $this->delete("/buchhaltung/jahre/{$jahr->id}/abschluss")->assertSessionHas('status');
        $this->assertFalse($jahr->fresh()->istAbgeschlossen());
    }

    public function test_years_close_in_order_and_a_running_year_cannot_close(): void
    {
        $this->barspende(1000, '2027-01-10'); // creates 2027
        $this->post('/buchhaltung/jahre/'.$this->jahr(2027)->id.'/abschluss')->assertSessionHas('fehler');
        $this->assertFalse($this->jahr(2027)->fresh()->istAbgeschlossen());

        $this->post('/buchhaltung/jahre/'.$this->jahr(2026)->id.'/abschluss');
        $this->post('/buchhaltung/jahre/'.$this->jahr(2027)->id.'/abschluss')->assertSessionHas('fehler', fn ($t) => str_contains($t, 'läuft noch'));
    }

    public function test_pdf_is_archivable_and_csv_exports_are_safe(): void
    {
        $this->barspende(2500, '2026-03-01', 'Orgel');
        $jahr = $this->jahr(2026);

        $pdf = $this->get('/buchhaltung/berichte/pdf?jahr='.$jahr->id)->assertOk()->getContent();
        $this->assertArchivtauglich($pdf);

        $journal = $this->get('/buchhaltung/berichte/journal.csv?jahr='.$jahr->id)->assertOk()->streamedContent();
        $this->assertStringContainsString('Nummer;Datum;Text;Konto', $journal);
        $this->assertStringContainsString(';25.00;', $journal);

        $salden = $this->get('/buchhaltung/berichte/salden.csv?jahr='.$jahr->id)->assertOk()->streamedContent();
        $this->assertStringContainsString('1000;Kasse;Aktiven;25.00', $salden);
        $this->assertStringContainsString('3100;Spenden;Einnahmen;-25.00', $salden);
    }

    public function test_reading_is_allowed_but_closing_needs_rights(): void
    {
        $this->actingAs(User::factory()->create(['organisation_id' => auth()->user()->organisation_id, 'rolle' => 'lesen']));
        $this->get('/buchhaltung/berichte')->assertOk();
        $this->post('/buchhaltung/jahre/'.$this->jahr(2026)->id.'/abschluss')->assertForbidden();
    }
}
