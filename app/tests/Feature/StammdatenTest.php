<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Beziehung;
use App\Models\Beziehungsart;
use App\Models\Kategorie;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StammdatenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        // These tests bring their own categories; the standard ones are covered in AdresslistenTest.
        Kategorie::query()->delete();
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function person(array $werte = []): array
    {
        return $werte + ['typ' => 'person', 'nachname' => 'Muster', 'vorname' => 'Anna', 'land' => 'CH', 'sprache' => 'de'];
    }

    public function test_categories_are_assigned_shown_and_filtered(): void
    {
        $this->post('/stammdaten/kategorien', ['name' => 'Vorstand'])->assertSessionHasNoErrors();
        $this->post('/stammdaten/kategorien', ['name' => 'Vorstand'])->assertSessionHasErrors('name');
        $vorstand = Kategorie::sole();

        $this->post('/kontakte', $this->person(['kategorien' => [$vorstand->id]]))->assertSessionHasNoErrors();
        $this->post('/kontakte', $this->person(['nachname' => 'Ohne']))->assertSessionHasNoErrors();
        $anna = Kontakt::where('nachname', 'Muster')->sole();
        $this->assertSame([$vorstand->id], $anna->kategorien->pluck('id')->all());

        $this->get('/kontakte')->assertInertia(fn (AssertableInertia $p) => $p->has('kontakte.data', 2)->where('optionen.kategorien', [(string) $vorstand->id => 'Vorstand']));
        $this->get("/kontakte?kategorie={$vorstand->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('kontakte.data', 1)->where('kontakte.data.0.kategorien', ['Vorstand']));
        $this->get("/kontakte/{$anna->id}/edit")->assertInertia(fn (AssertableInertia $p) => $p->where('kontakt.kategorien', [(string) $vorstand->id]));

        // Saving the form without the category removes it.
        $this->put("/kontakte/{$anna->id}", $this->person(['kategorien' => []]))->assertSessionHasNoErrors();
        $this->assertCount(0, $anna->fresh()->kategorien);
    }

    public function test_deleting_a_category_only_removes_the_label(): void
    {
        $this->post('/stammdaten/kategorien', ['name' => 'Sponsoren']);
        $k = Kategorie::sole();
        $this->post('/kontakte', $this->person(['kategorien' => [$k->id]]));
        $this->put("/stammdaten/kategorien/{$k->id}", ['name' => 'Gönner'])->assertSessionHasNoErrors();
        $this->assertSame('Gönner', $k->fresh()->name);

        $this->delete("/stammdaten/kategorien/{$k->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Kategorie::count());
        $this->assertSame(1, Kontakt::count());
    }

    public function test_merging_contacts_unites_their_categories(): void
    {
        $this->post('/stammdaten/kategorien', ['name' => 'A']);
        $this->post('/stammdaten/kategorien', ['name' => 'B']);
        [$a, $b] = Kategorie::orderBy('name')->get();
        $this->post('/kontakte', $this->person(['kategorien' => [$a->id, $b->id]]));
        $this->post('/kontakte', $this->person(['vorname' => 'Annette', 'kategorien' => [$b->id]]));
        [$bleibt, $dublette] = Kontakt::orderBy('id')->get();

        $this->post("/kontakte/{$bleibt->id}/zusammenfuehren/{$dublette->id}", ['wahl' => []])->assertRedirect();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $bleibt->fresh()->kategorien->pluck('id')->all());
    }

    public function test_relationship_kinds_come_from_the_organisation_and_can_be_extended(): void
    {
        $this->assertSame(6, Beziehungsart::count());
        $this->post('/stammdaten/beziehungsarten', ['name' => 'Patenschaft'])->assertSessionHasNoErrors();
        $pate = Beziehungsart::where('name', 'Patenschaft')->sole();

        $this->post('/kontakte', $this->person());
        $this->post('/kontakte', $this->person(['vorname' => 'Ben']));
        [$x, $y] = Kontakt::orderBy('id')->get();
        $this->post("/kontakte/{$x->id}/beziehungen", ['bezogener_kontakt_id' => $y->id, 'art' => $pate->schluessel])->assertSessionHasNoErrors();
        $this->get("/kontakte/{$x->id}/edit")->assertInertia(fn (AssertableInertia $p) => $p->where('beziehungen.0.art', 'Patenschaft'));

        $this->put("/stammdaten/beziehungsarten/{$pate->id}", ['name' => 'Pate/Patin']);
        $this->get("/kontakte/{$x->id}/edit")->assertInertia(fn (AssertableInertia $p) => $p->where('beziehungen.0.art', 'Pate/Patin'));
        $this->delete("/stammdaten/beziehungsarten/{$pate->id}")->assertSessionHas('fehler');
        $this->assertSame(1, Beziehung::count());

        $unbenutzt = Beziehungsart::where('schluessel', 'kind')->sole();
        $this->delete("/stammdaten/beziehungsarten/{$unbenutzt->id}")->assertSessionHasNoErrors();
        $this->post("/kontakte/{$x->id}/beziehungen", ['bezogener_kontakt_id' => $y->id, 'art' => 'kind'])->assertSessionHasErrors('art');
    }

    public function test_only_administration_manages_lists_and_organisations_stay_apart(): void
    {
        $this->post('/stammdaten/kategorien', ['name' => 'Vorstand']);
        $k = Kategorie::sole();
        $kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)->get('/stammdaten')->assertForbidden();

        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd)->delete("/stammdaten/kategorien/{$k->id}")->assertNotFound();
        $this->actingAs($fremd)->post('/kontakte', $this->person(['kategorien' => [$k->id]]))->assertSessionHasErrors('kategorien.0');
        $this->assertSame(6, Beziehungsart::count());
    }
}
