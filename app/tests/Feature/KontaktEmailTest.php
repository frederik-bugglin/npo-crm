<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Kontakt;
use App\Models\KontaktEmail;
use App\Models\Protokoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class KontaktEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_further_addresses_are_added_listed_found_and_removed(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);

        $this->post("/kontakte/{$k->id}/emails", ['email' => ' Anna.Muster@Firma.CH ', 'art' => 'geschaeftlich'])->assertSessionHasNoErrors();
        $e = KontaktEmail::sole();
        $this->assertSame(['anna.muster@firma.ch', 'geschaeftlich', $k->id], [$e->email, $e->art, $e->kontakt_id]);
        $this->assertTrue(Protokoll::where('objekt_typ', 'KontaktEmail')->where('aktion', 'erstellt')->exists());

        $this->get("/kontakte/{$k->id}/edit")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('emails.0.email', 'anna.muster@firma.ch')->where('emails.0.art', 'Geschäftlich'));
        $this->get('/kontakte?q=firma.ch')->assertInertia(fn (AssertableInertia $p) => $p->where('kontakte.total', 1));

        $this->delete("/kontakt-emails/{$e->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, KontaktEmail::count());
    }

    public function test_the_main_address_and_duplicates_are_refused(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $this->post("/kontakte/{$k->id}/emails", ['email' => 'ANNA@example.org', 'art' => 'privat'])->assertSessionHasErrors('email');
        $this->post("/kontakte/{$k->id}/emails", ['email' => 'kein-mail', 'art' => 'privat'])->assertSessionHasErrors('email');
        $this->post("/kontakte/{$k->id}/emails", ['email' => 'a@b.ch', 'art' => 'privat'])->assertSessionHasNoErrors();
        $this->post("/kontakte/{$k->id}/emails", ['email' => 'a@b.ch', 'art' => 'andere'])->assertSessionHasErrors('email');
        $this->assertSame(1, KontaktEmail::count());
    }

    public function test_a_further_address_that_becomes_the_main_one_is_not_listed_twice(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $this->post("/kontakte/{$k->id}/emails", ['email' => 'neu@example.org', 'art' => 'privat']);

        $this->put("/kontakte/{$k->id}", ['typ' => 'person', 'vorname' => $k->vorname, 'nachname' => $k->nachname, 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH', 'sprache' => 'de', 'email' => 'neu@example.org'])
            ->assertSessionHasNoErrors();

        $this->assertSame('neu@example.org', $k->fresh()->email);
        $this->assertSame(0, KontaktEmail::count());
    }

    public function test_merging_keeps_every_address_once(): void
    {
        $a = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $b = Kontakt::factory()->create(['email' => 'anna.alt@example.org']);
        $this->post("/kontakte/{$a->id}/emails", ['email' => 'gemeinsam@example.org', 'art' => 'privat']);
        $this->post("/kontakte/{$b->id}/emails", ['email' => 'gemeinsam@example.org', 'art' => 'privat']);
        $this->post("/kontakte/{$b->id}/emails", ['email' => 'anna@example.org', 'art' => 'privat']);
        $this->post("/kontakte/{$b->id}/emails", ['email' => 'buero@example.org', 'art' => 'geschaeftlich']);

        $this->post("/kontakte/{$a->id}/zusammenfuehren/{$b->id}", ['wahl' => ['email' => 'bleibt']])->assertSessionHasNoErrors();

        $this->assertSame('anna@example.org', $a->fresh()->email);
        $this->assertEqualsCanonicalizing(['gemeinsam@example.org', 'buero@example.org', 'anna.alt@example.org'], $a->emails()->pluck('email')->all());
    }

    public function test_information_and_anonymising_cover_further_addresses(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $this->post("/kontakte/{$k->id}/emails", ['email' => 'anna.muster@firma.ch', 'art' => 'geschaeftlich']);

        $this->assertStringContainsString('anna.muster@firma.ch', $this->get("/kontakte/{$k->id}/auskunft.csv")->assertOk()->getContent());

        $this->post("/kontakte/{$k->id}/anonymisieren")->assertRedirect();
        $this->assertSame(0, KontaktEmail::count());
        $this->assertNull(Protokoll::where('objekt_typ', 'KontaktEmail')->whereNotNull('aenderungen')->first());
    }

    public function test_reading_role_cannot_change_addresses(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $leser = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser)->post("/kontakte/{$k->id}/emails", ['email' => 'x@y.ch', 'art' => 'privat'])->assertForbidden();
        $this->assertSame(0, KontaktEmail::count());
    }
}
