<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Beitragsrechnung;
use App\Models\Guthaben;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\User;
use App\Support\Referenz;
use App\Support\StandardVorlagen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

class BeitragTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mitgliedschaftstyp $aktiv;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-02-01');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->user->organisation->update(['iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern']);
        $this->aktiv = Mitgliedschaftstyp::factory()->create(['name' => 'Aktivmitglied', 'beitrag_rappen' => 8000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mitglied(array $kontakt = [], array $mitgliedschaft = []): Kontakt
    {
        $k = Kontakt::factory()->create($kontakt);
        Mitgliedschaft::factory()->create(['kontakt_id' => $k->id, 'mitgliedschaftstyp_id' => $this->aktiv->id, 'beginn' => '2020-01-01', ...$mitgliedschaft]);

        return $k;
    }

    private function lauf(array $werte = []): TestResponse
    {
        return $this->post('/beitraege/lauf', ['jahr' => 2026, 'stichtag' => '2026-01-01', 'rechnungsdatum' => '2026-02-01', 'faellig_am' => '2026-03-03', ...$werte]);
    }

    public function test_preview_counts_active_memberships_with_fee_and_skips_those_already_invoiced(): void
    {
        $this->mitglied();
        $this->mitglied([], ['beitrag_rappen' => 12000]);
        $this->mitglied([], ['ende' => '2025-12-31']);
        $gratis = Mitgliedschaftstyp::factory()->create(['name' => 'Ehrenmitglied', 'beitrag_rappen' => 0]);
        Mitgliedschaft::factory()->create(['kontakt_id' => Kontakt::factory()->create()->id, 'mitgliedschaftstyp_id' => $gratis->id, 'beginn' => '2020-01-01']);

        $this->get('/beitraege/lauf?jahr=2026&stichtag=2026-01-01')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('beitraege/lauf')
            ->where('vorschau.anzahl', 2)
            ->where('vorschau.total', '200.00'));

        $this->lauf()->assertSessionHas('status', fn ($s) => str_starts_with($s, '2 Beitragsrechnungen erstellt'));
        $this->assertSame(20000, (int) Beitragsrechnung::sum('betrag_rappen'));

        // A second run only picks up new members.
        $this->mitglied();
        $this->lauf()->assertSessionHas('status', fn ($s) => str_starts_with($s, '1 Beitragsrechnungen erstellt'));
        $this->lauf()->assertSessionHas('fehler');
        $this->assertSame(3, Beitragsrechnung::count());
    }

    public function test_prepayment_is_settled_and_a_larger_one_keeps_its_rest(): void
    {
        $voll = $this->mitglied();
        $teil = $this->mitglied();
        Guthaben::create(['kontakt_id' => $voll->id, 'betrag_rappen' => 10000, 'datum' => '2025-11-01']);
        Guthaben::create(['kontakt_id' => $teil->id, 'betrag_rappen' => 3000, 'datum' => '2025-11-01']);

        $this->lauf()->assertSessionHas('status', fn ($s) => str_contains($s, '1 davon mit Guthaben schon bezahlt'));

        $this->assertSame('bezahlt', Beitragsrechnung::where('kontakt_id', $voll->id)->first()->status);
        $this->assertSame(2000, (int) Guthaben::verfuegbar()->where('kontakt_id', $voll->id)->sum('betrag_rappen'));
        $r = Beitragsrechnung::where('kontakt_id', $teil->id)->first();
        $this->assertSame(['teilweise', 5000], [$r->status, $r->offenRappen()]);
        $this->assertSame(0, Guthaben::verfuegbar()->where('kontakt_id', $teil->id)->count());
    }

    public function test_invoice_pdf_contains_one_page_per_open_invoice_with_reference(): void
    {
        $this->mitglied(['vorname' => 'Anna', 'nachname' => 'Aebi', 'strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich']);
        $this->mitglied();
        $this->lauf();

        $antwort = $this->get('/beitraege/pdf?jahr=2026');
        $antwort->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $antwort->getContent()));

        $r = Beitragsrechnung::first();
        $this->get("/beitraege/{$r->id}/pdf")->assertOk();
    }

    public function test_payment_with_invoice_reference_marks_invoice_paid(): void
    {
        $k = $this->mitglied();
        $this->lauf();
        $r = Beitragsrechnung::first();

        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('a.xml', Camt::auszug([
            ['betrag' => '80.00', 'referenz' => Referenz::scor(Referenz::ZWECK_BEITRAG, $k->id, $r->id)],
        ]))]);

        $this->assertSame('bezahlt', $r->fresh()->status);
        $this->get('/beitraege?jahr=2026')->assertInertia(fn (AssertableInertia $p) => $p->where('summen.offen', '0.00')->where('summen.anzahl', 1));
    }

    public function test_overdue_invoices_get_reminders_at_most_every_30_days(): void
    {
        $this->mitglied();
        $this->mitglied();
        $this->lauf();
        $bezahlt = Beitragsrechnung::first();
        $this->post("/beitraege/{$bezahlt->id}/barzahlung", ['betrag' => '80', 'datum' => '2026-02-01'])->assertSessionHasNoErrors();
        $this->assertSame('bezahlt', $bezahlt->fresh()->status);

        $this->post('/beitraege/mahnen')->assertSessionHas('fehler');

        Carbon::setTestNow('2026-03-10');
        $this->get('/beitraege')->assertInertia(fn (AssertableInertia $p) => $p->where('mahnbar', 1));
        $this->post('/beitraege/mahnen')->assertSessionHas('status', fn ($s) => str_starts_with($s, '1 Zahlungserinnerungen vorbereitet'));
        $offen = Beitragsrechnung::where('status', 'offen')->first();
        $this->assertSame(1, $offen->mahnstufe);
        $this->get('/beitraege/mahnungen-pdf?datum=2026-03-10')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        Carbon::setTestNow('2026-03-20');
        $this->post('/beitraege/mahnen')->assertSessionHas('fehler');
        Carbon::setTestNow('2026-04-10');
        $this->post('/beitraege/mahnen');
        $this->assertSame(2, $offen->fresh()->mahnstufe);
    }

    public function test_waived_invoice_is_not_reminded_and_can_be_reopened(): void
    {
        $this->mitglied();
        $this->lauf();
        $r = Beitragsrechnung::first();

        $this->post("/beitraege/{$r->id}/erlassen");
        $this->assertSame(0, $r->fresh()->offenRappen());
        Carbon::setTestNow('2026-04-01');
        $this->post('/beitraege/mahnen')->assertSessionHas('fehler');

        $this->post("/beitraege/{$r->id}/oeffnen");
        $this->assertSame('offen', $r->fresh()->status);
    }

    public function test_cash_payment_cannot_exceed_open_amount(): void
    {
        $this->mitglied();
        $this->lauf();
        $r = Beitragsrechnung::first();

        $this->post("/beitraege/{$r->id}/barzahlung", ['betrag' => '100', 'datum' => '2026-02-01'])->assertSessionHasErrors('betrag');
        $this->post("/beitraege/{$r->id}/barzahlung", ['betrag' => '30', 'datum' => '2026-02-01'])->assertSessionHasNoErrors();
        $this->assertSame('teilweise', $r->fresh()->status);
        $this->get("/beitraege/{$r->id}")->assertInertia(fn (AssertableInertia $p) => $p->component('beitraege/show')->where('rechnung.offen', '50.00')->has('rechnung.zahlungen', 1));
    }

    public function test_invoices_stay_within_the_organisation_and_need_the_treasurer_role(): void
    {
        $this->mitglied();
        $this->lauf();
        $r = Beitragsrechnung::first();

        $this->actingAs($this->fremderBenutzer());
        $this->get("/beitraege/{$r->id}")->assertNotFound();
        $this->get('/beitraege?jahr=2026')->assertInertia(fn (AssertableInertia $p) => $p->where('summen.anzahl', 0));

        $this->actingAs(User::factory()->create(['rolle' => Rolle::Lesen]));
        $this->get('/beitraege')->assertForbidden();
    }

    public function test_standard_texts_greet_informally_and_fall_back_without_first_name(): void
    {
        $anna = Kontakt::factory()->create(['anrede' => 'frau', 'vorname' => 'Anna', 'nachname' => 'Aebi']);
        $ohne = Kontakt::factory()->create(['anrede' => 'herr', 'vorname' => null, 'nachname' => 'Brunner']);

        $this->assertSame('Liebe Anna', StandardVorlagen::kontaktWerte($anna)['anrede_du']);
        $this->assertSame('Sehr geehrter Herr Brunner', StandardVorlagen::kontaktWerte($ohne)['anrede_du']);
        $this->assertStringStartsWith('{anrede_du}', StandardVorlagen::text('beitragsrechnung')['text']);
    }
}
