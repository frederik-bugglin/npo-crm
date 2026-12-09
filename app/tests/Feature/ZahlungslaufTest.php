<?php

namespace Tests\Feature;

use App\Models\Bankbuchung;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\User;
use App\Models\Zahlungslauf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

class ZahlungslaufTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10');
        $this->actingAs(User::factory()->create());
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
        Organisation::aktuelle()->update(['iban' => 'CH9300762011623852957']);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function freigegeben(array $felder = []): Eingangsrechnung
    {
        $this->post('/buchhaltung/rechnungen', $felder + [
            'lieferant' => 'Druckerei Müller & Söhne', 'betrag' => '480.50', 'rechnungsdatum' => '2026-03-05', 'text' => 'Programmhefte',
            'konto' => Konto::where('nummer', '6000')->sole()->id, 'iban' => 'CH56 0483 5012 3456 7800 9',
        ])->assertSessionHasNoErrors();
        $r = Eingangsrechnung::latest('id')->firstOrFail();
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->updated_at->getTimestamp()]);

        return $r->fresh();
    }

    public function test_released_invoices_go_into_a_valid_payment_file(): void
    {
        $a = $this->freigegeben(['iban' => 'CH44 3199 9123 0008 8901 2', 'referenz' => '210000000003139471430009017', 'strasse' => 'Hauptstrasse', 'hausnummer' => '12', 'plz' => '3011', 'ort' => 'Bern', 'land' => 'ch']);
        $b = $this->freigegeben(['betrag' => '75', 'text' => 'Saalmiete']);
        $this->post('/buchhaltung/rechnungen', [
            'lieferant' => 'Ohne Konto', 'betrag' => '10', 'rechnungsdatum' => '2026-03-05', 'text' => 'Bar', 'konto' => Konto::where('nummer', '6000')->sole()->id,
        ]);

        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12'])->assertSessionHasNoErrors()->assertSessionHas('status');

        $lauf = Zahlungslauf::sole();
        $this->assertSame([2, 55550], [$lauf->anzahl, $lauf->summe_rappen]);
        $this->assertSame(['in_zahlung', 'in_zahlung'], [$a->fresh()->status, $b->fresh()->status]);

        $doc = new \DOMDocument;
        $doc->loadXML($lauf->xml);
        $x = new \DOMXPath($doc);
        $x->registerNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
        $this->assertSame('555.50', $x->evaluate('string(//p:GrpHdr/p:CtrlSum)'));
        $this->assertSame('2026-03-12', $x->evaluate('string(//p:ReqdExctnDt/p:Dt)'));
        $this->assertSame('CH9300762011623852957', $x->evaluate('string(//p:DbtrAcct//p:IBAN)'));
        $this->assertSame('QRR', $x->evaluate('string(//p:CdtTrfTxInf[1]//p:Prtry)'));
        $this->assertSame('Saalmiete', $x->evaluate('string(//p:CdtTrfTxInf[2]//p:Ustrd)'));
        $this->assertSame('Druckerei Müller & Söhne', $x->evaluate('string(//p:CdtTrfTxInf[1]/p:Cdtr/p:Nm)'));
        $adresse = '//p:CdtTrfTxInf[1]/p:Cdtr/p:PstlAdr/';
        $this->assertSame(['Hauptstrasse', '12', '3011', 'Bern', 'CH'], array_map(fn ($f) => $x->evaluate("string({$adresse}p:{$f})"), ['StrtNm', 'BldgNb', 'PstCd', 'TwnNm', 'Ctry']));
        // Without town and country no address is sent.
        $this->assertSame(0.0, $x->evaluate('count(//p:CdtTrfTxInf[2]/p:Cdtr/p:PstlAdr)'));

        $this->get("/buchhaltung/zahlungslaeufe/{$lauf->id}/datei")->assertOk()->assertHeader('content-disposition');
        // A second run finds nothing new.
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12'])->assertSessionHas('fehler');
        $this->assertSame(1, Zahlungslauf::count());
    }

    /** Checks the file against the official SPS schema; the schema is not shipped, point SPS_XSD at a local copy. */
    public function test_the_payment_file_matches_the_official_sps_schema(): void
    {
        $xsd = getenv('SPS_XSD') ?: '';
        if ($xsd === '' || ! is_file($xsd)) {
            $this->markTestSkipped('SPS_XSD zeigt auf keine Schemadatei.');
        }
        $this->freigegeben(['iban' => 'CH44 3199 9123 0008 8901 2', 'referenz' => '210000000003139471430009017', 'strasse' => 'Hauptstrasse', 'hausnummer' => '12a', 'plz' => '3011', 'ort' => 'Bern', 'land' => 'CH']);
        $this->freigegeben(['referenz' => 'RF18539007547034', 'lieferant' => 'Imprimerie & Fils <Genève>', 'ort' => 'Genève', 'land' => 'CH']);
        $this->freigegeben(['betrag' => '75', 'text' => 'Saalmiete mit Umlauten äöü und einem sehr langen Text, der über die Grenze von hundertvierzig Zeichen hinausgeht, damit die Kürzung geprüft wird']);
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12'])->assertSessionHasNoErrors();

        $doc = new \DOMDocument;
        $doc->loadXML(Zahlungslauf::sole()->xml);
        libxml_use_internal_errors(true);
        $gueltig = $doc->schemaValidate($xsd);
        $fehler = array_map(fn ($e) => trim($e->message), libxml_get_errors());
        libxml_clear_errors();
        $this->assertTrue($gueltig, implode("\n", $fehler));
    }

    public function test_an_address_needs_town_and_country(): void
    {
        $this->post('/buchhaltung/rechnungen', [
            'lieferant' => 'Druckerei', 'betrag' => '10', 'rechnungsdatum' => '2026-03-05', 'text' => 'x', 'konto' => Konto::where('nummer', '6000')->sole()->id,
            'strasse' => 'Gasse 1', 'plz' => '3000',
        ])->assertSessionHasErrors('ort');
        $this->post('/buchhaltung/rechnungen', [
            'lieferant' => 'Druckerei', 'betrag' => '10', 'rechnungsdatum' => '2026-03-05', 'text' => 'x', 'konto' => Konto::where('nummer', '6000')->sole()->id,
            'ort' => 'Bern',
        ])->assertSessionHasErrors('land');
    }

    public function test_the_bank_debit_marks_the_invoice_paid_and_books_payables_against_the_bank(): void
    {
        $r = $this->freigegeben();
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12']);

        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            ['betrag' => '480.50', 'richtung' => 'belastung', 'name' => 'Druckerei Müller', 'iban' => 'CH5604835012345678009', 'valuta' => '2026-03-12'],
        ]))])->assertSessionHasNoErrors();

        $r->refresh();
        $this->assertSame('bezahlt', $r->status);
        $this->assertSame('2026-03-12', $r->bezahlt_am->toDateString());
        $bank = Bankbuchung::sole();
        $buchung = Buchung::where('quelle_type', $bank->getMorphClass())->where('quelle_id', $bank->id)->whereNull('storno_von_id')->sole();
        $soll = $buchung->zeilen()->where('soll_rappen', '>', 0)->with('konto')->get()->map(fn ($z) => $z->konto->rolle)->all();
        $this->assertSame(['verbindlichkeiten'], $soll);
        $this->get('/buchhaltung/rechnungen')->assertInertia(fn (AssertableInertia $p) => $p->where('anzahl', 0));
    }

    public function test_a_payment_the_bank_did_not_make_needs_a_fresh_release(): void
    {
        $r = $this->freigegeben();
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12']);
        $this->post("/buchhaltung/rechnungen/{$r->id}/nicht-bezahlt")->assertSessionHasNoErrors();
        $this->assertSame('offen', $r->fresh()->status);
        $this->assertNull($r->fresh()->zahlungslauf_id);
        $this->assertNull($r->fresh()->freigabe1_von);
        $this->post("/buchhaltung/rechnungen/{$r->id}/storno")->assertSessionHasNoErrors();
    }

    public function test_without_the_organisation_iban_no_file_is_made(): void
    {
        $this->freigegeben();
        Organisation::aktuelle()->update(['iban' => null]);
        $this->post('/buchhaltung/rechnungen/zahlen', ['ausfuehrung_am' => '2026-03-12'])->assertSessionHas('fehler');
        $this->assertSame(0, Zahlungslauf::count());
    }
}
