<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BenutzerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function neu(string $rolle = 'kasse'): array
    {
        $this->post('/benutzer', ['name' => 'Kim Kasse', 'email' => 'kim@example.org', 'rolle' => $rolle])->assertSessionHasNoErrors();

        return [User::where('email', 'kim@example.org')->sole(), session('einladung')];
    }

    public function test_an_invited_person_sets_a_password_once_and_gets_in(): void
    {
        [$kim, $link] = $this->neu();
        $this->assertSame(Rolle::Kasse, $kim->rolle);
        $this->assertSame($this->admin->organisation_id, $kim->organisation_id);
        $this->get('/benutzer')->assertInertia(fn (AssertableInertia $p) => $p->where('benutzer.1.stand', 'eingeladen')->where('link', $link));

        auth()->logout();
        $this->get($link)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('auth/einladung')->where('rolle', 'Kasse'));
        $this->post($link, ['password' => 'ein-langes-passwort', 'password_confirmation' => 'ein-langes-passwort'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($kim);
        $this->assertNotNull($kim->fresh()->einladung_angenommen_am);

        auth()->logout();
        $this->get($link)->assertForbidden();
    }

    public function test_the_administration_changes_roles_but_never_its_own(): void
    {
        [$kim] = $this->neu();
        $this->put("/benutzer/{$kim->id}", ['rolle' => 'lesen'])->assertSessionHasNoErrors();
        $this->assertSame(Rolle::Lesen, $kim->fresh()->rolle);
        $this->put("/benutzer/{$kim->id}", ['rolle' => 'revision'])->assertSessionHasErrors('rolle');
        $this->put("/benutzer/{$this->admin->id}", ['rolle' => 'lesen'])->assertForbidden();
        $this->post("/benutzer/{$this->admin->id}/sperren")->assertForbidden();
    }

    public function test_another_administration_can_be_demoted_and_locked_so_one_always_remains(): void
    {
        $zweite = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Administration]);
        $this->put("/benutzer/{$zweite->id}", ['rolle' => 'kasse'])->assertSessionHasNoErrors();
        $this->put("/benutzer/{$zweite->id}", ['rolle' => 'administration'])->assertSessionHasNoErrors();
        $this->post("/benutzer/{$zweite->id}/sperren")->assertSessionHasNoErrors();
        $this->assertNotNull($zweite->fresh()->gesperrt_am);
        // Acting on oneself is refused, so the acting administration always stays.
        $this->post("/benutzer/{$this->admin->id}/sperren")->assertForbidden();
        $this->assertSame(Rolle::Administration, $this->admin->fresh()->rolle);
    }

    public function test_links_are_only_for_invited_people_and_a_lock_or_new_link_revokes_older_ones(): void
    {
        [$kim, $alt] = $this->neu();
        $this->post("/benutzer/{$kim->id}/link")->assertSessionHasNoErrors();
        $neu = session('einladung');
        $this->post("/benutzer/{$kim->id}/sperren");
        $this->post("/benutzer/{$kim->id}/entsperren");

        auth()->logout();
        $this->get($alt)->assertForbidden();
        $this->get($neu)->assertForbidden();

        $aktiv = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse, 'einladung_angenommen_am' => now()]);
        $this->actingAs($this->admin)->post("/benutzer/{$aktiv->id}/link")->assertStatus(422);
    }

    public function test_a_locked_person_is_signed_out_and_cannot_log_in(): void
    {
        $kim = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse, 'password' => 'ein-langes-passwort']);
        $this->post("/benutzer/{$kim->id}/sperren")->assertSessionHasNoErrors();

        $this->actingAs($kim->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post('/login', ['email' => $kim->email, 'password' => 'ein-langes-passwort'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_only_the_administration_of_the_same_organisation_manages_access(): void
    {
        $kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)->get('/benutzer')->assertForbidden();
        $this->actingAs($kasse)->post('/benutzer', ['name' => 'X', 'email' => 'x@example.org', 'rolle' => 'administration'])->assertForbidden();

        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        $this->actingAs($this->admin)->post("/benutzer/{$fremd->id}/sperren")->assertNotFound();
        $this->assertNull($fremd->fresh()->gesperrt_am);
    }
}
