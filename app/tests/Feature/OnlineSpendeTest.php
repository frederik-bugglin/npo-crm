<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Bankbuchung;
use App\Models\Kontakt;
use App\Models\OnlineSpende;
use App\Models\Spende;
use App\Models\User;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

class OnlineSpendeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function importiere(string $csv, string $anbieter = 'raisenow')
    {
        return $this->post('/online-spenden/import', ['anbieter' => $anbieter, 'datei' => UploadedFile::fake()->createWithContent('export.csv', $csv)]);
    }

    private const KOPF = "Transaction ID;Created;Amount;Fee;Currency;Status;Payout;Payment method;First name;Last name;Email;Street;Zip code;City;Country;Campaign\n";

    public function test_a_known_email_books_the_donation_and_a_second_import_skips_it(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $csv = self::KOPF."T-1;2026-03-15 10:22:00;50.00;1.65;CHF;succeeded;P-7;TWINT;Anna;Muster;Anna@Example.org;Gasse 1;8000;Zürich;CH;Ferienlager\n";

        $this->importiere($csv)->assertSessionHas('status');
        $this->importiere($csv);

        $o = OnlineSpende::sole();
        $s = Spende::sole();
        $this->assertSame(['automatisch', $k->id, 165], [$o->status, $o->kontakt_id, $o->gebuehr_rappen]);
        $this->assertSame([$k->id, 5000, '2026-03-15', 'online', 'anbieter', 'T-1', 'Ferienlager', $o->id], [$s->kontakt_id, $s->betrag_rappen, $s->datum->format('Y-m-d'), $s->zahlungsart, $s->herkunft, $s->transaktions_id, $s->zweck, $s->online_spende_id]);
        $this->assertSame('RaiseNow TWINT', $s->vermerk);
        $this->assertSame(5000, app(Bescheinigungslauf::class)->zuwendungen(2026)->get($k->id)['betrag_rappen']);
    }

    public function test_unknown_donors_wait_in_the_review_list_and_can_become_contacts_in_one_go(): void
    {
        $csv = self::KOPF
            ."T-1;15.03.2026;20;0.60;CHF;paid;;Kreditkarte;Lea;Brunner;lea@example.org;Seeweg 4;6000;Luzern;CH;\n"
            ."T-2;16.03.2026;30;0.90;CHF;paid;;TWINT;Lea;Brunner;lea@example.org;Seeweg 4;6000;Luzern;CH;\n"
            ."T-3;16.03.2026;10;0.30;CHF;failed;;TWINT;Max;Moser;max@example.org;;;;;\n";

        $this->importiere($csv)->assertSessionHas('status', fn ($s) => str_contains($s, '2 neue Spenden') && str_contains($s, '1 übersprungen'));
        $this->get('/online-spenden')->assertInertia(fn (AssertableInertia $p) => $p->component('online/index')->where('anzahlPruefen', 2)->where('anzahlNeu', 2));

        $this->post('/online-spenden/neue-anlegen')->assertRedirect('/online-spenden');

        $k = Kontakt::sole();
        $this->assertSame(['Lea', 'Brunner', 'lea@example.org', 'Seeweg 4', '6000', 'Luzern'], [$k->vorname, $k->nachname, $k->email, $k->strasse, $k->plz, $k->ort]);
        $this->assertSame(5000, (int) Spende::where('kontakt_id', $k->id)->sum('betrag_rappen'));
        $this->assertSame(0, OnlineSpende::pruefliste()->count());
    }

    public function test_a_proposal_by_name_is_confirmed_by_a_person_and_decided_entries_cannot_be_decided_again(): void
    {
        $k = Kontakt::factory()->create(['vorname' => 'Urs', 'nachname' => 'Keller', 'plz' => '3000', 'email' => null]);
        $this->importiere(self::KOPF."T-1;2026-03-15;80;;CHF;;;;Urs;Keller;urs.neu@example.org;;3000;Bern;CH;\n");
        $o = OnlineSpende::sole();
        $this->assertSame(['vorgeschlagen', $k->id], [$o->status, $o->kontakt_id]);
        $this->assertSame(0, Spende::count());

        $this->post("/online-spenden/{$o->id}/bestaetigen", ['kontakt_id' => $k->id])->assertRedirect('/online-spenden');
        $this->post("/online-spenden/{$o->id}/bestaetigen", ['kontakt_id' => $k->id])->assertSessionHas('fehler');
        $this->post("/online-spenden/{$o->id}/ignorieren")->assertSessionHas('fehler');

        $this->assertSame(1, Spende::count());
        $this->assertSame('bestaetigt', $o->fresh()->status);
    }

    public function test_a_refund_in_a_later_export_cancels_the_donation(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $this->importiere(self::KOPF."T-1;2026-03-15;50;;CHF;succeeded;;;Anna;Muster;anna@example.org;;;;;\n");
        $this->importiere(self::KOPF."T-1;2026-03-15;50;;CHF;refunded;;;Anna;Muster;anna@example.org;;;;;\n")->assertSessionHas('status', fn ($s) => str_contains($s, '1 als erstattet'));

        $this->assertSame('erstattet', OnlineSpende::sole()->status);
        $this->assertNotNull(Spende::sole()->storniert_am);
        $this->assertFalse(app(Bescheinigungslauf::class)->zuwendungen(2026)->has($k->id));
    }

    public function test_the_collective_credit_is_matched_to_its_payout_and_shows_the_fees(): void
    {
        Kontakt::factory()->create(['email' => 'a@example.org']);
        Kontakt::factory()->create(['email' => 'b@example.org']);
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            ['betrag' => '146.10', 'name' => 'RaiseNow AG', 'ref' => 'S1', 'valuta' => '2026-03-20'],
        ]))]);
        $this->assertSame('vorgeschlagen', Bankbuchung::sole()->status);

        $this->importiere(self::KOPF
            ."T-1;2026-03-15;100;2.90;CHF;succeeded;P-1;TWINT;A;A;a@example.org;;;;;\n"
            ."T-2;2026-03-16;50;1.00;CHF;succeeded;P-1;TWINT;B;B;b@example.org;;;;;\n");

        $b = Bankbuchung::sole();
        $this->assertSame('automatisch', $b->status);
        $this->assertStringContainsString('2 Online-Spenden über CHF 150.00, Gebühren CHF 3.90', $b->hinweis);
        $this->assertSame(2, OnlineSpende::where('bankbuchung_id', $b->id)->count());
        // The credit itself books nothing: the donations are counted once, from the provider's data.
        $this->assertSame(15000, (int) Spende::sum('betrag_rappen'));
    }

    public function test_a_payout_without_fees_is_matched_by_hand_from_the_bank_review_list(): void
    {
        Kontakt::factory()->create(['email' => 'a@example.org']);
        $this->importiere("Id;Datum;Betrag;Status;E-Mail;Vorname;Nachname\nX-1;2026-03-15;100;bezahlt;a@example.org;A;A\n", 'payrexx');
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            ['betrag' => '97.10', 'name' => 'Payrexx AG', 'ref' => 'S1', 'valuta' => '2026-03-20'],
        ]))]);
        $b = Bankbuchung::sole();
        $this->assertSame('vorgeschlagen', $b->status);

        $this->get("/zahlungen/{$b->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('auszahlungen', 1)->where('auszahlungen.0.brutto', '100.00'));
        $gruppe = OnlineSpende::sole()->gruppe();
        $this->post("/zahlungen/{$b->id}/sammelgutschrift", ['gruppe' => $gruppe])->assertRedirect();

        $this->assertSame('bestaetigt', $b->fresh()->status);
        $this->assertStringContainsString('Gebühren CHF 2.90', $b->fresh()->hinweis);
        $this->post("/zahlungen/{$b->id}/sammelgutschrift", ['gruppe' => $gruppe])->assertSessionHas('fehler');
    }

    public function test_missing_columns_are_named_and_foreign_currency_is_not_booked_as_francs(): void
    {
        $this->importiere("Name;Betrag\nMeier;20\n")->assertSessionHasErrors('datei');
        $meldung = session('errors')->first('datei');
        $this->assertStringContainsString('Transaktions-ID', $meldung);
        $this->assertStringContainsString('Datum', $meldung);

        $k = Kontakt::factory()->create(['email' => 'eu@example.org']);
        $this->importiere(self::KOPF."E-1;2026-03-15;40;;EUR;paid;;;E;U;eu@example.org;;;;;\n");
        $o = OnlineSpende::sole();
        $this->assertSame('vorgeschlagen', $o->status);
        $this->post("/online-spenden/{$o->id}/bestaetigen", ['kontakt_id' => $k->id])->assertSessionHas('fehler');
        $this->assertSame(0, Spende::count());
    }

    public function test_other_organisations_and_read_only_users_have_no_access(): void
    {
        $this->importiere(self::KOPF."T-1;2026-03-15;50;;CHF;;;;Anna;Muster;x@example.org;;;;;\n");
        $o = OnlineSpende::sole();

        $this->actingAs($this->fremderBenutzer())->get("/online-spenden/{$o->id}")->assertNotFound();
        $this->actingAs(User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]))->get('/online-spenden')->assertForbidden();
    }
}
