<?php

namespace Tests\Feature;

use App\Models\Bankbuchung;
use App\Models\Buchung;
use App\Models\Buchungszeile;
use App\Models\Eingangsrechnung;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\User;
use App\Models\Zahlungslauf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Support\Camt;
use Tests\TestCase;

class FremdwaehrungTest extends TestCase
{
    use RefreshDatabase;

    private const DE_IBAN = 'DE89 3704 0044 0532 0130 00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10');
        $this->actingAs(User::factory()->create());
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
        Organisation::aktuelle()->update(['iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern', 'land' => 'CH']);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function erfasse(array $felder = []): TestResponse
    {
        return $this->post('/buchhaltung/rechnungen', $felder + [
            'lieferant' => 'Notenverlag Berlin GmbH', 'betrag' => '480', 'waehrung' => 'EUR', 'kurs' => '0.95', 'rechnungsdatum' => '2026-03-05',
            'text' => 'Noten', 'konto' => Konto::where('nummer', '6000')->sole()->id, 'iban' => self::DE_IBAN, 'ort' => 'Berlin', 'land' => 'DE',
        ]);
    }

    private function freigegeben(array $felder = []): Eingangsrechnung
    {
        $this->erfasse($felder)->assertSessionHasNoErrors();
        $r = Eingangsrechnung::latest('id')->firstOrFail();
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->updated_at->getTimestamp()])->assertSessionHasNoErrors();

        return $r->fresh();
    }

    /** @return array<string, int> soll minus haben per account role for the entry of a bank debit */
    private function buchungZu(Bankbuchung $b): array
    {
        $buchung = Buchung::where('quelle_type', $b->getMorphClass())->where('quelle_id', $b->id)->whereNull('storno_von_id')->sole();

        return $buchung->zeilen()->with('konto')->get()
            ->mapWithKeys(fn ($z) => [$z->konto->rolle => $z->soll_rappen - $z->haben_rappen])->all();
    }

    private function importiere(array $buchung): void
    {
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            $buchung + ['richtung' => 'belastung', 'valuta' => '2026-03-12'],
        ]))])->assertSessionHasNoErrors();
    }

    public function test_a_euro_invoice_is_booked_at_the_rate_entered(): void
    {
        $this->erfasse()->assertSessionHasNoErrors();

        $r = Eingangsrechnung::sole();
        $this->assertSame(['EUR', 48000, 45600], [$r->waehrung, $r->fremdbetrag_rappen, $r->betrag_rappen]);
        $this->assertTrue($r->istFremdwaehrung());
        $this->assertSame(48000, $r->zahlbetragRappen());
        $verbindlichkeiten = Konto::mitRolle('verbindlichkeiten');
        $this->assertSame(45600, (int) Buchungszeile::where('konto_id', $verbindlichkeiten->id)->sum('haben_rappen'));

        // The form shows the euro amount and the rate again, and offers the last rate for the next invoice.
        $this->get("/buchhaltung/rechnungen/{$r->id}")->assertInertia(fn ($p) => $p
            ->where('rechnung.betrag', '480.00')->where('rechnung.waehrung', 'EUR')->where('rechnung.kurs', '0.95')->where('letzterKurs', '0.95'));
        $this->get('/buchhaltung/rechnungen')->assertInertia(fn ($p) => $p->where('rechnungen.0.fremd', 'EUR 480.00')->where('rechnungen.0.betrag', '456.00'));
    }

    public function test_foreign_payments_need_a_rate_euro_a_sepa_country_and_an_address(): void
    {
        $this->erfasse(['kurs' => ''])->assertSessionHasErrors('kurs');
        $this->erfasse(['kurs' => 'abc'])->assertSessionHasErrors('kurs');
        $this->erfasse(['waehrung' => 'USD'])->assertSessionHasErrors('waehrung');
        $this->erfasse(['waehrung' => 'CHF'])->assertSessionHasErrors('waehrung');
        $this->erfasse(['iban' => 'TR33 0006 1005 1978 6457 8413 26'])->assertSessionHasErrors('iban');
        $this->erfasse(['ort' => '', 'land' => ''])->assertSessionHasErrors('ort');
        $this->assertSame(0, Eingangsrechnung::count());

        // A euro invoice to a Swiss account is a domestic payment and needs no address.
        $this->erfasse(['iban' => 'CH56 0483 5012 3456 7800 9', 'ort' => '', 'land' => ''])->assertSessionHasNoErrors();
    }

    public function test_the_payment_file_pays_euro_abroad_by_sepa_one_by_one(): void
    {
        $inland = $this->freigegeben(['waehrung' => 'CHF', 'kurs' => '', 'betrag' => '120', 'iban' => 'CH56 0483 5012 3456 7800 9', 'ort' => '', 'land' => '']);
        $sepa = $this->freigegeben();
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12'])->assertSessionHasNoErrors();

        $xml = new \DOMDocument;
        $xml->loadXML(Zahlungslauf::sole()->xml);
        $x = new \DOMXPath($xml);
        $x->registerNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
        $this->assertSame(2, $x->query('//p:PmtInf')->length);
        $this->assertSame('600.00', $x->evaluate('string(//p:GrpHdr/p:CtrlSum)'));

        $block = $x->query('//p:PmtInf[p:PmtTpInf/p:SvcLvl/p:Cd="SEPA"]')->item(0);
        $this->assertNotNull($block);
        $this->assertSame('false', $x->evaluate('string(p:BtchBookg)', $block));
        $this->assertSame('SLEV', $x->evaluate('string(p:ChrgBr)', $block));
        $this->assertSame('Bern', $x->evaluate('string(p:Dbtr/p:PstlAdr/p:TwnNm)', $block));
        $this->assertSame('EUR', $x->evaluate('string(p:CdtTrfTxInf/p:Amt/p:InstdAmt/@Ccy)', $block));
        $this->assertSame('480.00', $x->evaluate('string(p:CdtTrfTxInf/p:Amt/p:InstdAmt)', $block));
        $this->assertSame('DE', $x->evaluate('string(p:CdtTrfTxInf/p:Cdtr/p:PstlAdr/p:Ctry)', $block));
        $this->assertSame('CHF', $x->evaluate('string(//p:PmtInf[not(p:PmtTpInf)]/p:CdtTrfTxInf/p:Amt/p:InstdAmt/@Ccy)'));
        $this->assertSame(['in_zahlung', 'in_zahlung'], [$inland->fresh()->status, $sepa->fresh()->status]);

        $xsd = getenv('SPS_XSD') ?: '';
        if ($xsd !== '' && is_file($xsd)) {
            libxml_use_internal_errors(true);
            $gueltig = $xml->schemaValidate($xsd);
            $fehler = array_map(fn ($e) => trim($e->message), libxml_get_errors());
            libxml_clear_errors();
            $this->assertTrue($gueltig, implode("\n", $fehler));
        }
    }

    public function test_the_debit_is_found_by_our_end_to_end_id_and_the_rate_difference_is_booked(): void
    {
        // Books set up before the account existed get it on first use.
        Konto::where('rolle', 'kursdifferenzen')->delete();
        $r = $this->freigegeben();
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12']);
        $e2e = Zahlungslauf::sole()->msg_id."-R{$r->id}";

        // The bank took CHF 462.30 for the EUR 480: a loss of 6.30 against the book value of 456.
        $this->importiere(['betrag' => '462.30', 'name' => 'Notenverlag Berlin GmbH', 'e2e' => $e2e, 'instd' => ['480.00', 'EUR']]);

        $this->assertSame('bezahlt', $r->fresh()->status);
        $b = Bankbuchung::sole();
        $this->assertSame([$e2e, 48000, 'EUR'], [$b->end_to_end_id, $b->instd_betrag_rappen, $b->instd_waehrung]);
        $this->assertSame(['verbindlichkeiten' => 45600, 'kursdifferenzen' => 630, 'bank' => -46230], $this->buchungZu($b));
    }

    public function test_a_euro_invoice_paid_by_hand_is_found_by_the_euro_amount(): void
    {
        $r = $this->freigegeben();
        $this->post("/buchhaltung/rechnungen/{$r->id}/bezahlt", ['weg' => 'bank'])->assertSessionHasNoErrors();

        // Cheaper than booked: a gain of 0.90.
        $this->importiere(['betrag' => '455.10', 'name' => 'NOTENVERLAG', 'instd' => ['480.00', 'EUR']]);

        $this->assertSame('bezahlt', $r->fresh()->status);
        $this->assertSame(['verbindlichkeiten' => 45600, 'kursdifferenzen' => -90, 'bank' => -45510], $this->buchungZu(Bankbuchung::sole()));
    }

    public function test_a_batch_debit_pays_only_the_domestic_invoices_of_the_run(): void
    {
        $a = $this->freigegeben(['waehrung' => 'CHF', 'kurs' => '', 'betrag' => '120', 'iban' => 'CH56 0483 5012 3456 7800 9', 'ort' => '', 'land' => '']);
        $b = $this->freigegeben(['waehrung' => 'CHF', 'kurs' => '', 'betrag' => '80', 'iban' => 'CH44 3199 9123 0008 8901 2', 'referenz' => '210000000003139471430009017', 'ort' => '', 'land' => '']);
        $euro = $this->freigegeben();
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12']);

        $this->importiere(['betrag' => '200.00', 'mitteilung' => 'Sammelauftrag']);

        $this->assertSame(['bezahlt', 'bezahlt', 'in_zahlung'], [$a->fresh()->status, $b->fresh()->status, $euro->fresh()->status]);
    }
}
