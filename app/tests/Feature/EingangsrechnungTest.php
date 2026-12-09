<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use App\Support\QrZahlteil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EingangsrechnungTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Konto $miete;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-06-15');
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
        $this->miete = Konto::where('nummer', '6000')->sole();
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function qr(string $betrag = '1250.00', string $waehrung = 'CHF'): string
    {
        return implode("\r\n", [
            'SPC', '0200', '1', 'CH4431999123000889012', 'S', 'Kulturzentrum Linde AG', 'Hauptstrasse', '12', '3011', 'Bern', 'CH',
            '', '', '', '', '', '', '',
            $betrag, $waehrung,
            'S', 'Musikverein', 'Dorfweg', '1', '3000', 'Bern', 'CH',
            'QRR', '210000000003139471430009017', 'Saalmiete Jahreskonzert', 'EPD',
        ]);
    }

    private function erfassen(array $mehr = []): Eingangsrechnung
    {
        $this->post('/buchhaltung/rechnungen', $mehr + [
            'lieferant' => 'Kulturzentrum Linde AG', 'iban' => 'CH44 3199 9123 0008 8901 2', 'referenz' => '21 00000 00003 13947 14300 09017',
            'betrag' => '1250', 'rechnungsdatum' => '2026-06-10', 'faellig_am' => '', 'text' => 'Saalmiete Jahreskonzert', 'konto' => $this->miete->id,
        ])->assertSessionHasNoErrors();

        return Eingangsrechnung::latest('id')->firstOrFail();
    }

    private function saldo(string $rolle): int
    {
        return app(Journal::class)->saldo(Konto::mitRolle($rolle), Geschaeftsjahr::firstOrFail());
    }

    public function test_the_qr_payload_is_read_and_checked(): void
    {
        $d = QrZahlteil::lies($this->qr());
        $this->assertSame('CH4431999123000889012', $d['iban']);
        $this->assertSame('Kulturzentrum Linde AG', $d['lieferant']);
        $this->assertSame('3011 Bern', $d['ort']);
        $this->assertSame(['strasse' => 'Hauptstrasse', 'hausnummer' => '12', 'plz' => '3011', 'ort' => 'Bern', 'land' => 'CH'], $d['adresse']);
        $this->assertSame('1250.00', $d['betrag']);
        $this->assertSame('210000000003139471430009017', $d['referenz']);
        $this->assertSame('Saalmiete Jahreskonzert', $d['mitteilung']);

        $this->assertNull(QrZahlteil::lies('https://example.com'));
        $this->assertNull(QrZahlteil::lies(str_replace('CH4431999123000889012', 'CH4431999123000889013', $this->qr())));
        $this->assertNull(QrZahlteil::lies($this->qr('', 'CHF'))['betrag']);

        $this->postJson('/buchhaltung/rechnungen/qr', ['text' => $this->qr()])->assertOk()->assertJsonPath('vorschlag', null);
        // Euro invoices are taken too; the rate is entered in the form.
        $this->postJson('/buchhaltung/rechnungen/qr', ['text' => $this->qr('10.00', 'EUR')])->assertOk()->assertJsonPath('waehrung', 'EUR');
        $this->postJson('/buchhaltung/rechnungen/qr', ['text' => 'irgendwas'])->assertStatus(422);
    }

    public function test_an_invoice_is_booked_as_payable_with_its_receipt_and_due_in_30_days(): void
    {
        $r = $this->erfassen(['belege' => [UploadedFile::fake()->createWithContent('linde.pdf', "%PDF-1.4\n%%EOF\n")]]);

        $this->assertSame(125000, $r->betrag_rappen);
        $this->assertSame('CH4431999123000889012', $r->iban);
        $this->assertSame('210000000003139471430009017', $r->referenz);
        $this->assertSame('2026-07-10', $r->faellig_am->toDateString());
        $this->assertSame(-125000, $this->saldo('verbindlichkeiten'));
        $this->assertSame(125000, app(Journal::class)->saldo($this->miete, Geschaeftsjahr::firstOrFail()));
        $this->assertCount(1, $r->belege);

        $buchung = Buchung::where('quelle_type', $r->getMorphClass())->where('quelle_id', $r->id)->sole();
        $this->get("/buchhaltung/buchungen/{$buchung->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('buchung.ursprung.url', "/buchhaltung/rechnungen/{$r->id}")->has('buchung.belege', 1));
        $this->get('/buchhaltung/rechnungen')->assertInertia(fn (AssertableInertia $p) => $p->where('anzahl', 1)->where('summe', "1'250.00"));
    }

    public function test_changing_an_invoice_rebooks_it_and_cancelling_reverses_it(): void
    {
        $r = $this->erfassen();
        $this->put("/buchhaltung/rechnungen/{$r->id}", [
            'lieferant' => 'Kulturzentrum Linde AG', 'betrag' => '1300', 'rechnungsdatum' => '2026-06-10', 'faellig_am' => '2026-06-30',
            'text' => 'Saalmiete Jahreskonzert', 'konto' => $this->miete->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(-130000, $this->saldo('verbindlichkeiten'));

        $this->post("/buchhaltung/rechnungen/{$r->id}/storno")->assertSessionHasNoErrors();
        $this->assertSame('storniert', $r->fresh()->status);
        $this->assertSame(0, $this->saldo('verbindlichkeiten'));
        $this->post("/buchhaltung/rechnungen/{$r->id}/storno")->assertForbidden();
    }

    public function test_the_next_invoice_of_the_same_supplier_gets_its_booking_suggested(): void
    {
        $this->erfassen();
        $this->postJson('/buchhaltung/rechnungen/qr', ['text' => $this->qr()])->assertOk()
            ->assertJsonPath('vorschlag.konto', (string) $this->miete->id)->assertJsonPath('vorschlag.text', 'Saalmiete Jahreskonzert');
    }

    public function test_invalid_input_and_closed_years_are_refused(): void
    {
        $basis = ['lieferant' => 'X', 'betrag' => '10', 'rechnungsdatum' => '2026-06-10', 'text' => 'Y', 'konto' => $this->miete->id];
        $this->post('/buchhaltung/rechnungen', ['iban' => 'CH00 1234'] + $basis)->assertSessionHasErrors('iban');
        $this->post('/buchhaltung/rechnungen', ['konto' => Konto::mitRolle('bank')->id] + $basis)->assertSessionHasErrors('konto');
        $this->post('/buchhaltung/rechnungen', ['rechnungsdatum' => '2025-12-01'] + $basis)->assertSessionHasErrors('rechnungsdatum');
        $this->post('/buchhaltung/rechnungen', ['faellig_am' => '2026-06-01'] + $basis)->assertSessionHasErrors('faellig_am');

        $r = $this->erfassen();
        Geschaeftsjahr::query()->update(['abgeschlossen_am' => now()]);
        $this->post("/buchhaltung/rechnungen/{$r->id}/storno")->assertForbidden();
    }

    public function test_auditors_and_readers_see_invoices_but_cannot_change_them(): void
    {
        $r = $this->erfassen();
        $revision = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Revision, 'gueltig_bis' => '2026-12-31']);
        $this->actingAs($revision)->get('/buchhaltung/rechnungen')->assertOk();
        $this->actingAs($revision)->get("/buchhaltung/rechnungen/{$r->id}")->assertOk();
        $this->actingAs($revision)->get('/buchhaltung/rechnungen/neu')->assertForbidden();

        $leser = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser)->post("/buchhaltung/rechnungen/{$r->id}/storno")->assertForbidden();
    }
}
