<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Mail\BriefMail;
use App\Models\Anrede;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Organisation;
use App\Models\SelbstpflegeAnfrage;
use App\Models\Sendung;
use App\Models\User;
use App\Services\Selbstpflege\Selbstpflege;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SelbstpflegeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mitgliedschaftstyp $typ;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01');
        Mail::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->typ = Mitgliedschaftstyp::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function mitglied(array $werte = []): Kontakt
    {
        $k = Kontakt::factory()->create(['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster', 'strasse' => 'Weg 1', 'plz' => '3000', 'ort' => 'Bern', 'land' => 'CH', 'email' => 'anna@example.org', ...$werte]);
        Mitgliedschaft::factory()->create(['kontakt_id' => $k->id, 'mitgliedschaftstyp_id' => $this->typ->id, 'beginn' => '2020-01-01']);

        return $k;
    }

    private function starten(): void
    {
        $this->post('/selbstpflege/starten', ['titel' => 'Angaben prüfen 2026', 'frist' => '2026-12-21', 'auswahl' => 'mitglieder'])->assertSessionHasNoErrors();
    }

    private function anfrage(Kontakt $k): SelbstpflegeAnfrage
    {
        return SelbstpflegeAnfrage::where('kontakt_id', $k->id)->sole();
    }

    public function test_round_creates_one_request_per_reachable_member_and_queues_mail_or_letter(): void
    {
        $mail = $this->mitglied();
        $brief = $this->mitglied(['email' => null]);
        $this->mitglied(['email' => null, 'strasse' => null, 'postfach' => null, 'plz' => null, 'ort' => null]);
        Kontakt::factory()->create(['email' => 'kein-mitglied@example.org']);

        $this->starten();

        $this->assertSame(2, SelbstpflegeAnfrage::count());
        $this->assertSame(['email', 'post'], Sendung::where('art', 'selbstpflege')->orderBy('kanal')->pluck('kanal')->all());
        $a = $this->anfrage($mail);
        $this->assertSame(40, strlen($a->token));
        $this->assertNotSame($a->token, $a->getRawOriginal('token'));
        $this->assertSame('2027-01-20', $a->runde->gueltig_bis->format('Y-m-d'));
        $this->assertNotNull($this->anfrage($brief));
    }

    public function test_mail_carries_the_link_without_attachment_and_letter_has_qr_and_code(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $this->post('/versand/senden');
        $a = $this->anfrage($k);

        Mail::assertSent(BriefMail::class, function (BriefMail $m) use ($a) {
            $text = view('mail.brief', $m->content()->with)->render();

            return str_contains($text, $a->link()) && $m->attachments() === [];
        });

        $brief = app(Selbstpflege::class)->brief($a);
        $this->assertNotContains($a->link(), $brief['absaetze']);
        $this->assertStringContainsString('data:image/png;base64', $brief['zusatz']);
        $this->assertStringContainsString(substr($a->code, 0, 4), $brief['zusatz']);
        $this->get("/selbstpflege/{$a->id}/vorschau")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_member_sees_own_details_without_login_and_link_is_not_leaked(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $a = $this->anfrage($k);
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $this->get('/p/'.$a->token)
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (AssertableInertia $p) => $p->component('selbstpflege/oeffentlich')
                ->where('werte.nachname', 'Muster')->where('werte.ort', 'Bern')->missing('werte.notiz')->missing('werte.geburtsdatum'));

        $this->assertNotNull($a->fresh()->geoeffnet_am);
        $this->get('/p/falsch')->assertInertia(fn (AssertableInertia $p) => $p->component('selbstpflege/ungueltig')->where('grund', 'unbekannt'));
    }

    public function test_the_public_page_lists_the_organisations_salutations_in_the_members_language(): void
    {
        $familie = Anrede::create(['name' => 'Familie', 'texte' => ['fr' => ['anschrift' => 'Famille']]]);
        Anrede::create(['name' => 'Ohne Text', 'texte' => []]);
        $k = $this->mitglied(['sprache' => 'fr']);
        $this->starten();
        $a = $this->anfrage($k);
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $this->get('/p/'.$a->token)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('texte.anreden.frau', 'Madame')->where('texte.anreden.divers', 'Sans civilité')
            ->where("texte.anreden.{$familie->schluessel}", 'Famille')->has('texte.anreden', 5));
    }

    public function test_letter_code_opens_the_page_in_any_spelling(): void
    {
        $k = $this->mitglied(['email' => null]);
        $this->starten();
        $a = $this->anfrage($k);
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $code = strtolower(substr($a->code, 0, 4)).' '.substr($a->code, 4);
        $this->post('/pruefen', ['code' => $code])->assertRedirect('/p/'.$a->token);
        $this->post('/pruefen', ['code' => 'XXXX XXXX'])->assertSessionHasErrors('code');
    }

    public function test_changes_are_suggestions_until_accepted(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $a = $this->anfrage($k);
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $this->post('/p/'.$a->token, [...$k->only(Selbstpflege::felder($k)), 'strasse' => 'Neuweg 5', 'email' => 'Anna.Neu@Example.org', 'nachricht' => ''])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'danke');

        $this->assertSame('Weg 1', $k->fresh()->strasse);
        $a = $a->fresh();
        $this->assertSame('eingereicht', $a->status);
        $this->assertSame(['strasse' => ['Weg 1', 'Neuweg 5'], 'email' => ['anna@example.org', 'anna.neu@example.org']], $a->aenderungen);

        $this->actingAs($this->user)->post("/selbstpflege/{$a->id}/uebernehmen", ['felder' => ['strasse'], 'version' => $a->version()])->assertSessionHas('status');
        $k = $k->fresh();
        $this->assertSame(['Neuweg 5', 'anna@example.org'], [$k->strasse, $k->email]);
        $this->assertSame('uebernommen', $a->fresh()->status);
        $this->assertDatabaseHas('protokoll', ['aktion' => 'Selbstpflege übernommen']);
    }

    public function test_all_is_correct_confirms_without_review(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $a = $this->anfrage($k);
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $this->post('/p/'.$a->token, ['alles_stimmt' => true])->assertRedirect('/p/'.$a->token)->assertSessionHas('status', 'danke');
        $this->get('/p/'.$a->token)->assertInertia(fn (AssertableInertia $p) => $p->where('status', 'danke'));

        $this->assertSame(['bestaetigt', null], [$a->fresh()->status, $a->fresh()->aenderungen]);
    }

    public function test_conflicting_edits_are_shown_and_skipped_by_bulk_accept(): void
    {
        $k = $this->mitglied();
        $ohneKonflikt = $this->mitglied(['nachname' => 'Beispiel', 'email' => 'b@example.org']);
        $this->starten();
        $svc = app(Selbstpflege::class);
        $a = $this->anfrage($k);
        $b = $this->anfrage($ohneKonflikt);
        $svc->einreichen($a, [...$k->only(Selbstpflege::felder($k)), 'ort' => 'Thun'], null);
        $svc->einreichen($b, [...$ohneKonflikt->only(Selbstpflege::felder($ohneKonflikt)), 'ort' => 'Biel'], null);
        // Meanwhile the treasurer corrected the town herself.
        $k->update(['ort' => 'Spiez']);

        $this->get('/selbstpflege')->assertInertia(fn (AssertableInertia $p) => $p->component('selbstpflege/index')
            ->where('pruefen.0.aenderungen.0.aktuell', 'Spiez'));

        $versionen = [$a->id => $a->fresh()->version(), $b->id => $b->fresh()->version()];
        $this->post('/selbstpflege/alle-uebernehmen', ['versionen' => $versionen])->assertSessionHas('status', fn ($s) => str_starts_with($s, '1 Änderungen übernommen'));
        $this->assertSame(['Spiez', 'Biel'], [$k->fresh()->ort, $ohneKonflikt->fresh()->ort]);
        $this->assertSame('eingereicht', $a->fresh()->status);
    }

    public function test_rejected_and_expired_links_cannot_be_used(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $a = $this->anfrage($k);
        app(Selbstpflege::class)->einreichen($a, ['nachname' => 'Muster', 'ort' => 'Thun', 'land' => 'CH'], null);
        $this->post("/selbstpflege/{$a->id}/ablehnen");
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $this->get('/p/'.$a->token)->assertInertia(fn (AssertableInertia $p) => $p->where('grund', 'erledigt'));
        $this->post('/p/'.$a->token, ['alles_stimmt' => true])->assertNotFound();

        $offen = $this->mitglied(['email' => 'c@example.org']);
        $this->actingAs($this->user);
        $this->post('/selbstpflege/starten', ['titel' => 'Zweite', 'frist' => '2026-12-10', 'auswahl' => 'mitglieder']);
        $neu = SelbstpflegeAnfrage::where('kontakt_id', $offen->id)->latest('id')->first();
        auth()->logout();
        Organisation::setzeAktuelle(null);
        $this->travelTo('2027-01-10');
        $this->get('/p/'.$neu->token)->assertInertia(fn (AssertableInertia $p) => $p->where('grund', 'abgelaufen'));
    }

    public function test_public_form_validates_like_the_contact_form(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $a = $this->anfrage($k);
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $this->post('/p/'.$a->token, ['nachname' => '', 'plz' => '12', 'land' => 'CH', 'email' => 'kaputt'])
            ->assertSessionHasErrors(['nachname', 'plz', 'email']);
        $this->assertSame('offen', $a->fresh()->status);
    }

    public function test_requests_of_other_organisations_are_not_reachable_in_the_admin(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $a = $this->anfrage($k);

        $this->actingAs($this->fremderBenutzer())->get("/selbstpflege/{$a->id}/vorschau")->assertNotFound();
        $this->post("/selbstpflege/{$a->id}/ablehnen")->assertNotFound();
    }

    public function test_read_only_role_cannot_start_a_round(): void
    {
        $leser = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);

        $this->actingAs($leser)->post('/selbstpflege/starten', ['titel' => 'X', 'frist' => '2026-12-21', 'auswahl' => 'mitglieder'])->assertForbidden();
    }

    public function test_a_second_round_skips_contacts_with_a_running_request(): void
    {
        $this->mitglied();
        $this->starten();
        $neu = $this->mitglied(['email' => 'neu@example.org']);

        $this->post('/selbstpflege/starten', ['titel' => 'Nachzügler', 'frist' => '2026-12-21', 'auswahl' => 'mitglieder']);

        $this->assertSame(2, SelbstpflegeAnfrage::count());
        $this->assertSame(1, SelbstpflegeAnfrage::where('kontakt_id', $neu->id)->count());
        $this->get('/selbstpflege')->assertInertia(fn (AssertableInertia $p) => $p->where('empfaenger.laufend', 2)->where('empfaenger.erreichbar', 0));
    }

    public function test_accepting_fails_when_the_member_sent_again_meanwhile(): void
    {
        $k = $this->mitglied();
        $this->starten();
        $svc = app(Selbstpflege::class);
        $a = $this->anfrage($k);
        $svc->einreichen($a, [...$k->only(Selbstpflege::felder($k)), 'ort' => 'Thun'], null);
        $gesehen = $a->fresh()->version();
        $this->travel(1)->minutes();
        $svc->einreichen($a->fresh(), [...$k->only(Selbstpflege::felder($k)), 'ort' => 'Irgendwo'], null);

        $this->post("/selbstpflege/{$a->id}/uebernehmen", ['version' => $gesehen])->assertSessionHas('fehler');
        $this->post('/selbstpflege/alle-uebernehmen', ['versionen' => [$a->id => $gesehen]]);

        $this->assertSame(['Bern', 'eingereicht'], [$k->fresh()->ort, $a->fresh()->status]);
    }

    public function test_an_address_from_the_member_clears_the_mark_and_sends_bounced_letters_by_mail_again(): void
    {
        $k = $this->mitglied(['email' => 'alt@example.org', 'email_ungueltig' => true]);
        $this->starten();
        $a = $this->anfrage($k);
        $zurueck = Sendung::create(['kontakt_id' => $k->id, 'art' => 'selbstpflege', 'bezug_typ' => $a->getMorphClass(), 'bezug_id' => $a->id, 'kanal' => 'post', 'status' => 'wartend', 'fehler' => 'E-Mail kam zurück, deshalb per Post.']);
        auth()->logout();
        Organisation::setzeAktuelle(null);
        $this->post('/p/'.$a->token, [...$k->only(Selbstpflege::felder($k)), 'email' => 'neu@example.org', 'nachricht' => ''])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->post("/selbstpflege/{$a->id}/uebernehmen", ['version' => $a->fresh()->version()])->assertSessionHas('status');

        $this->assertFalse($k->fresh()->email_ungueltig);
        $this->assertSame(['email', 'wartend', null], [$zurueck->fresh()->kanal, $zurueck->fresh()->status, $zurueck->fresh()->fehler]);
    }

    public function test_public_pages_speak_the_language_and_form_of_the_member(): void
    {
        $fr = $this->mitglied(['sprache' => 'fr', 'anredeform' => 'sie', 'email' => 'fr@example.org']);
        $it = $this->mitglied(['sprache' => 'it', 'anredeform' => 'du', 'email' => 'it@example.org']);
        $de = $this->mitglied(['email' => 'de@example.org']);
        $this->starten();

        $this->get('/p/'.$this->anfrage($fr)->token)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('texte.frage', 'Vos coordonnées sont-elles à jour ?')
            ->where('texte.felder.plz', 'NPA')
            ->where('texte.laender.CH', 'Suisse')
            ->where('texte.danke_text', fn ($t) => str_contains($t, '21.12.2026') && str_contains($t, $this->user->organisation->name)));
        $this->get('/p/'.$this->anfrage($it)->token)->assertInertia(fn (AssertableInertia $p) => $p->where('texte.frage', 'I tuoi dati sono ancora corretti?'));
        $this->get('/p/'.$this->anfrage($de)->token)->assertInertia(fn (AssertableInertia $p) => $p->where('texte.frage', 'Stimmen deine Angaben noch?'));

        // Validation messages follow the member's language.
        $a = $this->anfrage($fr);
        $this->post('/p/'.$a->token, [...$fr->only(Selbstpflege::felder($fr)), 'plz' => '12', 'email' => 'kaputt'])
            ->assertSessionHasErrors(['plz' => 'Dans ce pays, le NPA compte 4 chiffres.', 'email' => 'Veuillez saisir une adresse e-mail valide, p. ex. nom@exemple.ch.']);
    }

    public function test_pages_without_a_known_member_follow_the_browser(): void
    {
        $this->get('/pruefen', ['Accept-Language' => 'it-CH,it;q=0.9'])->assertInertia(fn (AssertableInertia $p) => $p->where('texte.code_text', 'Inserisca il codice indicato nella lettera. È composto da otto caratteri.'));
        $this->get('/p/falsch', ['Accept-Language' => 'fr-CH'])->assertInertia(fn (AssertableInertia $p) => $p->where('texte.unbekannt_titel', 'Nous ne connaissons pas ce lien'));
        $this->post('/pruefen', ['code' => 'ZZZZ9999'], ['Accept-Language' => 'fr'])->assertSessionHasErrors(['code' => 'Nous ne connaissons pas ce code. Vérifiez l’orthographe dans la lettre.']);
        $this->get('/pruefen', ['Accept-Language' => 'en-US'])->assertInertia(fn (AssertableInertia $p) => $p->where('texte.titel', 'Angaben prüfen'));
    }
}
