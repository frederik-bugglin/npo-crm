<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Bankverbindung;
use App\Models\Bescheinigung;
use App\Models\Beziehung;
use App\Models\Haushalt;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Protokoll;
use App\Models\SelbstpflegeAnfrage;
use App\Models\SelbstpflegeRunde;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\User;
use App\Support\Iban;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class KontaktTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mitgliedschaftstyp $aktiv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->aktiv = Mitgliedschaftstyp::factory()->create(['name' => 'Aktivmitglied', 'beitrag_rappen' => 8000]);
    }

    private function person(array $werte = []): array
    {
        return ['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster', 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH', 'sprache' => 'de', ...$werte];
    }

    public function test_list_shows_people_and_organisations_sorted_by_name_with_current_membership(): void
    {
        $zora = Kontakt::factory()->create(['nachname' => 'Zürcher', 'vorname' => 'Zora', 'strasse' => 'Seeweg 1', 'ort' => 'Thun', 'email' => 'zora@example.org']);
        $stiftung = Kontakt::factory()->organisation()->create(['firma' => 'Bergstiftung']);
        Mitgliedschaft::factory()->create(['kontakt_id' => $zora->id, 'mitgliedschaftstyp_id' => $this->aktiv->id, 'beginn' => '2020-01-01']);
        // A membership that ended does not count.
        Mitgliedschaft::factory()->create(['kontakt_id' => $stiftung->id, 'mitgliedschaftstyp_id' => $this->aktiv->id, 'beginn' => '2010-01-01', 'ende' => '2015-12-31']);

        $this->get('/kontakte?sort=name&dir=asc')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('kontakte/index')
            ->where('kontakte.data.0.name', 'Bergstiftung')
            ->where('kontakte.data.0.mitgliedschaft', null)
            ->where('kontakte.data.1.name', 'Zürcher Zora')
            ->where('kontakte.data.1.mitgliedschaft', 'Aktivmitglied')
            ->where('kontakte.data.1.seit', '2020-01-01'));

        $this->get("/kontakte?mitgliedschaft={$this->aktiv->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('kontakte.total', 1));
        $this->get('/kontakte?mitgliedschaft=keine')->assertInertia(fn (AssertableInertia $page) => $page->where('kontakte.total', 1)->where('kontakte.data.0.name', 'Bergstiftung'));
        $this->get('/kontakte?typ=organisation')->assertInertia(fn (AssertableInertia $page) => $page->where('kontakte.total', 1));
        $this->get('/kontakte?q=berg')->assertInertia(fn (AssertableInertia $page) => $page->where('kontakte.total', 1));
        // The contact number from the contact page finds exactly that contact.
        $berg = Kontakt::where('firma', 'Bergstiftung')->sole();
        $this->get("/kontakte?q={$berg->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('kontakte.total', 1)->where('kontakte.data.0.name', 'Bergstiftung'));
        $this->get("/kontakte/{$berg->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('kontakt.id', $berg->id));
    }

    public function test_list_shows_the_latest_payment(): void
    {
        $k = Kontakt::factory()->create(['nachname' => 'Muster']);
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 30000, 'datum' => '2024-03-01', 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 2000, 'datum' => '2026-02-01', 'zahlungsart' => 'bar', 'herkunft' => 'manuell']);
        Kontakt::factory()->create(['nachname' => 'Ohne']);

        $this->get('/kontakte')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('kontakte.data.0.name', fn ($n) => str_starts_with($n, 'Muster'))
            ->where('kontakte.data.0.letzte_zahlung', ['datum' => '2026-02-01', 'betrag' => '20.00'])
            ->where('kontakte.data.1.letzte_zahlung', null));
    }

    public function test_list_names_the_next_open_step_of_the_club_year(): void
    {
        $this->travelTo('2026-12-10');

        $this->get('/kontakte')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('naechster.titel', 'Selbstpflege-Runde')
            ->where('naechster.faellig', true));
    }

    public function test_validation_depends_on_type_and_country(): void
    {
        $this->post('/kontakte', $this->person(['nachname' => '', 'plz' => '12']))
            ->assertSessionHasErrors(['nachname' => 'Nachname ist ein Pflichtfeld.', 'plz' => 'Die PLZ besteht in diesem Land aus 4 Ziffern.']);
        $this->post('/kontakte', $this->person(['land' => 'DE', 'plz' => '8000']))->assertSessionHasErrors(['plz']);
        $this->post('/kontakte', $this->person(['land' => 'DE', 'plz' => '10115']))->assertSessionHasNoErrors();

        $this->post('/kontakte', ['typ' => 'organisation', 'firma' => '', 'land' => 'CH', 'sprache' => 'de'])
            ->assertSessionHasErrors(['firma' => 'Name der Organisation ist ein Pflichtfeld.']);
        $this->post('/kontakte', ['typ' => 'organisation', 'firma' => 'Stiftung Beispiel', 'anrede' => 'frau', 'land' => 'CH', 'sprache' => 'de'])->assertSessionHasNoErrors();
        $this->assertNull(Kontakt::where('firma', 'Stiftung Beispiel')->value('anrede'));
    }

    public function test_create_opens_the_new_contact_and_a_new_household_is_created_by_name(): void
    {
        $antwort = $this->post('/kontakte', $this->person(['haushalt_neu' => 'Familie Muster']));
        $kontakt = Kontakt::where('nachname', 'Muster')->firstOrFail();
        $antwort->assertRedirect("/kontakte/{$kontakt->id}/edit");
        $this->assertSame('Familie Muster', $kontakt->haushalt->name);

        $partner = Kontakt::factory()->create(['haushalt_id' => $kontakt->haushalt_id, 'vorname' => 'Beat', 'nachname' => 'Muster']);
        $this->get("/kontakte/{$kontakt->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('kontakte/form')
            ->where('haushalt.mitglieder.0.id', $partner->id));
    }

    public function test_household_of_another_organisation_cannot_be_used(): void
    {
        $this->actingAs($this->fremderBenutzer());
        $fremderHaushalt = Haushalt::create(['name' => 'Fremd']);

        $this->actingAs($this->user)->post('/kontakte', $this->person(['haushalt_id' => $fremderHaushalt->id]))->assertSessionHasErrors('haushalt_id');
    }

    public function test_memberships_with_fee_override_and_end_date(): void
    {
        $kontakt = Kontakt::factory()->create();

        $this->post("/kontakte/{$kontakt->id}/mitgliedschaften", ['mitgliedschaftstyp_id' => $this->aktiv->id, 'beitrag' => '', 'beginn' => '2024-01-01'])->assertSessionHasNoErrors();
        $m = $kontakt->mitgliedschaften()->firstOrFail();
        $this->assertSame(8000, $m->beitragRappen());

        $this->put("/mitgliedschaften/{$m->id}", ['mitgliedschaftstyp_id' => $this->aktiv->id, 'beitrag' => "1'250.50", 'beginn' => '2024-01-01', 'ende' => '2023-12-31'])
            ->assertSessionHasErrors('ende');
        $this->put("/mitgliedschaften/{$m->id}", ['mitgliedschaftstyp_id' => $this->aktiv->id, 'beitrag' => "1'250.50", 'beginn' => '2024-01-01', 'ende' => '2025-12-31'])
            ->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame(125050, $m->beitragRappen());
        $this->assertTrue($m->istAktivAm(Carbon::parse('2025-06-01')));
        $this->assertFalse($m->istAktivAm(Carbon::parse('2026-01-01')));
        $this->assertSame(0, Mitgliedschaft::aktivAm(Carbon::parse('2026-01-01'))->count());

        $this->post("/kontakte/{$kontakt->id}/mitgliedschaften", ['mitgliedschaftstyp_id' => $this->aktiv->id, 'beitrag' => 'viel', 'beginn' => '2024-01-01'])
            ->assertSessionHasErrors(['beitrag' => 'Bitte einen Betrag wie 80 oder 80.50 eingeben.']);
    }

    public function test_bank_accounts_are_validated_normalised_and_unique(): void
    {
        $kontakt = Kontakt::factory()->create();
        $anderer = Kontakt::factory()->create(['vorname' => 'Beat', 'nachname' => 'Beispiel']);

        $this->post("/kontakte/{$kontakt->id}/bankverbindungen", ['iban' => 'CH93 0076 2011 6238 5295 8'])->assertSessionHasErrors('iban');
        $this->post("/kontakte/{$kontakt->id}/bankverbindungen", ['iban' => 'ch93 0076 2011 6238 5295 7'])->assertSessionHasNoErrors();
        $this->assertSame('CH9300762011623852957', Bankverbindung::firstOrFail()->iban);

        $this->post("/kontakte/{$anderer->id}/bankverbindungen", ['iban' => 'CH9300762011623852957'])
            ->assertSessionHasErrors(['iban' => 'Diese IBAN gehört bereits zu '.$kontakt->anzeigename().'.']);
    }

    public function test_relationships_show_on_both_contacts(): void
    {
        $firma = Kontakt::factory()->organisation()->create(['firma' => 'Bäckerei Brot']);
        $person = Kontakt::factory()->create(['vorname' => 'Rita', 'nachname' => 'Roth']);

        $this->post("/kontakte/{$firma->id}/beziehungen", ['bezogener_kontakt_id' => $firma->id, 'art' => 'ansprechperson'])->assertSessionHasErrors('bezogener_kontakt_id');
        $this->post("/kontakte/{$firma->id}/beziehungen", ['bezogener_kontakt_id' => $person->id, 'art' => 'ansprechperson'])->assertSessionHasNoErrors();

        $this->get("/kontakte/{$firma->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('beziehungen.0.name', 'Rita Roth')->where('beziehungen.0.richtung', 'von'));
        $this->get("/kontakte/{$person->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('beziehungen.0.name', 'Bäckerei Brot')->where('beziehungen.0.richtung', 'zu'));

        $this->delete('/beziehungen/'.Beziehung::firstOrFail()->id)->assertSessionHasNoErrors();
        $this->assertSame(0, Beziehung::count());
    }

    public function test_search_endpoint_returns_matches_of_own_organisation_only(): void
    {
        Kontakt::factory()->create(['vorname' => 'Rita', 'nachname' => 'Roth']);
        $this->actingAs($this->fremderBenutzer());
        Kontakt::factory()->create(['vorname' => 'Rita', 'nachname' => 'Rothenbühler']);

        $this->actingAs($this->user)->getJson('/kontakte/suche?q=roth')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Roth Rita');
    }

    public function test_duplicates_are_found_and_merged_with_all_related_records(): void
    {
        $a = Kontakt::factory()->create(['vorname' => 'Anna', 'nachname' => 'Muster', 'plz' => '3000', 'email' => 'anna@example.org', 'telefon' => null]);
        $b = Kontakt::factory()->create(['vorname' => 'Anna', 'nachname' => 'Muster', 'plz' => '3000', 'email' => null, 'telefon' => '+41 79 111 22 33']);
        Kontakt::factory()->create(['vorname' => 'Beat', 'nachname' => 'Anders', 'plz' => '4000']);
        Mitgliedschaft::factory()->create(['kontakt_id' => $b->id, 'mitgliedschaftstyp_id' => $this->aktiv->id]);
        Bankverbindung::create(['kontakt_id' => $b->id, 'iban' => 'CH9300762011623852957']);
        Beziehung::create(['kontakt_id' => $a->id, 'bezogener_kontakt_id' => $b->id, 'art' => 'partner']);

        $this->get('/dubletten')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('kontakte/dubletten')
            ->has('paare', 1)
            ->where('paare.0.a.id', $a->id)
            ->where('paare.0.b.id', $b->id));
        $this->get("/kontakte/{$a->id}/zusammenfuehren/{$b->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('dublette.anzahl.Mitgliedschaften', 1));

        $this->post("/kontakte/{$a->id}/zusammenfuehren/{$b->id}", ['wahl' => ['telefon' => 'dublette', 'email' => 'bleibt']])
            ->assertRedirect("/kontakte/{$a->id}/edit");

        $this->assertNull($b->fresh());
        $a->refresh();
        $this->assertSame('+41 79 111 22 33', $a->telefon);
        $this->assertSame('anna@example.org', $a->email);
        $this->assertSame(1, $a->mitgliedschaften()->count());
        $this->assertSame(1, $a->bankverbindungen()->count());
        $this->assertSame(0, Beziehung::count(), 'relationship with itself is removed');
        $this->assertTrue(Protokoll::where('aktion', 'zusammengeführt')->where('objekt_id', $a->id)->exists());
    }

    public function test_membership_types_are_managed_by_administration_only(): void
    {
        $this->post('/mitgliedschaftstypen', ['name' => 'Passivmitglied', 'beitrag' => '40', 'zaehlt_als_spende' => false, 'aktiv' => true])->assertRedirect('/mitgliedschaftstypen');
        $passiv = Mitgliedschaftstyp::where('name', 'Passivmitglied')->firstOrFail();
        $this->assertSame(4000, $passiv->beitrag_rappen);

        Mitgliedschaft::factory()->create(['mitgliedschaftstyp_id' => $this->aktiv->id]);
        $this->delete("/mitgliedschaftstypen/{$this->aktiv->id}")->assertSessionHas('fehler');
        $this->assertNotNull($this->aktiv->fresh());
        $this->delete("/mitgliedschaftstypen/{$passiv->id}")->assertRedirect('/mitgliedschaftstypen');
        $this->assertNull($passiv->fresh());

        $kasse = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)->get('/mitgliedschaftstypen')->assertForbidden();
    }

    public function test_sub_records_of_other_organisations_are_not_reachable(): void
    {
        $this->actingAs($this->fremderBenutzer());
        $fremd = Mitgliedschaft::factory()->create();

        $this->actingAs($this->user)->delete("/mitgliedschaften/{$fremd->id}")->assertNotFound();
        $this->assertNotNull($fremd->fresh());
    }

    public function test_iban_helpers(): void
    {
        $this->assertTrue(Iban::istGueltig('CH93 0076 2011 6238 5295 7'));
        $this->assertTrue(Iban::istGueltig('DE89370400440532013000'));
        $this->assertFalse(Iban::istGueltig('CH93007620116238529'));
        $this->assertTrue(Iban::istQrIban('CH4431999123000889012'));
        $this->assertFalse(Iban::istQrIban('CH9300762011623852957'));
        $this->assertSame('CH93 0076 2011 6238 5295 7', Iban::formatiere('ch9300762011623852957'));
        $this->assertTrue(Iban::istGueltig(Iban::ausBban('CH', '00762011623852957')));
    }

    public function test_address_lines_for_domestic_and_foreign_mail(): void
    {
        $inland = new Kontakt(['typ' => 'person', 'anrede' => 'frau', 'vorname' => 'Anna', 'nachname' => 'Muster', 'strasse' => 'Gasse 1', 'plz' => '3000', 'ort' => 'Bern', 'land' => 'CH']);
        $this->assertSame(['Frau', 'Anna Muster', 'Gasse 1', '3000 Bern'], $inland->adresszeilen());

        $ausland = new Kontakt(['typ' => 'organisation', 'firma' => 'Verein Beispiel', 'strasse' => 'Weg 2', 'plz' => '10115', 'ort' => 'Berlin', 'land' => 'DE']);
        $this->assertSame(['Verein Beispiel', 'Weg 2', 'DE-10115 Berlin', 'Deutschland'], $ausland->adresszeilen());
    }

    public function test_a_contact_with_only_letters_can_be_deleted_and_its_letters_go_with_it(): void
    {
        $k = Kontakt::factory()->create();
        Sendung::create(['kontakt_id' => $k->id, 'art' => 'selbstpflege', 'bezug_typ' => 'kontakt', 'bezug_id' => $k->id, 'kanal' => 'post', 'status' => 'wartend']);

        $this->delete("/kontakte/{$k->id}")->assertRedirect('/kontakte');

        $this->assertNull(Kontakt::find($k->id));
        $this->assertSame(0, Sendung::count());
    }

    public function test_merging_moves_letters_requests_and_receipts_and_supersedes_the_duplicates_receipt_of_the_same_year(): void
    {
        [$a, $b] = Kontakt::factory()->count(2)->create();
        foreach ([$a, $b] as $k) {
            Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 5000, 'datum' => '2025-05-01', 'zahlungsart' => 'bar', 'herkunft' => 'manuell']);
        }
        $ra = Bescheinigung::create(['kontakt_id' => $a->id, 'jahr' => 2025, 'nummer' => '2025-0001', 'version' => 1, 'betrag_rappen' => 5000, 'positionen' => [], 'ausgestellt_am' => now()]);
        $rb = Bescheinigung::create(['kontakt_id' => $b->id, 'jahr' => 2025, 'nummer' => '2025-0002', 'version' => 1, 'betrag_rappen' => 5000, 'positionen' => [], 'ausgestellt_am' => now()]);
        Sendung::create(['kontakt_id' => $b->id, 'art' => 'spendenbescheinigung', 'bezug_typ' => 'bescheinigung', 'bezug_id' => $rb->id, 'kanal' => 'post', 'status' => 'gedruckt']);
        $runde = SelbstpflegeRunde::create(['titel' => 'R', 'frist' => '2026-12-31', 'gueltig_bis' => '2027-01-30']);
        $anfrage = SelbstpflegeAnfrage::create(['runde_id' => $runde->id, 'kontakt_id' => $b->id, 'token' => 't', 'code' => 'c', 'token_hash' => 'h1', 'code_hash' => 'h2', 'status' => 'eingereicht']);

        $this->post("/kontakte/{$a->id}/zusammenfuehren/{$b->id}", ['wahl' => []])->assertRedirect();

        $this->assertNull(Kontakt::find($b->id));
        $this->assertSame($a->id, Sendung::sole()->kontakt_id);
        $this->assertSame($a->id, $anfrage->fresh()->kontakt_id);
        $this->assertSame([$a->id, $ra->id], [$rb->fresh()->kontakt_id, $rb->fresh()->ersetzt_durch_id]);
        $this->assertSame(1, Bescheinigung::gueltig()->where('kontakt_id', $a->id)->count());
    }

    public function test_contact_shows_when_and_by_whom_it_was_created_and_changed_and_the_list_sorts_by_it(): void
    {
        $this->travelTo('2026-03-01 10:00');
        $this->post('/kontakte', $this->person(['nachname' => 'Alt']));
        $this->travelTo('2026-05-01 10:00');
        $this->post('/kontakte', $this->person(['nachname' => 'Neu']));
        $alt = Kontakt::where('nachname', 'Alt')->sole();

        $this->get("/kontakte/{$alt->id}/edit")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('kontakt.erfasst', '01.03.2026')->where('kontakt.erfasstVon', auth()->user()->name)->where('kontakt.geaendert', null));

        $this->travelTo('2026-06-02 14:30');
        $this->put("/kontakte/{$alt->id}", $this->person(['nachname' => 'Alt', 'ort' => 'Bern']))->assertSessionHasNoErrors();
        $this->get("/kontakte/{$alt->id}/edit")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('kontakt.geaendert', '02.06.2026, 14:30')->where('kontakt.geaendertVon', auth()->user()->name));

        $this->get('/kontakte?sort=erfasst&dir=desc')->assertInertia(fn (AssertableInertia $p) => $p->where('kontakte.data.0.name', 'Neu Anna'));
        $this->get('/kontakte?sort=geaendert&dir=desc')->assertInertia(fn (AssertableInertia $p) => $p->where('kontakte.data.0.name', 'Alt Anna'));
    }
}
