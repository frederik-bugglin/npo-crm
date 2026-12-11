<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Organisation;
use App\Models\Sitzung;
use App\Models\SitzungEintrag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SitzungProtokollTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sitzung $sitzung;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-19 21:00');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->post('/sitzungen', [
            'art' => 'mitgliederversammlung', 'titel' => 'MV 2027', 'datum' => '2027-03-19', 'zeit' => '19:30',
            'traktanden' => [['titel' => 'Begrüssung'], ['titel' => 'Jahresrechnung'], ['titel' => 'Wahlen']],
        ])->assertSessionHasNoErrors();
        $this->sitzung = Sitzung::latest('id')->first();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function traktandum(int $i): int
    {
        return $this->sitzung->traktanden->values()[$i]->id;
    }

    private function eintrag(array $werte): void
    {
        $this->post("/sitzungen/{$this->sitzung->id}/protokoll/eintraege", $werte)->assertSessionHasNoErrors();
    }

    public function test_decisions_elections_and_tasks_land_under_their_agenda_item(): void
    {
        $this->put("/sitzungen/{$this->sitzung->id}/protokoll", ['vorsitz' => 'Anna Muster', 'protokoll_fuehrung' => 'Ben Beispiel'])->assertSessionHasNoErrors();
        $this->eintrag(['traktandum_id' => $this->traktandum(1), 'art' => 'beschluss', 'text' => 'Die Jahresrechnung 2026 wird genehmigt.', 'ergebnis' => 'angenommen', 'ja' => 23, 'nein' => 0, 'enthaltung' => 2]);
        $this->eintrag(['traktandum_id' => $this->traktandum(2), 'art' => 'wahl', 'text' => 'Präsidium', 'person' => 'Anna Muster', 'ja' => 24]);
        $this->eintrag(['traktandum_id' => $this->traktandum(2), 'art' => 'pendenz', 'text' => 'Handelsregister anpassen', 'person' => 'Ben', 'faellig_am' => '2027-04-30']);
        $this->eintrag(['art' => 'notiz', 'text' => 'Apéro offeriert von der Gemeinde.']);

        $this->get("/sitzungen/{$this->sitzung->id}/protokoll")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('sitzungen/protokoll')
            ->where('sitzung.vorsitz', 'Anna Muster')
            ->has('abschnitte', 4)
            ->where('abschnitte.0.titel', '1. Begrüssung')
            ->has('abschnitte.0.eintraege', 0)
            ->where('abschnitte.1.eintraege.0.ergebnis', 'Angenommen')
            ->where('abschnitte.1.eintraege.0.stimmen', 'Ja 23 · Nein 0 · Enthaltung 2')
            ->where('abschnitte.2.eintraege.0.stimmen', '24 Stimmen')
            ->where('abschnitte.2.eintraege.1.faellig', '30.04.2027')
            ->where('abschnitte.3.titel', 'Ohne Traktandum'));

        $pdf = $this->get("/sitzungen/{$this->sitzung->id}/protokoll.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_a_decision_needs_its_result_and_an_election_the_person(): void
    {
        $url = "/sitzungen/{$this->sitzung->id}/protokoll/eintraege";
        $this->post($url, ['art' => 'beschluss', 'text' => 'Antrag'])->assertSessionHasErrors('ergebnis');
        $this->post($url, ['art' => 'wahl', 'text' => 'Kasse'])->assertSessionHasErrors('person');
        $this->post($url, ['art' => 'notiz', 'text' => ''])->assertSessionHasErrors('text');
        $this->assertSame(0, SitzungEintrag::count());
    }

    public function test_an_agenda_item_of_another_meeting_is_refused(): void
    {
        $this->post('/sitzungen', ['art' => 'vorstand', 'titel' => 'Vorstand', 'datum' => '2027-04-01', 'zeit' => '19:00', 'traktanden' => [['titel' => 'Fremd']]]);
        $fremd = Sitzung::latest('id')->first()->traktanden->first()->id;

        $this->post("/sitzungen/{$this->sitzung->id}/protokoll/eintraege", ['traktandum_id' => $fremd, 'art' => 'notiz', 'text' => 'x'])->assertSessionHasErrors('traktandum_id');
    }

    public function test_entries_survive_editing_the_agenda(): void
    {
        $this->eintrag(['traktandum_id' => $this->traktandum(2), 'art' => 'wahl', 'text' => 'Präsidium', 'person' => 'Anna Muster']);
        $t = $this->sitzung->traktanden->values();

        $this->put("/sitzungen/{$this->sitzung->id}", [
            'art' => 'mitgliederversammlung', 'titel' => 'MV 2027', 'datum' => '2027-03-19', 'zeit' => '19:30',
            'traktanden' => [['id' => $t[2]->id, 'titel' => 'Wahlen und Ersatzwahlen'], ['id' => $t[0]->id, 'titel' => 'Begrüssung'], ['titel' => 'Verschiedenes']],
        ])->assertSessionHasNoErrors();

        $s = $this->sitzung->fresh();
        $this->assertSame(['Wahlen und Ersatzwahlen', 'Begrüssung', 'Verschiedenes'], $s->traktanden->pluck('titel')->all());
        $this->assertSame($t[2]->id, SitzungEintrag::first()->traktandum_id);
        $this->assertNull($s->traktanden->firstWhere('id', $t[1]->id));
    }

    public function test_closed_minutes_are_locked_but_tasks_can_still_be_ticked_off(): void
    {
        $this->eintrag(['art' => 'pendenz', 'text' => 'Website aktualisieren']);
        $pendenz = SitzungEintrag::first();
        $this->post("/sitzungen/{$this->sitzung->id}/protokoll/abschliessen");
        $this->assertNotNull($this->sitzung->fresh()->protokoll_abgeschlossen_am);

        $this->post("/sitzungen/{$this->sitzung->id}/protokoll/eintraege", ['art' => 'notiz', 'text' => 'Nachtrag'])->assertSessionHas('fehler');
        $this->delete("/sitzung-eintraege/{$pendenz->id}")->assertSessionHas('fehler');
        $this->assertSame(1, SitzungEintrag::count());

        $this->get('/sitzungen')->assertInertia(fn (AssertableInertia $p) => $p->where('offenePendenzen', 1));
        $this->put("/sitzung-eintraege/{$pendenz->id}/erledigt", ['erledigt' => true]);
        $this->assertNotNull($pendenz->fresh()->erledigt_am);
        $this->get('/pendenzen')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('sitzungen/pendenzen')->where('pendenzen.0.erledigt', true));
        $this->get('/sitzungen')->assertInertia(fn (AssertableInertia $p) => $p->where('offenePendenzen', 0));

        $this->delete("/sitzungen/{$this->sitzung->id}/protokoll/abschliessen");
        $this->eintrag(['art' => 'notiz', 'text' => 'Nachtrag']);
        $this->assertSame(2, SitzungEintrag::count());
    }

    public function test_read_only_users_read_the_minutes_but_do_not_write_them(): void
    {
        $this->eintrag(['art' => 'pendenz', 'text' => 'Website aktualisieren']);
        $leser = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser);

        $this->get("/sitzungen/{$this->sitzung->id}/protokoll")->assertOk();
        $this->get('/pendenzen')->assertOk();
        $this->post("/sitzungen/{$this->sitzung->id}/protokoll/eintraege", ['art' => 'notiz', 'text' => 'x'])->assertForbidden();
        $this->put('/sitzung-eintraege/'.SitzungEintrag::first()->id.'/erledigt', ['erledigt' => true])->assertForbidden();
        $this->post("/sitzungen/{$this->sitzung->id}/protokoll/abschliessen")->assertForbidden();
    }

    public function test_minutes_of_another_organisation_are_not_reachable(): void
    {
        $this->actingAs(User::factory()->create(['organisation_id' => Organisation::factory()->create()->id]));

        $this->get("/sitzungen/{$this->sitzung->id}/protokoll")->assertNotFound();
    }
}
