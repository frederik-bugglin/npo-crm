<?php

namespace Tests\Feature;

use App\Mail\BriefMail;
use App\Models\Abstimmung;
use App\Models\AbstimmungStimme;
use App\Models\AbstimmungZugang;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Sendung;
use App\Models\Sitzung;
use App\Models\User;
use App\Services\Abstimmungen\Abstimmungen;
use App\Services\Versand\Versand;
use App\Support\StandardVorlagen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AbstimmungTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sitzung $sitzung;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-02-01 10:00');
        Mail::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $typ = Mitgliedschaftstyp::factory()->create(['name' => 'Aktivmitglied']);
        $goenner = Mitgliedschaftstyp::factory()->create(['name' => 'Gönner', 'stimmrecht' => false]);
        foreach (['anna@example.org' => $typ, 'beat@example.org' => $typ, null => $typ, 'goenner@example.org' => $goenner] as $email => $t) {
            $k = Kontakt::factory()->create(['email' => $email ?: null]);
            Mitgliedschaft::factory()->create(['kontakt_id' => $k->id, 'mitgliedschaftstyp_id' => $t->id, 'beginn' => '2020-01-01']);
        }
        $this->sitzung = Sitzung::create(['art' => 'mitgliederversammlung', 'titel' => 'MV 2027', 'beginn' => '2027-03-19 19:30']);
        $this->post("/sitzungen/{$this->sitzung->id}/mitglieder");
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function abstimmung(array $werte = []): Abstimmung
    {
        $this->post("/sitzungen/{$this->sitzung->id}/abstimmungen", [
            'titel' => 'Statutenrevision',
            'datum' => '2027-03-18',
            'zeit' => '23:59',
            'fragen' => [['text' => 'Genehmigt ihr die neuen Statuten?', 'erlaeuterung' => ''], ['text' => 'Genehmigt ihr den Beitrag von CHF 50?']],
            ...$werte,
        ])->assertSessionHasNoErrors();

        return Abstimmung::latest('id')->first();
    }

    public function test_the_vote_ends_by_the_start_of_the_meeting(): void
    {
        $this->post("/sitzungen/{$this->sitzung->id}/abstimmungen", [
            'titel' => 'Zu spät', 'datum' => '2027-03-19', 'zeit' => '20:00', 'fragen' => [['text' => 'Ja?']],
        ])->assertSessionHasErrors('datum');
        $this->assertSame(0, Abstimmung::count());
    }

    public function test_everybody_with_a_vote_gets_a_personal_link(): void
    {
        $a = $this->abstimmung();

        $this->post("/abstimmungen/{$a->id}/starten")->assertSessionHas('status', fn ($t) => str_contains($t, '3 Links vorbereitet: 2 per E-Mail, 1 per Post.'));
        $this->assertSame(3, $a->zugaenge()->count());
        $this->assertSame('offen', $a->fresh()->status());

        $this->post('/versand/senden');
        Mail::assertSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('anna@example.org') && $m->attachments() === []);
        Mail::assertNotSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('goenner@example.org'));

        // Once started the questions are fixed.
        $this->put("/abstimmungen/{$a->id}", ['titel' => 'Neu', 'datum' => '2027-03-18', 'zeit' => '23:59', 'fragen' => [['text' => 'Anders?']]])->assertSessionHas('fehler');
    }

    public function test_a_member_votes_once_and_secretly(): void
    {
        $a = $this->abstimmung();
        $this->post("/abstimmungen/{$a->id}/starten");
        $z = $a->zugaenge()->first();
        [$f1, $f2] = $a->fragen->all();
        auth()->logout();

        $this->get("/a/{$z->token}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('abstimmungen/oeffentlich')->where('stand', 'offen')->has('fragen', 2));
        $this->post("/a/{$z->token}", ['antworten' => [$f1->id => 'ja']])->assertSessionHasErrors("antworten.{$f2->id}");
        $this->post("/a/{$z->token}", ['antworten' => [$f1->id => 'ja', $f2->id => 'enthaltung']])->assertSessionHas('status');
        $this->post("/a/{$z->token}", ['antworten' => [$f1->id => 'nein', $f2->id => 'nein']])->assertSessionHas('fehler');

        $this->assertNotNull($z->fresh()->abgestimmt_am);
        $this->assertSame(2, AbstimmungStimme::count());
        // Nothing in a vote points back to the person.
        $this->assertSame(['id', 'organisation_id', 'frage_id', 'antwort'], array_keys(AbstimmungStimme::first()->getAttributes()));
        $this->get("/a/{$z->token}")->assertInertia(fn (AssertableInertia $p) => $p->where('stand', 'abgestimmt'));
        $this->get('/a/unbekannt')->assertInertia(fn (AssertableInertia $p) => $p->component('abstimmungen/ungueltig'));
    }

    public function test_the_result_shows_only_when_the_vote_has_ended(): void
    {
        $a = $this->abstimmung();
        $this->post("/abstimmungen/{$a->id}/starten");
        [$f1, $f2] = $a->fragen->all();
        $dienst = app(Abstimmungen::class);
        foreach ($a->zugaenge()->get()->values() as $i => $z) {
            $dienst->abstimmen($z, [$f1->id => $i < 2 ? 'ja' : 'nein', $f2->id => $i < 1 ? 'ja' : 'nein']);
        }

        $this->get("/abstimmungen/{$a->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('ergebnis', null)->where('beteiligung.abgestimmt', 3));
        $this->post("/abstimmungen/{$a->id}/beenden")->assertSessionHas('status');

        $this->get("/abstimmungen/{$a->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('ergebnis.0.ja', 2)->where('ergebnis.0.angenommen', true)
            ->where('ergebnis.1.nein', 2)->where('ergebnis.1.angenommen', false));
    }

    public function test_a_link_still_waiting_after_voting_or_the_deadline_is_not_sent(): void
    {
        $a = $this->abstimmung();
        $this->post("/abstimmungen/{$a->id}/starten");
        $z = AbstimmungZugang::whereHas('kontakt', fn ($q) => $q->where('email', 'anna@example.org'))->first();
        app(Abstimmungen::class)->abstimmen($z, $a->fragen->mapWithKeys(fn ($f) => [$f->id => 'ja'])->all());

        $this->travelTo('2027-03-19 08:00');
        app(Versand::class)->abarbeiten();

        Mail::assertNothingSent();
        $this->assertSame(['hinfaellig'], Sendung::where('art', 'abstimmung')->where('kanal', 'email')->pluck('status')->unique()->values()->all());
    }

    public function test_the_attendance_list_shows_who_voted_online(): void
    {
        $a = $this->abstimmung();
        $this->post("/abstimmungen/{$a->id}/starten");
        $z = $a->zugaenge()->first();
        app(Abstimmungen::class)->abstimmen($z, $a->fragen->mapWithKeys(fn ($f) => [$f->id => 'ja'])->all());
        $t = $this->sitzung->teilnahmen()->where('kontakt_id', $z->kontakt_id)->first();
        $this->put("/sitzung-teilnahmen/{$t->id}", ['anwesend' => true]);

        $this->get("/sitzungen/{$this->sitzung->id}/praesenz")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('online_anwesend', 1)
            ->where('personen', fn ($personen) => collect($personen)->where('online', true)->pluck('id')->all() === [$t->id]));
    }

    public function test_the_letter_carries_the_link_and_the_template_has_a_preview(): void
    {
        $a = $this->abstimmung();
        $this->post("/abstimmungen/{$a->id}/starten");
        $z = $a->zugaenge()->first();

        $brief = app(Abstimmungen::class)->brief($z);
        $this->assertContains($z->link(), $brief['absaetze']);
        $this->assertStringContainsString('1. Genehmigt ihr die neuen Statuten?', implode("\n", $brief['absaetze']));

        $vorlage = StandardVorlagen::text('abstimmung', 'de', 'du');
        $this->post('/vorlagen/abstimmung/vorschau', ['betreff' => $vorlage['betreff'], 'text' => $vorlage['text']])->assertOk();
    }
}
