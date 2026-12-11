<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Mail\BriefMail;
use App\Models\Haushalt;
use App\Models\Kategorie;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Rundschreiben;
use App\Models\Sendung;
use App\Models\User;
use App\Services\Versand\Versand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RundschreibenTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Kategorie $vorstand;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->user->organisation->update(['strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern', 'anredeform' => 'du']);
        $this->vorstand = Kategorie::where('name', 'Vorstand')->sole();
    }

    private function person(string $vorname, array $mehr = []): Kontakt
    {
        $k = Kontakt::factory()->create([
            'anrede' => 'frau', 'vorname' => $vorname, 'nachname' => 'Muster', 'email' => null, 'anredeform' => null,
            'strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH', ...$mehr,
        ]);
        $this->vorstand->kontakte()->attach($k);

        return $k;
    }

    private function daten(array $mehr = []): array
    {
        return ['auswahl' => "kategorie:{$this->vorstand->id}", 'betreff' => 'Einladung', 'text' => "{anrede}\n\nWir laden euch ein.", ...$mehr];
    }

    private function entwurf(array $mehr = []): Rundschreiben
    {
        $this->post('/rundschreiben', $this->daten($mehr))->assertSessionHasNoErrors();

        return Rundschreiben::latest('id')->first();
    }

    private function postBriefe(): array
    {
        return app(Versand::class)->postBriefe(Sendung::postOffen()->with(['kontakt', 'bezug'])->orderBy('id')->get());
    }

    public function test_a_group_gets_the_text_by_mail_or_post_and_only_once(): void
    {
        $anna = $this->person('Anna', ['email' => 'anna@example.org']);
        $berta = $this->person('Berta', ['anredeform' => 'sie']);
        $this->person('Clara', ['keine_post' => true]);
        Kontakt::factory()->create(['email' => 'fremd@example.org']);
        $r = $this->entwurf();

        $this->get("/rundschreiben/{$r->id}")->assertInertia(fn (AssertableInertia $p) => $p->component('rundschreiben/form')
            ->where('empfaenger.email', 1)->where('empfaenger.post', 1)->where('empfaenger.ohne.0.name', 'Muster Clara'));

        $this->post("/rundschreiben/{$r->id}/versenden")->assertSessionHas('status', fn ($s) => str_starts_with($s, '2 Rundschreiben vorbereitet: 1 per E-Mail, 1 per Post.') && str_contains($s, '1 ohne Adresse'));
        $this->post("/rundschreiben/{$r->id}/versenden")->assertSessionHas('fehler', 'Dieses Rundschreiben wurde schon versendet.');
        $this->assertSame([$anna->id => 'email', $berta->id => 'post'], Sendung::pluck('kanal', 'kontakt_id')->all());
        $this->assertSame(1, Protokoll::where('aktion', 'Rundschreiben versendet')->count());

        // The greeting follows the person; the mail carries the text without a PDF.
        $this->post('/versand/senden');
        Mail::assertSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('anna@example.org') && $m->attachments() === []
            && str_contains(implode(' ', $m->content()->with['absaetze']), 'Liebe Anna'));
        $this->assertSame('Sehr geehrte Frau Muster', $this->postBriefe()[0]['absaetze'][0]);

        $this->get("/rundschreiben/{$r->id}")->assertInertia(fn (AssertableInertia $p) => $p->component('rundschreiben/show')
            ->where('stand', ['E-Mail: Gesendet' => 1, 'Post: Druck offen' => 1]));
        $this->get("/kontakte/{$anna->id}/edit")->assertInertia(fn (AssertableInertia $p) => $p->where('verlauf', fn ($v) => collect($v)->contains('titel', 'Rundschreiben «Einladung» per E-Mail')));
        $this->get('/versand/'.Sendung::first()->id)->assertInertia(fn (AssertableInertia $p) => $p->where('sendung.beleg', "/rundschreiben/{$r->id}"));
    }

    public function test_a_household_shares_one_letter_but_two_texts_stay_apart(): void
    {
        $h = Haushalt::create(['name' => 'Familie Muster']);
        $this->person('Anna', ['haushalt_id' => $h->id]);
        $this->person('Beat', ['haushalt_id' => $h->id, 'anrede' => 'herr']);
        $eins = $this->entwurf();
        $zwei = $this->entwurf(['betreff' => 'Sommerfest']);
        $this->get("/rundschreiben/{$eins->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('empfaenger.post', 2)->where('empfaenger.couverts', 1));

        $this->post("/rundschreiben/{$eins->id}/versenden");
        $this->post("/rundschreiben/{$zwei->id}/versenden");
        $briefe = $this->postBriefe();

        $this->assertSame(['Einladung', 'Sommerfest'], array_column($briefe, 'betreff'));
        $this->assertSame(['Anna und Beat Muster', 'Gasse 1', '8000 Zürich'], $briefe[0]['empfaenger']);
        $this->assertSame('Liebe Anna, lieber Beat', $briefe[0]['absaetze'][0]);
    }

    public function test_translations_are_used_and_missing_ones_fall_back_to_german(): void
    {
        $this->person('Luc', ['sprache' => 'fr', 'anrede' => 'herr']);
        $this->person('Gina', ['sprache' => 'it']);
        $r = $this->entwurf(['uebersetzungen' => ['fr' => ['betreff' => 'Invitation', 'text' => "{anrede}\n\nNous vous invitons."]]]);
        $this->get("/rundschreiben/{$r->id}/vorschau")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->post("/rundschreiben/{$r->id}/versenden");
        $briefe = collect($this->postBriefe())->keyBy('betreff');

        $this->assertSame('Cher Luc,', $briefe['Invitation']['absaetze'][0]);
        $this->assertSame('Liebe Gina', $briefe['Einladung']['absaetze'][0]);
        $this->post('/rundschreiben', $this->daten(['uebersetzungen' => ['fr' => ['betreff' => '', 'text' => 'x']]]))->assertSessionHasErrors('uebersetzungen.fr.betreff');
    }

    public function test_unfilled_gaps_and_unknown_placeholders_stop_the_sending(): void
    {
        $this->person('Anna');
        $r = $this->entwurf(['text' => "{anrede}\n\nDatum: [Datum], {vornamme}, [freiwillig]"]);

        $this->post("/rundschreiben/{$r->id}/versenden")->assertSessionHas('fehler', 'Der Text ist noch nicht fertig. Ersetze zuerst: [Datum], {vornamme}.');
        $this->assertSame(0, Sendung::count());
        $this->assertNull($r->fresh()->versendet_am);
    }

    public function test_members_are_the_active_ones_and_an_empty_group_is_refused(): void
    {
        $aktiv = $this->person('Anna');
        $ehemalig = $this->person('Berta');
        Mitgliedschaft::factory()->create(['kontakt_id' => $aktiv->id, 'beginn' => today()->subYear(), 'ende' => null]);
        Mitgliedschaft::factory()->create(['kontakt_id' => $ehemalig->id, 'beginn' => today()->subYears(2), 'ende' => today()->subMonth()]);
        $r = $this->entwurf(['auswahl' => 'mitglieder']);
        $this->post("/rundschreiben/{$r->id}/versenden");
        $this->assertSame([$aktiv->id], Sendung::pluck('kontakt_id')->all());

        // A deleted category never turns into all members.
        $r = $this->entwurf();
        $this->vorstand->kontakte()->detach();
        $this->vorstand->delete();
        $this->get("/rundschreiben/{$r->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('rundschreiben.auswahl', '')->where('empfaenger', null));
        $this->post("/rundschreiben/{$r->id}/versenden")->assertSessionHas('fehler', fn ($s) => str_contains($s, 'niemand'));
        $this->assertNull($r->fresh()->versendet_am);
    }

    public function test_a_sent_one_is_locked_and_can_start_a_new_draft(): void
    {
        $this->person('Anna');
        $r = $this->entwurf();
        $this->put("/rundschreiben/{$r->id}", $this->daten(['betreff' => 'Einladung 2027']))->assertSessionHasNoErrors();
        $this->post("/rundschreiben/{$r->id}/versenden");

        $this->put("/rundschreiben/{$r->id}", $this->daten())->assertStatus(409);
        $this->delete("/rundschreiben/{$r->id}")->assertStatus(409);
        $this->get("/rundschreiben/neu?von={$r->id}")->assertInertia(fn (AssertableInertia $p) => $p->component('rundschreiben/form')
            ->where('rundschreiben.id', null)->where('rundschreiben.betreff', 'Einladung 2027'));
        $this->get('/rundschreiben')->assertInertia(fn (AssertableInertia $p) => $p->where('eintraege.data.0.anzahl', 1)->where('eintraege.data.0.versendet', true));

        $entwurf = $this->entwurf();
        $this->delete("/rundschreiben/{$entwurf->id}")->assertRedirect('/rundschreiben');
        $this->assertSame(1, Rundschreiben::count());
    }

    public function test_other_organisations_and_readers_have_no_access(): void
    {
        $r = $this->entwurf();
        $this->user->update(['rolle' => Rolle::Lesen]);
        $this->get('/rundschreiben')->assertForbidden();

        $andere = User::factory()->create(['organisation_id' => Organisation::factory()->create()->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($andere)->get("/rundschreiben/{$r->id}")->assertNotFound();
    }
}
