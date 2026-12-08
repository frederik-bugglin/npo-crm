<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class GrundgeruestTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_page_requires_login_and_registration_is_off(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
    }

    public function test_each_organisation_sees_only_its_own_contacts(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->assertNotSame($a->organisation_id, $b->organisation_id);

        $this->actingAs($a);
        $eigener = Kontakt::factory()->create(['nachname' => 'Eigen']);
        $this->actingAs($b);
        Kontakt::factory()->create(['nachname' => 'Fremd']);

        $this->actingAs($a)->get('/kontakte')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('kontakte.total', 1)
                ->where('kontakte.data.0.id', $eigener->id));
        $this->actingAs($b)->get("/kontakte/{$eigener->id}/edit")->assertNotFound();
    }

    public function test_read_only_role_can_view_but_not_change(): void
    {
        $admin = User::factory()->create();
        $leser = User::factory()->create(['organisation_id' => $admin->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($admin);
        $kontakt = Kontakt::factory()->create();

        $this->actingAs($leser);
        $this->get('/kontakte')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('auth.darf.bearbeiten', false));
        $this->get("/kontakte/{$kontakt->id}/edit")->assertOk();
        $this->get('/kontakte/create')->assertForbidden();
        $this->put("/kontakte/{$kontakt->id}", ['vorname' => 'X', 'nachname' => 'Y', 'land' => 'CH', 'typ' => 'person', 'sprache' => 'de'])->assertForbidden();
        $this->delete("/kontakte/{$kontakt->id}")->assertForbidden();
        $this->get('/protokoll')->assertForbidden();
    }

    public function test_cashier_can_change_contacts_but_not_see_the_audit_log(): void
    {
        $kasse = User::factory()->create(['rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)
            ->post('/kontakte', ['vorname' => 'Anna', 'nachname' => 'Muster', 'land' => 'CH', 'typ' => 'person', 'sprache' => 'de'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/protokoll')->assertForbidden();
    }

    public function test_changes_to_contacts_are_logged_with_old_and_new_values(): void
    {
        $admin = User::factory()->create(['name' => 'Kassierin']);
        $this->actingAs($admin);

        $this->post('/kontakte', ['vorname' => 'Anna', 'nachname' => 'Muster', 'ort' => 'Bern', 'land' => 'CH', 'typ' => 'person', 'sprache' => 'de']);
        $kontakt = Kontakt::where('nachname', 'Muster')->firstOrFail();
        $this->put("/kontakte/{$kontakt->id}", ['vorname' => 'Anna', 'nachname' => 'Muster', 'ort' => 'Thun', 'land' => 'CH', 'typ' => 'person', 'sprache' => 'de']);
        $this->delete("/kontakte/{$kontakt->id}");

        $eintraege = Protokoll::where('objekt_typ', 'Kontakt')->orderBy('id')->get();
        $this->assertSame(['erstellt', 'geändert', 'gelöscht'], $eintraege->pluck('aktion')->all());
        $this->assertSame(['ort' => ['alt' => 'Bern', 'neu' => 'Thun']], $eintraege[1]->aenderungen);
        $this->assertSame($admin->id, $eintraege[1]->user_id);
        $this->assertSame('Anna Muster', $eintraege[1]->bezeichnung);
        $this->assertSame($admin->organisation_id, $eintraege[1]->organisation_id);

        $this->get('/protokoll')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('protokoll/index')
            // Three contact entries plus the creation of the organisation itself.
            ->where('eintraege.total', 4)
            ->where('eintraege.data.0.aktion', 'gelöscht')
            ->where('eintraege.data.0.benutzer', 'Kassierin'));
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        $this->seed();
        $this->seed();
        $this->assertSame(1, Organisation::count());
        $this->assertSame(3, User::count());
        $this->assertSame(121, Kontakt::withoutGlobalScopes()->count());
    }

    public function test_forwarded_https_is_honoured_only_for_trusted_proxies(): void
    {
        $kopf = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'crm.example.org', 'X-Forwarded-Port' => '443'];

        $this->get('/dashboard', $kopf)->assertRedirect('http://localhost/login');

        config(['app.trusted_proxies' => '*']);
        $this->get('/dashboard', $kopf)->assertRedirect('https://crm.example.org/login');
    }
}
