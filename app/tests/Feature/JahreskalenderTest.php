<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Beitragsrechnung;
use App\Models\Bescheinigung;
use App\Models\Kalenderschritt;
use App\Models\Kontakt;
use App\Models\SelbstpflegeRunde;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class JahreskalenderTest extends TestCase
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
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, string> title => status */
    private function stand(): array
    {
        $status = [];
        $this->get('/dashboard')->assertInertia(function (AssertableInertia $p) use (&$status) {
            foreach ($p->toArray()['props']['schritte'] as $s) {
                $status[$s['titel']] = $s['status'];
            }
        });

        return $status;
    }

    public function test_the_start_page_shows_the_year_from_december_and_the_next_due_step(): void
    {
        Carbon::setTestNow('2027-01-15');

        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $p) => $p->component('dashboard')
            ->where('durchgang', 'Vereinsjahr 2026/27')
            ->where('schritte.0.titel', 'Selbstpflege-Runde')->where('schritte.0.monat', 'Dezember 2026')
            ->where('schritte.1.ziel', 'für 2026')->where('schritte.2.ziel', 'für 2027')
            ->where('naechster', fn ($id) => Kalenderschritt::find($id)->titel === 'Selbstpflege-Runde'));

        $this->assertSame(['Selbstpflege-Runde' => 'faellig', 'Spendenbescheinigungen' => 'faellig', 'Beitragslauf' => 'spaeter', 'Zahlungserinnerungen' => 'spaeter'], $this->stand());
    }

    public function test_built_in_steps_are_done_once_the_run_exists(): void
    {
        Carbon::setTestNow('2027-02-20');
        SelbstpflegeRunde::create(['titel' => 'Runde', 'frist' => '2026-12-31', 'gueltig_bis' => '2027-01-31', 'created_at' => '2026-12-03']);
        $k = Kontakt::factory()->create();
        Bescheinigung::create(['kontakt_id' => $k->id, 'jahr' => 2026, 'nummer' => '2026-1', 'betrag_rappen' => 5000, 'positionen' => [], 'ausgestellt_am' => '2027-01-20']);
        Beitragsrechnung::factory()->create(['kontakt_id' => $k->id, 'jahr' => 2027]);

        $this->assertSame(['Selbstpflege-Runde' => 'erledigt', 'Spendenbescheinigungen' => 'erledigt', 'Beitragslauf' => 'erledigt', 'Zahlungserinnerungen' => 'spaeter'], $this->stand());

        // Receipts of an older year do not count for this pass.
        Bescheinigung::query()->update(['jahr' => 2025]);
        $this->assertSame('faellig', $this->stand()['Spendenbescheinigungen']);
    }

    public function test_own_steps_are_ticked_by_hand_and_the_next_pass_starts_open(): void
    {
        Carbon::setTestNow('2027-03-10');
        $this->post('/jahreskalender', ['titel' => 'Revision', 'monat' => 3, 'aktiv' => true])->assertRedirect('/jahreskalender');
        $s = Kalenderschritt::where('titel', 'Revision')->sole();

        $this->post("/jahreskalender/{$s->id}/erledigt", ['erledigt' => true]);
        $this->assertSame('erledigt', $this->stand()['Revision']);

        Carbon::setTestNow('2027-12-01');
        $this->assertSame('spaeter', $this->stand()['Revision']);
    }

    public function test_months_and_the_start_of_the_year_can_be_changed_and_built_in_steps_only_hidden(): void
    {
        Carbon::setTestNow('2027-08-10');
        $this->get('/dashboard');
        $beitrag = Kalenderschritt::where('schluessel', 'beitragslauf')->sole();

        $this->post('/jahreskalender/start', ['start' => 1]);
        $this->put("/jahreskalender/{$beitrag->id}", ['titel' => 'Beiträge', 'monat' => 3, 'aktiv' => false]);
        $this->delete("/jahreskalender/{$beitrag->id}")->assertStatus(422);

        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $p) => $p->where('durchgang', 'Vereinsjahr 2027')
            ->where('schritte', fn ($s) => collect($s)->pluck('titel')->doesntContain('Beiträge')));
    }

    public function test_the_task_list_counts_what_is_waiting_and_other_roles_and_organisations_are_kept_out(): void
    {
        Beitragsrechnung::factory()->create(['faellig_am' => today()->subDay()]);
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $p) => $p->where('aufgaben', [['text' => 'Beiträge überfällig', 'anzahl' => 1, 'link' => '/beitraege?status=offen']]));

        $schritt = Kalenderschritt::where('schluessel', 'selbstpflege')->sole();
        $lesen = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($lesen)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('aufgaben', []));
        $this->actingAs($lesen)->post("/jahreskalender/{$schritt->id}/erledigt", ['erledigt' => true])->assertForbidden();
        $this->actingAs(User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Kasse]))->get('/jahreskalender')->assertForbidden();
        $this->actingAs($this->fremderBenutzer())->get("/jahreskalender/{$schritt->id}/edit")->assertNotFound();
    }
}
