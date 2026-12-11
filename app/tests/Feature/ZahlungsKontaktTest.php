<?php

namespace Tests\Feature;

use App\Models\Bankbuchung;
use App\Models\Kontakt;
use App\Models\Mitgliedschaftstyp;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Beitraege\Beitragslauf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

/** Proposals for payments that no contact could be matched to for certain. */
class ZahlungsKontaktTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function person(string $vorname, string $nachname, array $mehr = []): Kontakt
    {
        return Kontakt::factory()->create(['typ' => 'person', 'vorname' => $vorname, 'nachname' => $nachname, 'firma' => null, 'strasse' => 'Anderswo 9', 'plz' => '9999', 'ort' => 'Nirgends', 'land' => 'CH', ...$mehr]);
    }

    private function zahlung(array $mehr): Bankbuchung
    {
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([['betrag' => '50.00', 'ref' => 'R1', ...$mehr]]))])->assertSessionHasNoErrors();

        return Bankbuchung::where('bankreferenz', 'R1')->sole();
    }

    /** @return array<string, list<string>> names with their reasons, in the order shown */
    private function passende(Bankbuchung $b): array
    {
        return collect($this->get("/zahlungen/{$b->id}")->assertOk()->inertiaProps('passende'))->mapWithKeys(fn ($k) => [$k['name'] => $k['gruende']])->all();
    }

    public function test_several_people_of_one_name_are_proposed_best_first_and_none_is_chosen(): void
    {
        $this->person('Beat', 'Müller');
        $this->person('Anna', 'Müller');
        $this->person('Anna', 'Müller-Frei', ['strasse' => 'Seestr. 4', 'plz' => '6000', 'ort' => 'Luzern']);
        $this->person('Anna', 'Keller');

        $b = $this->zahlung(['name' => 'ANNA MUELLER', 'adresse' => ['Seestrasse 4', '6000', 'Luzern']]);

        $this->assertNull($b->kontakt_id);
        $this->assertSame('Kein eindeutiger Kontakt.', $b->hinweis);
        $this->assertSame([
            'Anna Müller-Frei' => ['gleicher Name', 'gleiche Adresse'],
            'Anna Müller' => ['gleicher Name'],
            'Beat Müller' => ['gleicher Nachname'],
        ], $this->passende($b));
        $this->assertSame(0, $b->spenden()->count());
    }

    public function test_spelling_address_and_message_lead_to_proposals_but_chance_does_not(): void
    {
        $this->person('Lena', 'Meyer');
        $this->person('Max', 'Maier');
        $this->person('Urs', 'Odermatt', ['strasse' => 'Gasse 1', 'plz' => '8000']);
        $this->person('Mia', 'Sutter');
        $this->person('Lena', 'Brunner');
        $this->person('Eva', 'Fremd', ['plz' => '8000']);

        $b = $this->zahlung(['name' => 'Lena Meier', 'adresse' => ['Gasse 1', '8000', 'Zürich'], 'mitteilung' => 'Beitrag Mia Sutter']);

        $this->assertEqualsCanonicalizing([
            'Lena Meyer' => ['ähnlicher Name'],
            'Urs Odermatt' => ['gleiche Adresse'],
            'Mia Sutter' => ['Name in der Mitteilung'],
        ], $this->passende($b));
    }

    public function test_organisations_match_by_words_and_anonymised_contacts_never(): void
    {
        Kontakt::factory()->create(['typ' => 'organisation', 'vorname' => null, 'nachname' => null, 'firma' => 'Stiftung Seeblick Luzern']);
        Kontakt::factory()->create(['typ' => 'organisation', 'vorname' => null, 'nachname' => null, 'firma' => 'Stiftung Bergluft']);
        $this->person('Seeblick', 'Stiftung')->forceFill(['anonymisiert_am' => now()])->save();

        $this->assertSame(['Stiftung Seeblick Luzern'], array_keys($this->passende($this->zahlung(['name' => 'Stiftung Seeblick AG']))));
    }

    public function test_an_open_fee_of_the_same_amount_comes_first_and_goes_before_a_donation(): void
    {
        $typ = Mitgliedschaftstyp::create(['name' => 'Aktiv', 'beitrag_rappen' => 5000]);
        $this->person('Anna', 'Huber');
        $zahlt = $this->person('Zoe', 'Huber');
        $zahlt->mitgliedschaften()->create(['mitgliedschaftstyp_id' => $typ->id, 'beginn' => '2020-01-01']);
        app(Beitragslauf::class)->erstelle(2026, now(), now(), now()->addDays(30));

        $this->assertSame(['Zoe Huber' => ['gleicher Nachname', 'offener Beitrag in gleicher Höhe'], 'Anna Huber' => ['gleicher Nachname']], $this->passende($this->zahlung(['name' => 'Huber Familie'])));

        // Matched by its full name, the same person gets the fee proposed, not a donation.
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('b.xml', Camt::auszug([['betrag' => '70.00', 'ref' => 'R2', 'name' => 'Zoe Huber']]))]);
        $b = Bankbuchung::where('bankreferenz', 'R2')->sole();
        $this->assertSame([$zahlt->id, 5000, 2000], [$b->kontakt_id, $b->vorschlag['beitrag'], $b->vorschlag['spende']]);
    }

    public function test_the_new_contact_is_checked_before_it_is_created(): void
    {
        $b = $this->zahlung(['name' => 'Lea Brunner', 'adresse' => ['Seeweg 4', '6000', 'Luzern']]);
        $angaben = $this->get("/zahlungen/{$b->id}")->inertiaProps('neuerKontakt');
        $this->assertSame(['person', 'Lea', 'Brunner', '6000'], [$angaben['typ'], $angaben['vorname'], $angaben['nachname'], $angaben['plz']]);

        $this->post("/zahlungen/{$b->id}/kontakt", [...$angaben, 'nachname' => '', 'plz' => '60'])->assertSessionHasErrors(['nachname', 'plz']);
        $this->post("/zahlungen/{$b->id}/kontakt", [...$angaben, 'typ' => 'organisation', 'firma' => ''])->assertSessionHasErrors('firma');
        $this->assertSame(0, Kontakt::count());

        $this->post("/zahlungen/{$b->id}/kontakt", [...$angaben, 'typ' => 'organisation', 'firma' => 'Brunner Holzbau'])->assertSessionHasNoErrors();
        $kontakt = Kontakt::sole();
        $this->assertSame(['Brunner Holzbau', null, $kontakt->id], [$kontakt->firma, $kontakt->nachname, $b->fresh()->kontakt_id]);
        $this->assertSame('vorgeschlagen', $b->fresh()->status);
    }

    public function test_a_payment_without_a_name_can_still_get_a_new_contact(): void
    {
        $b = $this->zahlung([]);
        $b->update(['gegenpartei_name' => null]);

        $this->get("/zahlungen/{$b->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('neuerKontakt.typ', 'person')->where('neuerKontakt.nachname', '')->where('neuerKontakt.land', 'CH'));
    }

    public function test_a_settled_payment_gets_no_contact_and_other_organisations_stay_out(): void
    {
        $b = $this->zahlung(['name' => 'Lea Brunner']);
        $angaben = $this->get("/zahlungen/{$b->id}")->inertiaProps('neuerKontakt');
        $this->post("/zahlungen/{$b->id}/ignorieren");

        $this->post("/zahlungen/{$b->id}/kontakt", $angaben)->assertSessionHas('fehler');
        $this->get("/zahlungen/{$b->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('passende', [])->where('neuerKontakt', null));
        $this->assertSame(0, Kontakt::count());

        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd)->post("/zahlungen/{$b->id}/kontakt", $angaben)->assertNotFound();
    }
}
