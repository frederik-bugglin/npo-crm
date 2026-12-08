<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Mail\BriefMail;
use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Bescheinigung;
use App\Models\Kontakt;
use App\Models\Kontoimport;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\User;
use App\Models\Vorlage;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use App\Services\Dokument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Support\PdfA;
use Tests\TestCase;

class BescheinigungTest extends TestCase
{
    use PdfA, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-10');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->user->organisation->update(['iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function spende(Kontakt $k, int $rappen, string $datum, array $mehr = []): Spende
    {
        return Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => $rappen, 'datum' => $datum, 'zahlungsart' => 'bank', 'herkunft' => 'manuell', 'dank_status' => 'vorgeschlagen', ...$mehr]);
    }

    public function test_yearly_total_lists_donations_of_that_year_only_and_skips_reversed_ones(): void
    {
        $k = Kontakt::factory()->create();
        $this->spende($k, 5000, '2026-03-01');
        $this->spende($k, 2500, '2026-11-20');
        $this->spende($k, 9900, '2025-12-31');
        $this->spende($k, 1000, '2026-05-05', ['storniert_am' => '2026-05-10']);

        $z = app(Bescheinigungslauf::class)->zuwendungen(2026)->get($k->id);

        $this->assertSame(7500, $z['betrag_rappen']);
        $this->assertSame(['2026-03-01', '2026-11-20'], array_column($z['positionen'], 'datum'));
    }

    public function test_patron_fees_count_by_payment_date_including_settled_credit_but_ordinary_and_reversed_fees_do_not(): void
    {
        $k = Kontakt::factory()->create();
        $goenner = Mitgliedschaftstyp::factory()->create(['name' => 'Gönner', 'beitrag_rappen' => 10000]);
        $m = Mitgliedschaft::factory()->create(['kontakt_id' => $k->id, 'mitgliedschaftstyp_id' => $goenner->id, 'beginn' => '2020-01-01']);
        $r = Beitragsrechnung::factory()->create(['kontakt_id' => $k->id, 'mitgliedschaft_id' => $m->id, 'jahr' => 2026, 'betrag_rappen' => 10000, 'zaehlt_als_spende' => true]);
        Beitragszahlung::create(['beitragsrechnung_id' => $r->id, 'betrag_rappen' => 6000, 'datum' => '2026-02-10', 'herkunft' => 'bank']);
        Beitragszahlung::create(['beitragsrechnung_id' => $r->id, 'betrag_rappen' => 4000, 'datum' => '2026-02-10', 'herkunft' => 'guthaben']);
        Beitragszahlung::create(['beitragsrechnung_id' => $r->id, 'betrag_rappen' => 3000, 'datum' => '2026-02-11', 'herkunft' => 'bank', 'storniert_am' => '2026-03-01']);
        $normal = Beitragsrechnung::factory()->create(['kontakt_id' => $k->id, 'mitgliedschaft_id' => $m->id, 'jahr' => 2025, 'betrag_rappen' => 5000, 'zaehlt_als_spende' => false]);
        Beitragszahlung::create(['beitragsrechnung_id' => $normal->id, 'betrag_rappen' => 5000, 'datum' => '2026-01-05', 'herkunft' => 'bank']);

        $z = app(Bescheinigungslauf::class)->zuwendungen(2026)->get($k->id);

        // A prepayment is no donation when it arrives, so the part paid from credit counts when settled.
        $this->assertSame(10000, $z['betrag_rappen']);
        $this->assertSame('Gönnerbeitrag', $z['positionen'][0]['art']);
    }

    public function test_issuing_numbers_receipts_respects_the_minimum_and_does_not_issue_twice(): void
    {
        $this->user->organisation->update(['bescheinigung_minimum_rappen' => 5000]);
        $gross = Kontakt::factory()->create(['nachname' => 'Aebi']);
        $klein = Kontakt::factory()->create(['nachname' => 'Zaugg']);
        $this->spende($gross, 12000, '2026-04-01');
        $this->spende($klein, 2000, '2026-04-01');

        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026])->assertSessionHas('status');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);

        $this->assertSame(1, Bescheinigung::count());
        $b = Bescheinigung::first();
        $this->assertSame([$gross->id, '2026-0001', 12000, 1], [$b->kontakt_id, $b->nummer, $b->betrag_rappen, $b->version]);
    }

    public function test_change_after_issuing_shows_up_and_correction_creates_new_version_with_same_number(): void
    {
        $k = Kontakt::factory()->create();
        $this->spende($k, 5000, '2026-04-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);
        $this->spende($k, 3000, '2026-12-30');

        $this->get('/bescheinigungen?jahr=2026')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('bescheinigungen/index')->where('zahlen.geaendert', 1)->where('zeilen.0.status', 'geaendert'));

        $this->post('/bescheinigungen/korrigieren', ['jahr' => 2026]);

        $alt = Bescheinigung::where('version', 1)->first();
        $neu = Bescheinigung::gueltig()->first();
        $this->assertSame($neu->id, $alt->ersetzt_durch_id);
        $this->assertSame([2, $alt->nummer, 8000], [$neu->version, $neu->nummer, $neu->betrag_rappen]);
        // An issued receipt keeps what it certified.
        $this->assertSame(5000, $alt->fresh()->betrag_rappen);
    }

    public function test_reversed_donation_after_issuing_is_flagged_not_silently_reissued(): void
    {
        $k = Kontakt::factory()->create();
        $s = $this->spende($k, 5000, '2026-04-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);
        $s->update(['storniert_am' => '2027-01-05']);

        $this->get('/bescheinigungen?jahr=2026')->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.ohne_zuwendung', 1));
        $this->post('/bescheinigungen/korrigieren', ['jahr' => 2026]);
        $this->assertSame(1, Bescheinigung::count());
    }

    public function test_a_receipt_without_valid_donations_is_revoked_and_neither_sent_nor_printed(): void
    {
        $k = Kontakt::factory()->create();
        $s = $this->spende($k, 5000, '2026-04-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);
        $s->update(['storniert_am' => '2027-01-05']);

        $this->post('/bescheinigungen/widerrufen', ['jahr' => 2026])->assertSessionHas('status');

        $this->assertNotNull(Bescheinigung::sole()->widerrufen_am);
        $this->assertSame(0, Bescheinigung::gueltig()->count());
        $this->get('/bescheinigungen?jahr=2026')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('zahlen.widerrufen', 1)->where('zahlen.ohne_zuwendung', 0)->where('zahlen.gueltig', 0)->where('zeilen.0.status', 'widerrufen'));
        $this->post('/bescheinigungen/versenden', ['jahr' => 2026]);
        $this->assertSame(0, Sendung::count());

        // A new donation later gets a new version under the same number instead of a clash.
        $this->spende($k, 3000, '2026-06-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);
        $neu = Bescheinigung::gueltig()->sole();
        $this->assertSame([2, 3000], [$neu->version, $neu->betrag_rappen]);
        $this->assertSame($neu->id, Bescheinigung::where('version', 1)->value('ersetzt_durch_id'));
    }

    public function test_a_placeholder_as_last_paragraph_still_shows_its_block_and_old_signature_placeholders_disappear(): void
    {
        Vorlage::create(['art' => 'spendenbescheinigung', 'sprache' => 'de', 'betreff' => 'Bescheinigung {jahr}', 'text' => "Hallo\n\n{unterschrift}\n\n{zuwendungen}"]);
        $k = Kontakt::factory()->create();
        $this->spende($k, 5000, '2026-04-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);

        $brief = app(Bescheinigungslauf::class)->brief(Bescheinigung::sole());
        $seite = [...app(Dokument::class)->mitUnterschriften($brief), 'datum' => '05.01.2027', 'zahlteil_html' => null];
        $html = view('pdf.brief', ['briefe' => [$seite], 'organisation' => $this->user->organisation, 'design' => $this->user->organisation->design()])->render();

        $this->assertSame(['Hallo'], $brief['absaetze']);
        $this->assertStringContainsString('class="zuwendungen"', $html);
        $this->assertStringNotContainsString('{unterschrift}', $html);
    }

    public function test_unassigned_payments_of_the_year_are_reported_before_issuing(): void
    {
        $import = Kontoimport::create(['dateiname' => 'auszug.xml', 'format' => 'camt.053']);
        Bankbuchung::create(['kontoimport_id' => $import->id, 'bankreferenz' => 'R1', 'richtung' => 'gutschrift', 'betrag_rappen' => 5000, 'valuta' => '2026-12-15', 'status' => 'vorgeschlagen']);
        Bankbuchung::create(['kontoimport_id' => $import->id, 'bankreferenz' => 'R2', 'richtung' => 'gutschrift', 'betrag_rappen' => 5000, 'valuta' => '2027-01-03', 'status' => 'vorgeschlagen']);

        $this->get('/bescheinigungen?jahr=2026')->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.offene_pruefungen', 1));
    }

    public function test_pdf_lists_each_donation_and_the_legal_note(): void
    {
        $this->user->organisation->update(['bescheinigung_hinweis' => 'Steuerbefreit gemäss Verfügung vom 1.1.2020.']);
        $k = Kontakt::factory()->create();
        $this->spende($k, 5000, '2026-04-01', ['zweck' => 'Jugendlager']);
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);
        $b = Bescheinigung::first();

        $brief = app(Bescheinigungslauf::class)->brief($b);
        $this->assertStringContainsString('01.04.2026', $brief['zusatz']);
        $this->assertStringContainsString('Jugendlager', $brief['zusatz']);
        $this->assertStringContainsString('Steuerbefreit gemäss Verfügung', $brief['zusatz']);
        $this->assertNotContains('{zuwendungen}', $brief['absaetze']);
        $this->assertIsInt($brief['zusatz_nach']);

        $antwort = $this->get("/bescheinigungen/{$b->id}/pdf")->assertOk();
        $this->assertArchivtauglich($antwort->getContent());
        $this->get('/bescheinigungen/pdf?jahr=2026')->assertOk();
    }

    public function test_sending_queues_each_valid_receipt_once(): void
    {
        $mail = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $post = Kontakt::factory()->create(['email' => null, 'strasse' => 'Weg 1', 'plz' => '3000', 'ort' => 'Bern']);
        $this->spende($mail, 5000, '2026-04-01');
        $this->spende($post, 5000, '2026-04-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);

        $this->post('/bescheinigungen/versenden', ['jahr' => 2026]);
        $this->post('/bescheinigungen/versenden', ['jahr' => 2026]);

        $this->assertSame(2, Sendung::where('art', 'spendenbescheinigung')->count());
        $this->assertSame(['email', 'post'], Sendung::orderBy('kanal')->pluck('kanal')->all());
    }

    public function test_receipts_of_other_organisations_are_not_reachable(): void
    {
        $k = Kontakt::factory()->create();
        $this->spende($k, 5000, '2026-04-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);
        $b = Bescheinigung::first();

        $this->actingAs($this->fremderBenutzer())->get("/bescheinigungen/{$b->id}/pdf")->assertNotFound();
    }

    public function test_read_only_role_cannot_issue(): void
    {
        $leser = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);

        $this->actingAs($leser)->post('/bescheinigungen/erstellen', ['jahr' => 2026])->assertForbidden();
    }

    public function test_queued_receipt_goes_out_as_mail_with_pdf(): void
    {
        Mail::fake();
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $this->spende($k, 5000, '2026-04-01');
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);
        $this->post('/bescheinigungen/versenden', ['jahr' => 2026]);

        $this->post('/versand/senden')->assertSessionHas('status');

        Mail::assertSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('anna@example.org') && str_contains($m->envelope()->subject, 'Spendenbescheinigung 2026'));
        $this->assertSame('gesendet', Sendung::first()->status);
    }

    public function test_minimum_and_legal_note_are_saved_with_the_organisation(): void
    {
        $daten = ['name' => 'Musikverein', 'land' => 'CH', 'iban' => 'CH9300762011623852957'];

        $this->put('/organisation', [...$daten, 'bescheinigung_minimum' => '50.5'])->assertSessionHasNoErrors();
        $this->assertSame(5050, $this->user->organisation->fresh()->bescheinigung_minimum_rappen);

        $this->put('/organisation', [...$daten, 'bescheinigung_minimum' => '', 'bescheinigung_hinweis' => 'Eigener Text.'])->assertSessionHasNoErrors();
        $o = $this->user->organisation->fresh();
        $this->assertSame([0, 'Eigener Text.'], [$o->bescheinigung_minimum_rappen, $o->bescheinigung_hinweis]);

        $this->put('/organisation', [...$daten, 'bescheinigung_minimum' => 'viel'])->assertSessionHasErrors('bescheinigung_minimum');
    }
}
