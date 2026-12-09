<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Bankbuchung;
use App\Models\Buchung;
use App\Models\Kontakt;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\Spende;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SpendeKostenstelleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Kontakt $kontakt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->kontakt = Kontakt::factory()->create(['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster']);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function kostenstelleDerBuchung(Spende|Bankbuchung $quelle): ?int
    {
        return Buchung::where('quelle_id', $quelle->id)->where('quelle_type', $quelle->getMorphClass())->whereNull('storno_von_id')->doesntHave('storniertDurch')
            ->latest('id')->first()?->zeilen->firstWhere('konto_id', Konto::mitRolle('spenden')->id)?->kostenstelle_id;
    }

    public function test_a_cost_centre_is_chosen_on_entry_and_reassigned_later_also_for_bank_donations(): void
    {
        $orgel = Kostenstelle::create(['name' => 'Orgel', 'art' => 'fonds']);
        $lager = Kostenstelle::create(['nummer' => '20', 'name' => 'Lager', 'art' => 'anlass']);

        $this->post("/kontakte/{$this->kontakt->id}/spenden", ['betrag' => '50', 'datum' => '2026-04-01', 'zahlungsart' => 'bar', 'kostenstelle' => $orgel->id])
            ->assertSessionHasNoErrors();
        $bar = Spende::sole();
        $this->assertSame($orgel->id, $this->kostenstelleDerBuchung($bar));

        $this->put("/spenden/{$bar->id}/kostenstelle", ['kostenstelle' => $lager->id])->assertSessionHas('status');
        $this->assertSame($lager->id, $this->kostenstelleDerBuchung($bar));

        $bank = Bankbuchung::create(['bankreferenz' => 'R1', 'richtung' => 'gutschrift', 'betrag_rappen' => 10000, 'valuta' => '2026-05-02', 'status' => 'vorgeschlagen']);
        $ueberweisung = $this->kontakt->spenden()->create(['betrag_rappen' => 10000, 'datum' => '2026-05-02', 'zahlungsart' => 'bank', 'herkunft' => 'bank', 'bankbuchung_id' => $bank->id]);
        $this->assertNull($this->kostenstelleDerBuchung($bank));
        $this->put("/spenden/{$ueberweisung->id}/kostenstelle", ['kostenstelle' => $orgel->id])->assertSessionHasNoErrors();
        $this->assertSame($orgel->id, $this->kostenstelleDerBuchung($bank));
        $this->put("/spenden/{$ueberweisung->id}/kostenstelle", ['kostenstelle' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->kostenstelleDerBuchung($bank));

        $this->get('/buchhaltung/spenden?kostenstelle='.$lager->id)->assertInertia(fn (AssertableInertia $p) => $p
            ->component('buchhaltung/spenden')->has('spenden.data', 1)->where('spenden.data.0.kostenstelle_name', '20 Lager')
            ->where('summe', '50.00')->where('darfZuweisen', true)
            ->where("optionen.kostenstellen.{$lager->id}", '20 Lager'));
        $this->get('/buchhaltung/spenden?kostenstelle=ohne&sort=betrag')->assertInertia(fn (AssertableInertia $p) => $p
            ->has('spenden.data', 1)->where('spenden.data.0.betrag', '100.00'));
    }

    public function test_the_audit_reads_the_donations_but_cannot_assign(): void
    {
        $orgel = Kostenstelle::create(['name' => 'Orgel', 'art' => 'fonds']);
        $spende = $this->kontakt->spenden()->create(['betrag_rappen' => 2000, 'datum' => '2026-04-01', 'zahlungsart' => 'bar', 'zweck' => 'Orgel', 'herkunft' => 'manuell']);
        $revision = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Revision, 'gueltig_bis' => today()->addMonth()]);

        $this->actingAs($revision)->get('/buchhaltung/spenden')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('spenden.data.0.name', 'Muster Anna')->where('spenden.data.0.aus_zweck', 'Orgel')
            ->where('darfZuweisen', false)->where('mitKontaktLink', false));
        $this->actingAs($revision)->put("/spenden/{$spende->id}/kostenstelle", ['kostenstelle' => $orgel->id])->assertForbidden();
        $this->assertNull($spende->fresh()->kostenstelle_id);
    }

    public function test_cost_centres_and_donations_of_another_organisation_are_out_of_reach(): void
    {
        $spende = $this->kontakt->spenden()->create(['betrag_rappen' => 2000, 'datum' => '2026-04-01', 'zahlungsart' => 'bar', 'herkunft' => 'manuell']);
        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd);
        $fremdeStelle = Kostenstelle::create(['name' => 'Fremd', 'art' => 'projekt']);

        $this->put("/spenden/{$spende->id}/kostenstelle", ['kostenstelle' => $fremdeStelle->id])->assertNotFound();
        $this->get('/buchhaltung/spenden')->assertInertia(fn (AssertableInertia $p) => $p->has('spenden.data', 0));

        Organisation::setzeAktuelle(null);
        $this->actingAs($this->admin)->put("/spenden/{$spende->id}/kostenstelle", ['kostenstelle' => $fremdeStelle->id])->assertSessionHasErrors('kostenstelle');
    }
}
