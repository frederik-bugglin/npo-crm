<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Bankbuchung;
use App\Models\Bankverbindung;
use App\Models\Beitragsrechnung;
use App\Models\Guthaben;
use App\Models\Kontakt;
use App\Models\Spende;
use App\Models\User;
use App\Services\Beitraege\Beitragslauf;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use App\Services\Zahlungen\CamtLeser;
use App\Support\Referenz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

class ZahlungTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function importiere(array $buchungen, string $art = '053')
    {
        return $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug($buchungen, $art))]);
    }

    public function test_reader_takes_amount_party_reference_and_message_from_camt(): void
    {
        $xml = Camt::auszug([['betrag' => '120.50', 'name' => 'Anna Muster', 'iban' => 'CH56 0483 5012 3456 7800 9', 'mitteilung' => 'Spende Ferienlager', 'adresse' => ['Gasse 1', '8000', 'Zürich']]], '054');
        $daten = (new CamtLeser)->lies($xml);

        $this->assertSame('camt.054', $daten['format']);
        $this->assertSame('CH9300762011623852957', $daten['konto_iban']);
        $b = $daten['buchungen'][0];
        $this->assertSame(12050, $b['betrag_rappen']);
        $this->assertSame('gutschrift', $b['richtung']);
        $this->assertSame('Anna Muster', $b['gegenpartei_name']);
        $this->assertSame('Gasse 1, 8000 Zürich', $b['gegenpartei_adresse']);
        $this->assertSame('CH', $b['gegenpartei_land']);
        $this->assertSame('CH5604835012345678009', $b['gegenpartei_iban']);
        $this->assertSame('Spende Ferienlager', $b['mitteilung']);
        $this->assertSame('2026-03-15', $b['valuta']);
    }

    public function test_reader_rejects_files_that_are_no_statement(): void
    {
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('x.xml', '<html></html>')])->assertSessionHasErrors('datei');
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('x.csv', 'a;b;c')])->assertSessionHasErrors('datei');
    }

    public function test_own_reference_assigns_donation_and_fee_without_asking(): void
    {
        $kontakt = Kontakt::factory()->create();
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $kontakt->id, 'betrag_rappen' => 8000]);

        $this->importiere([
            ['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $kontakt->id)],
            ['betrag' => '80.00', 'referenz' => Referenz::scor(Referenz::ZWECK_BEITRAG, $kontakt->id, $rechnung->id)],
        ])->assertSessionHas('status', fn ($s) => str_contains($s, '2 neue Buchungen') && str_contains($s, '2 automatisch'));

        $this->assertSame(5000, (int) Spende::where('kontakt_id', $kontakt->id)->sum('betrag_rappen'));
        $this->assertSame('bezahlt', $rechnung->fresh()->status);
        $this->assertSame(0, Bankbuchung::pruefliste()->count());
    }

    public function test_reimporting_the_same_file_skips_known_entries(): void
    {
        $kontakt = Kontakt::factory()->create();
        $buchungen = [['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $kontakt->id)]];

        $this->importiere($buchungen);
        $zweiter = $this->importiere($buchungen);
        $zweiter->assertSessionHas('status', fn ($s) => str_contains($s, '0 neue') && str_contains($s, '1 schon importiert'));

        $this->assertSame(1, Spende::count());
        $this->assertSame(1, Bankbuchung::count());
    }

    public function test_partial_payment_leaves_rest_open_and_overpayment_goes_to_review(): void
    {
        $kontakt = Kontakt::factory()->create();
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $kontakt->id, 'betrag_rappen' => 8000]);
        $ref = Referenz::scor(Referenz::ZWECK_BEITRAG, $kontakt->id, $rechnung->id);

        $this->importiere([['betrag' => '30.00', 'referenz' => $ref, 'ref' => 'A']]);
        $this->assertSame('teilweise', $rechnung->fresh()->status);
        $this->assertSame(5000, $rechnung->fresh()->offenRappen());

        $this->importiere([['betrag' => '100.00', 'referenz' => $ref, 'ref' => 'B']]);
        $buchung = Bankbuchung::where('bankreferenz', 'B')->first();
        $this->assertSame('vorgeschlagen', $buchung->status);
        $this->assertSame(['beitrag' => 5000, 'beitragsrechnung_id' => $rechnung->id, 'spende' => 5000], $buchung->vorschlag);

        // The treasurer accepts the proposal: rest of the fee plus a donation.
        $this->post("/zahlungen/{$buchung->id}/bestaetigen", ['kontakt_id' => $kontakt->id, 'beitrag' => '50.00', 'beitragsrechnung_id' => $rechnung->id, 'spende' => '50'])->assertSessionHasNoErrors();
        $this->assertSame('bezahlt', $rechnung->fresh()->status);
        $this->assertSame(5000, (int) Spende::sum('betrag_rappen'));
    }

    public function test_known_iban_without_open_invoice_is_proposed_as_donation_unless_switched_on(): void
    {
        $kontakt = Kontakt::factory()->create();
        Bankverbindung::create(['kontakt_id' => $kontakt->id, 'iban' => 'CH5604835012345678009']);

        $this->importiere([['betrag' => '40.00', 'iban' => 'CH5604835012345678009', 'ref' => 'X1']]);
        $b = Bankbuchung::where('bankreferenz', 'X1')->first();
        $this->assertSame('vorgeschlagen', $b->status);
        $this->assertSame($kontakt->id, $b->kontakt_id);
        $this->assertSame(0, Spende::count());

        $this->user->organisation->update(['auto_spende' => true]);
        $this->importiere([['betrag' => '40.00', 'iban' => 'CH5604835012345678009', 'ref' => 'X2']]);
        $this->assertSame('automatisch', Bankbuchung::where('bankreferenz', 'X2')->first()->status);
        $this->assertSame(1, Spende::count());
    }

    public function test_known_iban_pays_open_invoice(): void
    {
        $kontakt = Kontakt::factory()->create();
        Bankverbindung::create(['kontakt_id' => $kontakt->id, 'iban' => 'CH5604835012345678009']);
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $kontakt->id, 'betrag_rappen' => 8000]);

        $this->importiere([['betrag' => '80.00', 'iban' => 'CH5604835012345678009']]);

        $this->assertSame('bezahlt', $rechnung->fresh()->status);
    }

    public function test_unknown_payer_is_proposed_by_name_and_iban_is_remembered_on_confirmation(): void
    {
        $kontakt = Kontakt::factory()->create(['vorname' => 'Beat', 'nachname' => 'Zumstein']);
        Kontakt::factory()->create(['vorname' => 'Anna', 'nachname' => 'Zumstein']);

        $this->importiere([['betrag' => '25.00', 'name' => 'ZUMSTEIN BEAT', 'iban' => 'CH5604835012345678009', 'ref' => 'N1']]);
        $b = Bankbuchung::where('bankreferenz', 'N1')->first();
        $this->assertSame($kontakt->id, $b->kontakt_id);
        $this->assertSame('vorgeschlagen', $b->status);

        $this->get("/zahlungen/{$b->id}")->assertInertia(fn (AssertableInertia $p) => $p->component('zahlungen/show')->where('vorschlag.spende', '25.00'));
        $this->post("/zahlungen/{$b->id}/bestaetigen", ['kontakt_id' => $kontakt->id, 'spende' => '25.00'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bankverbindungen', ['kontakt_id' => $kontakt->id, 'iban' => 'CH5604835012345678009']);
        $this->assertDatabaseHas('protokoll', ['aktion' => 'zugeordnet', 'objekt_id' => $b->id]);
    }

    public function test_split_must_add_up_and_can_be_ignored_or_undone(): void
    {
        $kontakt = Kontakt::factory()->create();
        $this->importiere([['betrag' => '60.00', 'name' => 'Niemand', 'ref' => 'S1']]);
        $b = Bankbuchung::where('bankreferenz', 'S1')->first();

        $this->post("/zahlungen/{$b->id}/bestaetigen", ['kontakt_id' => $kontakt->id, 'spende' => '50'])->assertSessionHasErrors('spende');
        $this->post("/zahlungen/{$b->id}/bestaetigen", ['kontakt_id' => $kontakt->id, 'spende' => '40', 'guthaben' => '20'])->assertSessionHasNoErrors();
        $this->assertSame(2000, (int) $kontakt->guthaben()->sum('betrag_rappen'));

        $this->post("/zahlungen/{$b->id}/aufheben");
        $this->assertSame('vorgeschlagen', $b->fresh()->status);
        $this->assertSame(0, Spende::count());
        $this->assertSame(0, $kontakt->guthaben()->count());

        $this->post("/zahlungen/{$b->id}/ignorieren");
        $this->assertSame('ignoriert', $b->fresh()->status);
    }

    public function test_reversal_cancels_donation_and_reopens_invoice(): void
    {
        $kontakt = Kontakt::factory()->create();
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $kontakt->id, 'betrag_rappen' => 8000]);
        $this->importiere([
            ['betrag' => '80.00', 'referenz' => Referenz::scor(Referenz::ZWECK_BEITRAG, $kontakt->id, $rechnung->id), 'ref' => 'G1'],
            ['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $kontakt->id), 'ref' => 'G2'],
            ['betrag' => '80.00', 'richtung' => 'belastung', 'rueck' => true, 'ref' => 'R1', 'valuta' => '2026-03-20'],
            ['betrag' => '50.00', 'richtung' => 'belastung', 'rueck' => true, 'ref' => 'R2', 'valuta' => '2026-03-20'],
            ['betrag' => '300.00', 'richtung' => 'belastung', 'name' => 'Druckerei', 'ref' => 'D1'],
        ]);
        $this->assertSame('belastung', Bankbuchung::where('bankreferenz', 'D1')->first()->status);

        $r1 = Bankbuchung::where('bankreferenz', 'R1')->first();
        $this->assertSame('vorgeschlagen', $r1->status);
        $this->get("/zahlungen/{$r1->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('kandidaten', 1));
        $this->post("/zahlungen/{$r1->id}/rueckbuchen", ['original_id' => Bankbuchung::where('bankreferenz', 'G1')->value('id')]);
        $this->assertSame('offen', $rechnung->fresh()->status);

        $this->post('/zahlungen/'.Bankbuchung::where('bankreferenz', 'R2')->value('id').'/rueckbuchen', ['original_id' => Bankbuchung::where('bankreferenz', 'G2')->value('id')]);
        $this->assertSame(0, (int) Spende::gueltig()->sum('betrag_rappen'));
        $this->assertNotNull(Spende::first()->storniert_am);
    }

    public function test_new_contact_can_be_created_from_payer_details(): void
    {
        $this->importiere([['betrag' => '30.00', 'name' => 'Lea Brunner', 'adresse' => ['Seeweg 4', '6000', 'Luzern'], 'ref' => 'K1']]);
        $b = Bankbuchung::where('bankreferenz', 'K1')->first();

        $this->post("/zahlungen/{$b->id}/kontakt", $this->get("/zahlungen/{$b->id}")->inertiaProps('neuerKontakt'))->assertSessionHasNoErrors();

        $kontakt = Kontakt::where('nachname', 'Brunner')->firstOrFail();
        $this->assertSame(['Lea', 'Seeweg 4', '6000', 'Luzern'], [$kontakt->vorname, $kontakt->strasse, $kontakt->plz, $kontakt->ort]);
        $this->assertSame($kontakt->id, $b->fresh()->kontakt_id);
        $this->post("/zahlungen/{$b->id}/bestaetigen", ['kontakt_id' => $kontakt->id, 'spende' => '30'])->assertSessionHasNoErrors();
        $this->assertSame(3000, (int) $kontakt->spenden()->sum('betrag_rappen'));
    }

    public function test_new_contact_gets_country_and_language_from_the_reported_address_before_the_account(): void
    {
        // A Swiss account of someone living in France.
        $this->importiere([['betrag' => '30.00', 'name' => 'Léa Exemple', 'iban' => 'CH5604835012345678009', 'adresse' => ['1 rue Modèle', '75001', 'Paris', 'FR'], 'ref' => 'K2']]);
        $b = Bankbuchung::where('bankreferenz', 'K2')->first();

        $this->post("/zahlungen/{$b->id}/kontakt", $this->get("/zahlungen/{$b->id}")->inertiaProps('neuerKontakt'))->assertSessionHasNoErrors();

        $kontakt = Kontakt::where('nachname', 'Exemple')->firstOrFail();
        $this->assertSame(['FR', 'fr', '75001'], [$kontakt->land, $kontakt->sprache, $kontakt->plz]);
    }

    public function test_manual_donations_and_contacts_with_financial_records_are_kept(): void
    {
        $kontakt = Kontakt::factory()->create();
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '1\'000', 'datum' => '2026-01-10', 'zahlungsart' => 'bar'])->assertSessionHasNoErrors();
        $this->assertSame(100000, (int) Spende::sum('betrag_rappen'));
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '0', 'datum' => '2026-01-10', 'zahlungsart' => 'bar'])->assertSessionHasErrors('betrag');

        $this->delete("/kontakte/{$kontakt->id}")->assertSessionHas('fehler');
        $this->assertNotNull($kontakt->fresh());
    }

    public function test_review_list_is_for_treasurer_and_admin_and_stays_per_organisation(): void
    {
        $this->importiere([['betrag' => '10.00', 'name' => 'Irgendwer', 'ref' => 'P1']]);
        $b = Bankbuchung::first();
        $this->get('/zahlungen')->assertInertia(fn (AssertableInertia $p) => $p->component('zahlungen/index')->where('anzahlPruefen', 1)->has('buchungen.data', 1));

        $this->actingAs($this->fremderBenutzer());
        $this->get("/zahlungen/{$b->id}")->assertNotFound();
        $this->get('/zahlungen')->assertInertia(fn (AssertableInertia $p) => $p->where('anzahlPruefen', 0));

        $this->actingAs(User::factory()->create(['rolle' => Rolle::Lesen]));
        $this->get('/zahlungen')->assertForbidden();
    }

    private function id(string $ref): int
    {
        return Bankbuchung::where('bankreferenz', $ref)->value('id');
    }

    public function test_a_debit_reverses_one_credit_only_and_reversed_entries_cannot_be_confirmed_or_ignored(): void
    {
        $k = Kontakt::factory()->create();
        $this->importiere([
            ['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $k->id), 'ref' => 'G1'],
            ['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $k->id), 'ref' => 'G2'],
            ['betrag' => '50.00', 'richtung' => 'belastung', 'rueck' => true, 'ref' => 'R1'],
        ]);
        $this->post('/zahlungen/'.$this->id('R1').'/rueckbuchen', ['original_id' => $this->id('G1')]);
        $this->post('/zahlungen/'.$this->id('R1').'/rueckbuchen', ['original_id' => $this->id('G2')])->assertSessionHas('fehler');
        $this->post('/zahlungen/'.$this->id('G1').'/bestaetigen', ['kontakt_id' => $k->id, 'spende' => '50'])->assertSessionHas('fehler');
        $this->post('/zahlungen/'.$this->id('G1').'/ignorieren')->assertSessionHas('fehler');

        $this->assertSame(5000, (int) Spende::gueltig()->sum('betrag_rappen'));
        $this->assertSame(1, Spende::whereNotNull('storniert_am')->count());
    }

    public function test_a_reversed_patron_fee_leaves_the_receipt_of_its_own_year_and_none_of_the_next(): void
    {
        $k = Kontakt::factory()->create();
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $k->id, 'betrag_rappen' => 8000, 'zaehlt_als_spende' => true]);
        $this->importiere([
            ['betrag' => '80.00', 'referenz' => Referenz::scor(Referenz::ZWECK_BEITRAG, $k->id, $rechnung->id), 'ref' => 'G1', 'valuta' => '2025-12-20'],
            ['betrag' => '80.00', 'richtung' => 'belastung', 'rueck' => true, 'ref' => 'R1', 'valuta' => '2026-01-10'],
        ]);
        $this->post('/zahlungen/'.$this->id('R1').'/rueckbuchen', ['original_id' => $this->id('G1')]);

        $lauf = app(Bescheinigungslauf::class);
        $this->assertFalse($lauf->zuwendungen(2025)->has($k->id));
        $this->assertFalse($lauf->zuwendungen(2026)->has($k->id));
        $this->assertSame(['offen', 8000], [$rechnung->fresh()->status, $rechnung->fresh()->offenRappen()]);
    }

    public function test_reversing_a_prepayment_already_settled_against_a_fee_reopens_the_fee(): void
    {
        $k = Kontakt::factory()->create(['email' => 'g@example.org']);
        $this->importiere([['betrag' => '100.00', 'ref' => 'G1'], ['betrag' => '100.00', 'richtung' => 'belastung', 'rueck' => true, 'ref' => 'R1']]);
        $this->post('/zahlungen/'.$this->id('G1').'/bestaetigen', ['kontakt_id' => $k->id, 'guthaben' => '100']);
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $k->id, 'betrag_rappen' => 10000]);
        app(Beitragslauf::class)->verrechneGuthaben($rechnung);
        $this->assertSame('bezahlt', $rechnung->fresh()->status);

        $this->post('/zahlungen/'.$this->id('R1').'/rueckbuchen', ['original_id' => $this->id('G1')]);

        $this->assertSame(['offen', 10000], [$rechnung->fresh()->status, $rechnung->fresh()->offenRappen()]);
        $this->assertNotNull(Guthaben::sole()->storniert_am);
    }

    public function test_a_foreign_currency_credit_cannot_be_confirmed_as_francs(): void
    {
        $k = Kontakt::factory()->create();
        $this->importiere([['betrag' => '100.00', 'waehrung' => 'EUR', 'ref' => 'E1']]);

        $this->post('/zahlungen/'.$this->id('E1').'/bestaetigen', ['kontakt_id' => $k->id, 'spende' => '100'])->assertSessionHas('fehler');

        $this->assertSame(0, Spende::count());
    }

    public function test_confirming_again_after_undoing_keeps_the_thank_you_state(): void
    {
        $k = Kontakt::factory()->create();
        $this->importiere([['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $k->id), 'ref' => 'G1']]);
        Spende::sole()->update(['dank_status' => 'verschickt']);

        $this->post('/zahlungen/'.$this->id('G1').'/aufheben');
        $this->post('/zahlungen/'.$this->id('G1').'/bestaetigen', ['kontakt_id' => $k->id, 'spende' => '50']);

        $this->assertSame('verschickt', Spende::sole()->dank_status);
    }
}
