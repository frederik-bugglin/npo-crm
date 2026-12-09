<?php

namespace Tests\Feature;

use App\Models\Beleg;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Geschaeftsjahr;
use App\Models\Kasse;
use App\Models\Kontakt;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\Spende;
use App\Models\Spesenzugang;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

/** Cases found in the review of the accounting modules. */
class BuchhaltungReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function start(string $heute): void
    {
        $this->travelTo($heute);
        $this->actingAs(User::factory()->create());
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
        Organisation::aktuelle()->update(['iban' => 'CH9300762011623852957']);
    }

    private function rechnung(array $felder = []): Eingangsrechnung
    {
        $this->post('/buchhaltung/rechnungen', $felder + [
            'lieferant' => 'Druckerei', 'betrag' => '480.50', 'rechnungsdatum' => '2026-03-05', 'text' => 'Programmhefte',
            'konto' => Konto::where('nummer', '6000')->sole()->id, 'iban' => 'CH56 0483 5012 3456 7800 9',
        ])->assertSessionHasNoErrors();

        return Eingangsrechnung::latest('id')->firstOrFail();
    }

    private function freigegeben(array $felder = []): Eingangsrechnung
    {
        $r = $this->rechnung($felder);
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->updated_at->getTimestamp()]);

        return $r->fresh();
    }

    private function saldo(Konto $konto, ?Geschaeftsjahr $jahr = null): int
    {
        return app(Journal::class)->saldo($konto, $jahr ?? Geschaeftsjahr::orderByDesc('beginn')->first());
    }

    public function test_the_cash_balance_carries_into_the_new_year_while_the_old_one_is_still_open(): void
    {
        $this->start('2027-01-15');
        $kasse = Kasse::sole();
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'einnahme', 'datum' => '2026-12-20', 'text' => 'Verkauf', 'betrag' => '500', 'konto' => Konto::where('nummer', '3600')->sole()->id])
            ->assertSessionHasNoErrors();
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'ausgabe', 'datum' => '2027-01-10', 'text' => 'Porto', 'betrag' => '20', 'konto' => Konto::where('nummer', '6510')->sole()->id])
            ->assertSessionHasNoErrors();
        $this->get("/buchhaltung/kassen/{$kasse->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('sollHeute', 48000)->where('bestand', '480.00'));
        // Counting the real 480 shows no difference.
        $this->post("/buchhaltung/kassen/{$kasse->id}/kassensturz", ['stueck' => ['10000' => '4', '2000' => '4']])->assertSessionHasNoErrors();
        $this->assertSame(0, Buchung::where('text', 'like', 'Kassendifferenz%')->count());
    }

    public function test_a_backdated_cash_expense_may_not_push_a_later_day_below_zero(): void
    {
        $this->start('2026-06-20');
        $kasse = Kasse::sole();
        $ertrag = Konto::where('nummer', '3600')->sole()->id;
        $aufwand = Konto::where('nummer', '6510')->sole()->id;
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'einnahme', 'datum' => '2026-06-01', 'text' => 'Verkauf', 'betrag' => '100', 'konto' => $ertrag]);
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'ausgabe', 'datum' => '2026-06-10', 'text' => 'Einkauf', 'betrag' => '100', 'konto' => $aufwand])->assertSessionHasNoErrors();
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'ausgabe', 'datum' => '2026-06-05', 'text' => 'Porto', 'betrag' => '100', 'konto' => $aufwand])
            ->assertSessionHasErrors(['betrag' => 'Damit wäre die Kasse am 10.06.2026 im Minus: Dort sind nur CHF 0.00.']);
    }

    public function test_an_unchecked_expense_claim_is_not_settled_by_the_bank_statement(): void
    {
        $this->start('2026-05-20');
        $this->post('/buchhaltung/spesen', ['name' => 'Lea Muster']);
        $this->post('/s/'.Spesenzugang::sole()->token, [
            'iban' => 'CH56 0483 5012 3456 7800 9',
            'positionen' => [['datum' => '2026-05-18', 'text' => 'Zug', 'betrag' => '34.80']],
            'belege' => [UploadedFile::fake()->create('q.pdf', 50, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            ['betrag' => '34.80', 'richtung' => 'belastung', 'name' => 'Lea Muster', 'iban' => 'CH5604835012345678009', 'valuta' => '2026-05-19'],
        ]))])->assertSessionHasNoErrors();

        $this->assertSame('eingereicht', Eingangsrechnung::sole()->status);
        $this->assertSame(0, $this->saldo(Konto::mitRolle('verbindlichkeiten')));
    }

    public function test_a_batch_debit_settles_all_invoices_of_its_payment_run(): void
    {
        $this->start('2026-03-10');
        $a = $this->freigegeben();
        $b = $this->freigegeben(['betrag' => '75', 'text' => 'Saalmiete']);
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12'])->assertSessionHasNoErrors();
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            ['betrag' => '555.50', 'richtung' => 'belastung', 'valuta' => '2026-03-12'],
        ]))])->assertSessionHasNoErrors();

        $this->assertSame(['bezahlt', 'bezahlt'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertSame(0, $this->saldo(Konto::mitRolle('ungeklaert')));
        $this->assertSame(0, $this->saldo(Konto::mitRolle('verbindlichkeiten')));
    }

    public function test_a_reference_must_be_a_valid_qr_or_rf_reference_that_fits_the_iban(): void
    {
        $this->start('2026-03-10');
        $felder = ['lieferant' => 'Druckerei', 'betrag' => '10', 'rechnungsdatum' => '2026-03-05', 'text' => 'x', 'konto' => Konto::where('nummer', '6000')->sole()->id];
        $iban = 'CH56 0483 5012 3456 7800 9';
        $qrIban = 'CH44 3199 9123 0008 8901 2';
        $this->post('/buchhaltung/rechnungen', $felder + ['iban' => $iban, 'referenz' => 'Kundennummer 4711'])->assertSessionHasErrors('referenz');
        $this->post('/buchhaltung/rechnungen', $felder + ['iban' => $iban, 'referenz' => '210000000003139471430009018'])->assertSessionHasErrors('referenz');
        $this->post('/buchhaltung/rechnungen', $felder + ['iban' => $iban, 'referenz' => '210000000003139471430009017'])->assertSessionHasErrors('iban');
        $this->post('/buchhaltung/rechnungen', $felder + ['iban' => $qrIban])->assertSessionHasErrors('referenz');
        $this->post('/buchhaltung/rechnungen', $felder + ['iban' => $qrIban, 'referenz' => 'RF18539007547034'])->assertSessionHasErrors('referenz');

        $this->post('/buchhaltung/rechnungen', $felder + ['iban' => $qrIban, 'referenz' => '21 00000 00003 13947 14300 09017'])->assertSessionHasNoErrors();
        $this->post('/buchhaltung/rechnungen', $felder + ['iban' => $iban, 'referenz' => 'rf18 5390 0754 7034'])->assertSessionHasNoErrors();
        $this->assertSame('RF18539007547034', Eingangsrechnung::latest('id')->first()->referenz);
    }

    public function test_cash_records_in_a_closed_cash_period_are_refused_for_donations_and_membership_fees(): void
    {
        $this->start('2026-07-15');
        $kasse = Kasse::sole();
        $kontakt = Kontakt::factory()->create();
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '40', 'datum' => '2026-06-20', 'zahlungsart' => 'bar'])->assertSessionHasNoErrors();
        $this->post("/buchhaltung/kassen/{$kasse->id}/abschluss", ['bis' => '2026-06-30'])->assertSessionHasNoErrors();

        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '25', 'datum' => '2026-06-25', 'zahlungsart' => 'bar'])->assertSessionHasErrors('datum');
        $this->delete('/spenden/'.Spende::sole()->id)->assertSessionHasErrors('datum');
        $this->assertSame(1, Spende::count());
        $this->assertSame(4000, $this->saldo($kasse->konto));
        // A transfer donation in the same days does not touch the cash box.
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '25', 'datum' => '2026-06-25', 'zahlungsart' => 'bank'])->assertSessionHasNoErrors();
    }

    public function test_a_typo_in_the_invoice_date_creates_no_financial_years(): void
    {
        $this->start('2026-03-10');
        $this->post('/buchhaltung/rechnungen', [
            'lieferant' => 'Druckerei', 'betrag' => '10', 'rechnungsdatum' => '2062-03-05', 'text' => 'x', 'konto' => Konto::where('nummer', '6000')->sole()->id,
        ])->assertSessionHasErrors('rechnungsdatum');
        $this->assertSame(1, Geschaeftsjahr::count());
    }

    public function test_a_release_fails_when_a_receipt_was_removed_in_the_meantime(): void
    {
        $this->start('2026-06-15');
        $r = $this->rechnung(['rechnungsdatum' => '2026-06-10']);
        $beleg = Beleg::ablegen(UploadedFile::fake()->create('r.pdf', 10, 'application/pdf'), null, $r);
        $stand = $r->fresh()->updated_at->getTimestamp();
        $this->travel(10)->minutes();
        $this->delete("/buchhaltung/belege/{$beleg->id}")->assertSessionHasNoErrors();
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $stand]);
        $this->assertNotSame('freigegeben', $r->fresh()->status);
    }

    public function test_an_invoice_cannot_go_to_a_cost_centre_outside_its_term(): void
    {
        $this->start('2026-06-15');
        $projekt = Kostenstelle::create(['nummer' => 'P1', 'name' => 'Sommerlager', 'art' => 'projekt', 'beginn' => '2026-07-01', 'ende' => '2026-08-31', 'aktiv' => true]);
        $this->post('/buchhaltung/rechnungen', [
            'lieferant' => 'Druckerei', 'betrag' => '10', 'rechnungsdatum' => '2026-06-10', 'text' => 'x',
            'konto' => Konto::where('nummer', '6000')->sole()->id, 'kostenstelle' => $projekt->id,
        ])->assertSessionHasErrors(['kostenstelle' => 'Die Kostenstelle Sommerlager läuft am Rechnungsdatum nicht.']);
    }

    public function test_fer21_shows_a_fund_account_balance_as_fund_capital(): void
    {
        $this->start('2026-06-15');
        $fonds = Konto::where('nummer', '2600')->sole();
        $jahr = Geschaeftsjahr::sole();
        $this->put('/buchhaltung/eroeffnung', ['betraege' => [Konto::mitRolle('bank')->id => '1000', $fonds->id => '300']])->assertSessionHasNoErrors();

        $this->get("/buchhaltung/berichte?jahr={$jahr->id}&form=fer21")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('fer21.bilanz.passiven', fn ($zeilen) => collect($zeilen)->firstWhere('key', 'fonds')['betrag'] === 30000
                && collect($zeilen)->firstWhere('key', 'fremd')['betrag'] === 0
                && collect($zeilen)->firstWhere('key', 'passiven')['betrag'] === 100000));
    }
}
