<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RevisionszugangTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01');
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    /** Creates an access as administrator and returns the auditor and the invitation link. */
    private function zugang(string $bis = '2027-03-31'): array
    {
        $this->actingAs($this->admin)->post('/revisionszugang', ['name' => 'Rita Revisorin', 'email' => 'rita@example.com', 'gueltig_bis' => $bis])
            ->assertSessionHasNoErrors();
        $link = session('einladung');
        auth()->logout();

        return [User::where('email', 'rita@example.com')->firstOrFail(), $link];
    }

    public function test_administration_creates_an_access_and_the_auditor_sets_a_password_once(): void
    {
        [$rita, $link] = $this->zugang();

        $this->assertSame(Rolle::Revision, $rita->rolle);
        $this->assertSame($this->admin->organisation_id, $rita->organisation_id);
        $this->assertSame('2027-03-31', $rita->gueltig_bis->toDateString());
        $this->assertTrue(Protokoll::where('objekt_typ', 'User')->where('objekt_id', $rita->id)->exists());

        $this->get($link)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('auth/revision-einladung')->where('gueltigBis', '31.03.2027'));
        $this->post($link, ['password' => 'ein-sicheres-Passwort-1', 'password_confirmation' => 'ein-sicheres-Passwort-1'])
            ->assertRedirect('/buchhaltung');
        $this->assertAuthenticatedAs($rita);
        $this->assertTrue(Hash::check('ein-sicheres-Passwort-1', $rita->fresh()->password));
        $this->assertNotNull($rita->fresh()->einladung_angenommen_am);

        // The link works only once.
        auth()->logout();
        $this->get($link)->assertForbidden();
    }

    public function test_a_tampered_or_expired_link_is_refused(): void
    {
        [$rita, $link] = $this->zugang('2027-06-30');

        $this->get(str_replace('marke=', 'marke=x', $link))->assertForbidden();
        $this->travelTo('2027-03-16');
        $this->get($link)->assertForbidden();
    }

    public function test_auditors_read_the_books_and_nothing_else(): void
    {
        [$rita] = $this->zugang();
        $this->actingAs($rita);

        $this->get('/dashboard')->assertRedirect('/buchhaltung');
        $this->get('/buchhaltung')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('auth.revisionBis', '31.03.2027'));
        $this->get('/buchhaltung/journal')->assertOk();
        $this->get('/buchhaltung/berichte')->assertOk();
        $this->get('/buchhaltung/berichte/salden.csv')->assertOk();
        $this->get('/settings/password')->assertOk();

        $this->get('/kontakte')->assertForbidden();
        $this->get('/zahlungen')->assertForbidden();
        $this->get('/protokoll')->assertForbidden();
        $this->get('/settings/profile')->assertForbidden();
        $this->get('/revisionszugang')->assertForbidden();
        $this->get('/buchhaltung/buchen')->assertForbidden();
        $this->post('/buchhaltung/nachfuehren')->assertForbidden();
    }

    public function test_the_access_ends_after_its_last_day_and_when_ended_early(): void
    {
        [$rita] = $this->zugang();

        $this->actingAs($rita)->get('/buchhaltung')->assertOk();
        $this->travelTo('2027-04-01');
        $this->actingAs($rita)->get('/buchhaltung')->assertRedirect('/login');
        $this->assertGuest();

        $this->travelTo('2027-03-10');
        $this->actingAs($this->admin)->post("/revisionszugang/{$rita->id}/beenden")->assertSessionHasNoErrors();
        $this->assertSame('2027-03-09', $rita->fresh()->gueltig_bis->toDateString());
        $this->actingAs($rita->fresh())->get('/buchhaltung')->assertRedirect('/login');
    }

    public function test_only_administration_manages_accesses_of_its_own_organisation(): void
    {
        [$rita] = $this->zugang();
        $kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)->get('/revisionszugang')->assertForbidden();

        $fremd = User::factory()->create(['organisation_id' => Organisation::factory()->create()->id]);
        $this->actingAs($fremd)->post("/revisionszugang/{$rita->id}/beenden")->assertNotFound();
        $this->assertSame('2027-03-31', $rita->fresh()->gueltig_bis->toDateString());

        $this->actingAs($this->admin)->post('/revisionszugang', ['name' => 'X', 'email' => 'x@example.com', 'gueltig_bis' => '2028-06-01'])
            ->assertSessionHasErrors('gueltig_bis');
    }
}
