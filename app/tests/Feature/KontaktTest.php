<?php

namespace Tests\Feature;

use App\Models\Kontakt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class KontaktTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        Kontakt::factory()->count(30)->create();
    }

    public function test_list_filters_sorts_and_paginates(): void
    {
        Kontakt::factory()->create(['nachname' => 'Aaberg', 'land' => 'AT', 'mitgliedschaft' => 'aktiv']);

        $this->get('/kontakte?land=AT&mitgliedschaft=aktiv&sort=nachname&dir=asc&pro_seite=10')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('kontakte/index')
                ->where('kontakte.data.0.nachname', 'Aaberg')
                ->where('filter.pro_seite', 10));
    }

    public function test_form_shows_german_validation_errors(): void
    {
        $this->from('/kontakte/create')
            ->post('/kontakte', ['vorname' => '', 'nachname' => 'Muster', 'plz' => '12', 'land' => 'CH', 'mitgliedschaft' => 'keine'])
            ->assertSessionHasErrors([
                'vorname' => 'Vorname ist ein Pflichtfeld.',
                'plz' => 'Die PLZ besteht aus 4 (CH, AT) oder 5 Ziffern (DE).',
            ]);
    }

    public function test_create_update_and_delete(): void
    {
        $this->post('/kontakte', ['vorname' => 'Anna', 'nachname' => 'Muster', 'plz' => '8000', 'land' => 'CH', 'mitgliedschaft' => 'aktiv'])
            ->assertRedirect('/kontakte');
        $kontakt = Kontakt::where('nachname', 'Muster')->firstOrFail();

        $this->put("/kontakte/{$kontakt->id}", ['vorname' => 'Anna', 'nachname' => 'Beispiel', 'land' => 'DE', 'mitgliedschaft' => 'passiv'])
            ->assertRedirect('/kontakte');
        $this->assertSame('Beispiel', $kontakt->fresh()->nachname);

        $this->delete("/kontakte/{$kontakt->id}")->assertRedirect('/kontakte');
        $this->assertNull($kontakt->fresh());
    }
}
