<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Mail\BriefMail;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Sendung;
use App\Models\Sitzung;
use App\Models\SitzungAnhang;
use App\Models\SitzungTeilnahme;
use App\Models\User;
use App\Services\Sitzungen\Einladung;
use App\Services\Versand\Versand;
use App\Support\StandardVorlagen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SitzungTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mitgliedschaftstyp $typ;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-02-01 10:00');
        Mail::fake();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->typ = Mitgliedschaftstyp::factory()->create(['name' => 'Aktivmitglied']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mitglied(array $kontakt = [], array $mitgliedschaft = []): Kontakt
    {
        $k = Kontakt::factory()->create(['email' => null, ...$kontakt]);
        Mitgliedschaft::factory()->create(['kontakt_id' => $k->id, 'mitgliedschaftstyp_id' => $this->typ->id, 'beginn' => '2020-01-01', ...$mitgliedschaft]);

        return $k;
    }

    private function sitzung(array $werte = []): Sitzung
    {
        $this->post('/sitzungen', [
            'art' => 'mitgliederversammlung',
            'titel' => 'Mitgliederversammlung 2027',
            'datum' => '2027-03-19',
            'zeit' => '19:30',
            'ort' => 'Gemeindesaal',
            'hinweis' => 'Im Anschluss Apéro.',
            'traktanden' => [['titel' => 'Begrüssung', 'beschreibung' => ''], ['titel' => 'Wahlen', 'beschreibung' => 'Anna Muster kandidiert als Präsidentin.']],
            ...$werte,
        ])->assertSessionHasNoErrors();

        return Sitzung::latest('id')->first();
    }

    public function test_a_meeting_is_saved_with_its_agenda_in_order(): void
    {
        $s = $this->sitzung();

        $this->assertSame('2027-03-19 19:30', $s->beginn->format('Y-m-d H:i'));
        $this->assertSame(['Begrüssung', 'Wahlen'], $s->traktanden->pluck('titel')->all());

        $this->put("/sitzungen/{$s->id}", [
            'art' => 'mitgliederversammlung', 'titel' => 'MV 2027', 'datum' => '2027-03-19', 'zeit' => '19:30',
            'traktanden' => [['titel' => 'Wahlen'], ['titel' => 'Begrüssung'], ['titel' => 'Verschiedenes']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Wahlen', 'Begrüssung', 'Verschiedenes'], $s->fresh()->traktanden->pluck('titel')->all());

        $this->get("/sitzungen/{$s->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('sitzungen/form')->where('sitzung.titel', 'MV 2027')->has('sitzung.traktanden', 3));
        $this->get('/sitzungen')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('bevorstehend', 1)->has('vergangen', 0));
    }

    public function test_an_agenda_item_needs_a_title(): void
    {
        $this->post('/sitzungen', ['art' => 'vorstand', 'titel' => 'Vorstand', 'datum' => '2027-03-01', 'zeit' => '19:00', 'traktanden' => [['titel' => '']]])
            ->assertSessionHasErrors('traktanden.0.titel');
        $this->assertSame(0, Sitzung::count());
    }

    public function test_active_members_on_the_day_of_the_meeting_are_added_once(): void
    {
        $aktiv = $this->mitglied();
        $ausgetreten = $this->mitglied([], ['ende' => '2026-12-31']);
        $s = $this->sitzung();

        $this->post("/sitzungen/{$s->id}/mitglieder")->assertSessionHas('status', '1 Mitglieder hinzugefügt.');
        $this->post("/sitzungen/{$s->id}/mitglieder")->assertSessionHas('status', 'Alle aktiven Mitglieder sind schon dabei.');
        $this->post("/sitzungen/{$s->id}/teilnehmende", ['kontakt_id' => $ausgetreten->id]);

        $this->assertEqualsCanonicalizing([$aktiv->id, $ausgetreten->id], $s->teilnahmen()->pluck('kontakt_id')->all());
    }

    public function test_the_invitation_goes_out_once_with_the_documents_attached(): void
    {
        $mail = $this->mitglied(['email' => 'anna@example.org']);
        $post = $this->mitglied();
        $s = $this->sitzung();
        $this->post("/sitzungen/{$s->id}/anhaenge", ['dateien' => [UploadedFile::fake()->create('protokoll.pdf', 200, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->post("/sitzungen/{$s->id}/mitglieder");

        $this->post("/sitzungen/{$s->id}/einladen")->assertSessionHas('status', fn ($t) => str_starts_with($t, '2 Einladungen vorbereitet: 1 per E-Mail, 1 per Post.'));
        $this->assertNotNull($s->fresh()->eingeladen_am);
        $this->post('/versand/senden');

        Mail::assertSent(BriefMail::class, function (BriefMail $m) {
            $anhaenge = $m->attachments();

            return $m->hasTo('anna@example.org') && $m->hasSubject('Einladung: Mitgliederversammlung 2027')
                && count($anhaenge) === 1 && $anhaenge[0]->as === 'protokoll.pdf';
        });
        $this->assertSame('wartend', Sendung::where('kontakt_id', $post->id)->value('status'));

        // A second click invites nobody twice; somebody added later gets theirs alone.
        $this->post("/sitzungen/{$s->id}/einladen")->assertSessionHas('status', fn ($t) => str_starts_with($t, 'Keine neuen Einladungen'));
        $spaeter = Kontakt::factory()->create(['email' => 'beat@example.org']);
        $this->post("/sitzungen/{$s->id}/teilnehmende", ['kontakt_id' => $spaeter->id]);
        $this->post("/sitzungen/{$s->id}/einladen")->assertSessionHas('status', fn ($t) => str_starts_with($t, '1 Einladungen vorbereitet: 1 per E-Mail, 0 per Post.'));
        $this->assertSame(1, Sendung::where('kontakt_id', $mail->id)->count());
    }

    public function test_the_letter_names_date_place_agenda_and_note(): void
    {
        $k = $this->mitglied(['vorname' => 'Anna']);
        $s = $this->sitzung();
        $t = SitzungTeilnahme::create(['sitzung_id' => $s->id, 'kontakt_id' => $k->id]);

        $brief = app(Einladung::class)->brief($t);
        $text = implode("\n\n", $brief['absaetze']);

        $this->assertStringContainsString('Freitag, 19. März 2027, 19:30 Uhr', $text);
        $this->assertStringContainsString('Gemeindesaal', $text);
        $this->assertStringContainsString("1. Begrüssung\n\n2. Wahlen\nAnna Muster kandidiert als Präsidentin.", $text);
        $this->assertStringContainsString('Im Anschluss Apéro.', $text);
        // Without documents the mail says nothing about attachments.
        $this->assertSame('', $brief['mail_zusatz']);

        $this->get("/sitzungen/{$s->id}/vorschau")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_an_invitation_still_waiting_after_the_meeting_is_not_sent(): void
    {
        $this->mitglied(['email' => 'anna@example.org']);
        $s = $this->sitzung();
        $this->post("/sitzungen/{$s->id}/mitglieder");
        $this->post("/sitzungen/{$s->id}/einladen");

        $this->travelTo('2027-03-20');
        $this->assertSame(0, app(Versand::class)->abarbeiten());

        Mail::assertNothingSent();
        $this->assertSame('hinfaellig', Sendung::sole()->status);
        $this->post("/sitzungen/{$s->id}/einladen")->assertSessionHas('fehler');
    }

    public function test_documents_stay_below_the_mail_limit_and_go_with_their_file(): void
    {
        $s = $this->sitzung();
        $this->post("/sitzungen/{$s->id}/anhaenge", ['dateien' => [
            UploadedFile::fake()->create('a.pdf', 6000, 'application/pdf'),
            UploadedFile::fake()->create('b.pdf', 6000, 'application/pdf'),
        ]])->assertSessionHasErrors('dateien');
        $this->post("/sitzungen/{$s->id}/anhaenge", ['dateien' => [UploadedFile::fake()->create('c.docx', 10, 'application/msword')]])->assertSessionHasErrors('dateien.0');

        $this->post("/sitzungen/{$s->id}/anhaenge", ['dateien' => [UploadedFile::fake()->create('a.pdf', 100, 'application/pdf')]]);
        $a = SitzungAnhang::sole();
        Storage::disk('local')->assertExists($a->pfad);
        $this->get("/sitzung-anhaenge/{$a->id}")->assertOk();

        $this->delete("/sitzung-anhaenge/{$a->id}");
        Storage::disk('local')->assertMissing($a->pfad);
    }

    public function test_a_meeting_with_a_sent_invitation_is_kept(): void
    {
        $this->mitglied(['email' => 'anna@example.org']);
        $s = $this->sitzung();
        $leer = $this->sitzung(['titel' => 'Vorstand']);
        $this->post("/sitzungen/{$s->id}/mitglieder");
        $this->post("/sitzungen/{$s->id}/einladen");

        $this->delete("/sitzungen/{$s->id}")->assertSessionHas('fehler');
        $this->delete("/sitzungen/{$leer->id}")->assertRedirect('/sitzungen');
        $this->assertSame([$s->id], Sitzung::pluck('id')->all());
    }

    public function test_merged_contacts_stay_on_the_list_once(): void
    {
        $a = $this->mitglied(['vorname' => 'Anna', 'nachname' => 'Muster']);
        $b = $this->mitglied(['vorname' => 'Anna', 'nachname' => 'Muster']);
        $s = $this->sitzung();
        $this->post("/sitzungen/{$s->id}/mitglieder");
        $this->post("/sitzungen/{$s->id}/einladen");

        $this->post("/kontakte/{$a->id}/zusammenfuehren/{$b->id}", ['wahl' => []])->assertSessionHasNoErrors();

        $this->assertSame([$a->id], $s->teilnahmen()->pluck('kontakt_id')->all());
        $this->assertSame(1, Sendung::where('art', 'einladung')->count());
    }

    public function test_read_only_users_see_meetings_but_do_not_change_them(): void
    {
        $s = $this->sitzung();
        $leser = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser);

        $this->get('/sitzungen')->assertOk();
        $this->get("/sitzungen/{$s->id}")->assertOk();
        $this->get('/sitzungen/neu')->assertForbidden();
        $this->post("/sitzungen/{$s->id}/einladen")->assertForbidden();
    }

    public function test_members_get_their_vote_from_the_kind_of_membership(): void
    {
        $aktiv = $this->mitglied();
        $goenner = $this->mitglied([], ['mitgliedschaftstyp_id' => Mitgliedschaftstyp::factory()->create(['name' => 'Gönner', 'stimmrecht' => false])->id]);
        $gast = Kontakt::factory()->create();
        $s = $this->sitzung();
        $this->post("/sitzungen/{$s->id}/mitglieder");
        $this->post("/sitzungen/{$s->id}/teilnehmende", ['kontakt_id' => $gast->id]);

        $stimme = fn (Kontakt $k) => $s->teilnahmen()->where('kontakt_id', $k->id)->value('stimmberechtigt');
        $this->assertSame([true, false, false], [(bool) $stimme($aktiv), (bool) $stimme($goenner), (bool) $stimme($gast)]);
    }

    public function test_attendance_gives_the_votes_and_majorities(): void
    {
        $mitglieder = collect(range(1, 5))->map(fn () => $this->mitglied());
        $s = $this->sitzung();
        $this->post("/sitzungen/{$s->id}/mitglieder");
        $teilnahmen = $s->teilnahmen()->orderBy('id')->get();
        foreach ($teilnahmen->take(4) as $t) {
            $this->put("/sitzung-teilnahmen/{$t->id}", ['anwesend' => true])->assertSessionHasNoErrors();
        }
        $this->put("/sitzung-teilnahmen/{$teilnahmen[3]->id}", ['stimmberechtigt' => false]);
        // A guest turns up without being on the list.
        $gast = Kontakt::factory()->create();
        $this->post("/sitzungen/{$s->id}/anwesende", ['kontakt_id' => $gast->id]);
        // Somebody on the list is marked present again instead of being added twice.
        $this->post("/sitzungen/{$s->id}/anwesende", ['kontakt_id' => $mitglieder[0]->id]);

        $this->assertSame(['anwesend' => 5, 'stimmen' => 3, 'mehr' => 2, 'zweidrittel' => 2], Einladung::praesenz($s));
        $this->assertSame(6, $s->teilnahmen()->count());
        $this->get("/sitzungen/{$s->id}/praesenz")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('sitzungen/praesenz')->has('personen', 6)->where('zahlen.stimmen', 3));

        $leser = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser)->put("/sitzung-teilnahmen/{$teilnahmen[4]->id}", ['anwesend' => true])->assertForbidden();
    }

    public function test_the_invitation_template_has_a_preview(): void
    {
        $vorlage = StandardVorlagen::text('einladung', 'de', 'sie');

        $this->post('/vorlagen/einladung/vorschau', ['betreff' => $vorlage['betreff'], 'text' => $vorlage['text']])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
