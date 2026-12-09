<?php

namespace Tests\Feature;

use App\Models\Bankbuchung;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Geschaeftsjahr;
use App\Models\Kasse;
use App\Models\Konto;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

class RechnungVonHandBezahltTest extends TestCase
{
    use RefreshDatabase;

    private Kasse $kasse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10');
        $this->actingAs(User::factory()->create());
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
        $this->kasse = Kasse::haupt();
        $this->post("/buchhaltung/kassen/{$this->kasse->id}/buchungen", ['art' => 'bezug', 'datum' => '2026-03-01', 'text' => 'Wechselgeld', 'betrag' => '100'])
            ->assertSessionHasNoErrors();
    }

    private function freigegeben(string $betrag = '42.80', array $felder = []): Eingangsrechnung
    {
        $this->post('/buchhaltung/rechnungen', $felder + [
            'lieferant' => 'Papeterie Huber', 'betrag' => $betrag, 'rechnungsdatum' => '2026-03-05', 'text' => 'Bastelmaterial',
            'konto' => Konto::where('nummer', '6000')->sole()->id,
        ])->assertSessionHasNoErrors();
        $r = Eingangsrechnung::latest('id')->firstOrFail();
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->updated_at->getTimestamp()]);

        return $r->fresh();
    }

    private function kassenbestand(): int
    {
        return app(Journal::class)->saldo($this->kasse->konto, Geschaeftsjahr::sole());
    }

    public function test_a_cash_payment_books_payables_against_the_cash_box(): void
    {
        $r = $this->freigegeben();
        $this->post("/buchhaltung/rechnungen/{$r->id}/bezahlt", ['weg' => 'bar', 'datum' => '2026-03-06', 'kasse' => $this->kasse->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $r->refresh();
        $this->assertSame(['bezahlt', '2026-03-06'], [$r->status, $r->bezahlt_am->toDateString()]);
        $zeilen = $r->zahlungBuchung->zeilen()->with('konto')->get();
        $this->assertSame(['verbindlichkeiten' => 4280], $zeilen->where('soll_rappen', '>', 0)->mapWithKeys(fn ($z) => [$z->konto->rolle => $z->soll_rappen])->all());
        $this->assertSame([$this->kasse->konto_id], $zeilen->where('haben_rappen', '>', 0)->pluck('konto_id')->all());
        $this->assertSame(10000 - 4280, $this->kassenbestand());

        // The entry is undone from the invoice, not from the journal.
        $this->get("/buchhaltung/buchungen/{$r->zahlung_buchung_id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('buchung.stornierbar', false)->where('buchung.ursprung.url', "/buchhaltung/rechnungen/{$r->id}"));
        $this->post("/buchhaltung/buchungen/{$r->zahlung_buchung_id}/storno")->assertSessionHas('fehler');
    }

    public function test_a_cash_payment_can_be_undone(): void
    {
        $r = $this->freigegeben();
        $this->post("/buchhaltung/rechnungen/{$r->id}/bezahlt", ['weg' => 'bar', 'datum' => '2026-03-06', 'kasse' => $this->kasse->id]);
        $buchung = $r->fresh()->zahlung_buchung_id;

        $this->delete("/buchhaltung/rechnungen/{$r->id}/bezahlt")->assertSessionHasNoErrors()->assertSessionHas('status');

        $r->refresh();
        $this->assertSame(['freigegeben', null, null], [$r->status, $r->bezahlt_am, $r->zahlung_buchung_id]);
        $this->assertTrue(Buchung::where('storno_von_id', $buchung)->exists());
        $this->assertSame(10000, $this->kassenbestand());
        // A second request (double click) changes nothing.
        $this->delete("/buchhaltung/rechnungen/{$r->id}/bezahlt")->assertForbidden();
        $this->assertSame(1, Buchung::where('storno_von_id', $buchung)->count());
    }

    public function test_the_cash_box_cannot_pay_more_than_it_holds(): void
    {
        $r = $this->freigegeben('150');
        $this->post("/buchhaltung/rechnungen/{$r->id}/bezahlt", ['weg' => 'bar', 'datum' => '2026-03-06', 'kasse' => $this->kasse->id])
            ->assertSessionHasErrors('datum');
        $this->assertSame('freigegeben', $r->fresh()->status);
        $this->assertNull($r->fresh()->zahlung_buchung_id);
    }

    public function test_only_released_invoices_can_be_paid_by_hand(): void
    {
        $this->post('/buchhaltung/rechnungen', [
            'lieferant' => 'Papeterie Huber', 'betrag' => '10', 'rechnungsdatum' => '2026-03-05', 'text' => 'Kleber',
            'konto' => Konto::where('nummer', '6000')->sole()->id,
        ]);
        $r = Eingangsrechnung::latest('id')->firstOrFail();
        $this->post("/buchhaltung/rechnungen/{$r->id}/bezahlt", ['weg' => 'bar', 'datum' => '2026-03-06', 'kasse' => $this->kasse->id])->assertForbidden();
        $this->assertSame('offen', $r->fresh()->status);
    }

    public function test_a_card_payment_waits_for_the_debit_and_is_matched_by_amount(): void
    {
        $r = $this->freigegeben();
        $this->post("/buchhaltung/rechnungen/{$r->id}/bezahlt", ['weg' => 'bank'])->assertSessionHasNoErrors();
        $this->assertSame('in_zahlung', $r->fresh()->status);
        $this->get("/buchhaltung/rechnungen/{$r->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('rechnung.perKarte', true));

        // Card debits carry neither reference nor IBAN.
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            ['betrag' => '42.80', 'richtung' => 'belastung', 'name' => 'Papeterie Huber', 'valuta' => '2026-03-11'],
        ]))])->assertSessionHasNoErrors();

        $r->refresh();
        $this->assertSame(['bezahlt', '2026-03-11'], [$r->status, $r->bezahlt_am->toDateString()]);
        $this->assertSame(Bankbuchung::sole()->id, $r->bankbuchung_id);
    }

    public function test_a_card_payment_that_did_not_happen_keeps_the_release(): void
    {
        $r = $this->freigegeben();
        $this->post("/buchhaltung/rechnungen/{$r->id}/bezahlt", ['weg' => 'bank']);
        $this->post("/buchhaltung/rechnungen/{$r->id}/nicht-bezahlt")->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame('freigegeben', $r->status);
        $this->assertNotNull($r->freigabe1_von);
    }
}
