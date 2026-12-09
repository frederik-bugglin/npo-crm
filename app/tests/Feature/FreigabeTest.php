<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Beleg;
use App\Models\Eingangsrechnung;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FreigabeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kasse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15');
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
        $this->kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function rechnung(User $von): Eingangsrechnung
    {
        $this->actingAs($von)->post('/buchhaltung/rechnungen', [
            'lieferant' => 'Druckerei Muster', 'betrag' => '480', 'rechnungsdatum' => '2026-06-10', 'text' => 'Programmhefte',
            'konto' => Konto::where('nummer', '6000')->sole()->id,
        ])->assertSessionHasNoErrors();

        return Eingangsrechnung::latest('id')->firstOrFail();
    }

    public function test_by_default_one_person_releases_even_the_one_who_captured(): void
    {
        $r = $this->rechnung($this->kasse);
        $this->actingAs($this->kasse)->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()])->assertSessionHasNoErrors();

        $r->refresh();
        $this->assertSame('freigegeben', $r->status);
        $this->assertSame($this->kasse->id, $r->freigabe1_von);
        // Released invoices are locked; taking the release back opens them again.
        $this->actingAs($this->kasse)->put("/buchhaltung/rechnungen/{$r->id}", ['lieferant' => 'X'])->assertForbidden();
        $this->actingAs($this->admin)->delete("/buchhaltung/rechnungen/{$r->id}/freigabe")->assertSessionHasNoErrors();
        $this->assertSame('offen', $r->fresh()->status);
        $this->assertNull($r->fresh()->freigabe1_von);
    }

    public function test_with_two_releases_the_same_person_cannot_release_twice(): void
    {
        $this->actingAs($this->admin)->put('/buchhaltung/einstellungen', ['freigabe_zwei' => true])->assertSessionHasNoErrors();
        $r = $this->rechnung($this->kasse);

        $this->actingAs($this->kasse)->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()]);
        $this->assertSame('offen', $r->fresh()->status);
        $this->actingAs($this->kasse)->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()])->assertForbidden();

        $this->actingAs($this->admin)->get("/buchhaltung/rechnungen/{$r->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('rechnung.freigabe.benoetigt', 2)->has('rechnung.freigabe.erteilt', 1)->where('rechnung.freigabe.darf', true));
        $this->actingAs($this->admin)->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()]);
        $r->refresh();
        $this->assertSame('freigegeben', $r->status);
        $this->assertSame([$this->kasse->id, $this->admin->id], [$r->freigabe1_von, $r->freigabe2_von]);
    }

    public function test_a_change_resets_a_partial_release(): void
    {
        $this->actingAs($this->admin)->put('/buchhaltung/einstellungen', ['freigabe_zwei' => true]);
        $r = $this->rechnung($this->kasse);
        $this->actingAs($this->kasse)->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()]);

        $this->actingAs($this->kasse)->put("/buchhaltung/rechnungen/{$r->id}", [
            'lieferant' => 'Druckerei Muster', 'betrag' => '980', 'rechnungsdatum' => '2026-06-10', 'text' => 'Programmhefte',
            'konto' => Konto::where('nummer', '6000')->sole()->id,
        ])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->freigabe1_von);
    }

    public function test_a_release_based_on_an_outdated_view_is_refused(): void
    {
        $r = $this->rechnung($this->kasse);
        $alt = $r->updated_at->getTimestamp() - 5;
        $this->actingAs($this->admin)->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $alt])->assertSessionHas('fehler');
        $this->assertSame('offen', $r->fresh()->status);
    }

    public function test_the_receipt_of_a_released_invoice_cannot_be_removed(): void
    {
        $r = $this->rechnung($this->admin);
        $beleg = Beleg::ablegen(UploadedFile::fake()->create('r.pdf', 10, 'application/pdf'), null, $r);
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()]);
        $this->delete("/buchhaltung/belege/{$beleg->id}")->assertForbidden();
    }

    public function test_only_administration_switches_the_four_eyes_rule_and_readers_cannot_release(): void
    {
        $this->actingAs($this->kasse)->put('/buchhaltung/einstellungen', ['freigabe_zwei' => false])->assertForbidden();
        $r = $this->rechnung($this->admin);
        $leser = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser)->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()])->assertForbidden();
        $this->assertSame('offen', $r->fresh()->status);
    }

    public function test_released_invoices_stay_open_items_and_can_still_be_cancelled(): void
    {
        $r = $this->rechnung($this->admin);
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->fresh()->updated_at->getTimestamp()]);
        $this->get('/buchhaltung/rechnungen')->assertInertia(fn (AssertableInertia $p) => $p->where('anzahl', 1));
        $this->post("/buchhaltung/rechnungen/{$r->id}/storno")->assertSessionHasNoErrors();
        $this->assertSame('storniert', $r->fresh()->status);
    }
}
