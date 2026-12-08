<?php

namespace Tests\Feature;

use App\Mail\BriefMail;
use App\Models\Beitragsrechnung;
use App\Models\Kontakt;
use App\Models\Spende;
use App\Models\User;
use App\Models\Vorlage;
use App\Services\Beitraege\Beitragslauf;
use App\Services\Verdankungen\Verdankungen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AnredeformTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->user->organisation->update(['iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern', 'email' => 'kasse@example.org']);
    }

    private function person(?string $form): Kontakt
    {
        return Kontakt::factory()->create(['typ' => 'person', 'anrede' => 'frau', 'vorname' => 'Anna', 'nachname' => 'Muster', 'land' => 'CH', 'plz' => '3000', 'ort' => 'Bern', 'strasse' => 'Gasse 1', 'anredeform' => $form])->fresh();
    }

    private function rechnungstext(Kontakt $k): string
    {
        $r = Beitragsrechnung::factory()->create(['kontakt_id' => $k->id]);

        return implode("\n", app(Beitragslauf::class)->brief($r, 'beitragsrechnung')['absaetze']);
    }

    public function test_letters_follow_the_contact_and_otherwise_the_organisation(): void
    {
        $this->assertStringContainsString('Liebe Anna', $this->rechnungstext($this->person(null)));
        $sie = $this->rechnungstext($this->person('sie'));
        $this->assertStringContainsString('Sehr geehrte Frau Muster', $sie);
        $this->assertStringContainsString('beträgt Ihr Beitrag', $sie);

        $this->user->organisation->update(['anredeform' => 'sie']);
        $this->assertStringContainsString('Ihr Beitrag', $this->rechnungstext($this->person(null)));
        $this->assertStringContainsString('dein Beitrag', $this->rechnungstext($this->person('du')));
    }

    public function test_the_thank_you_letter_and_the_mail_sentence_use_the_same_form(): void
    {
        $k = $this->person('sie');
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 5000, 'datum' => '2026-03-01', 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);
        $dienst = app(Verdankungen::class);

        $brief = $dienst->brief($dienst->entwurf($k));

        $this->assertStringContainsString('Ihre Spende von CHF 50.00', implode(' ', $brief['absaetze']));
        $this->assertStringNotContainsString('deine', implode(' ', $brief['absaetze']).$brief['betreff']);
    }

    public function test_each_form_has_its_own_template_and_reset(): void
    {
        $this->put('/vorlagen/beitragsrechnung', ['form' => 'sie', 'betreff' => 'Beitrag {jahr}', 'text' => "{anrede}\n\nEigene Sie-Fassung.", 'mail_zusatz' => 'Im Anhang finden Sie die Rechnung.'])
            ->assertSessionHasNoErrors();

        $this->assertStringContainsString('Eigene Sie-Fassung.', $this->rechnungstext($this->person('sie')));
        $this->assertStringContainsString('Herzlichen Dank, dass du', $this->rechnungstext($this->person('du')));
        $this->assertSame(['sie'], Vorlage::pluck('form')->all());

        $this->get('/vorlagen/beitragsrechnung?form=du')->assertInertia(fn ($p) => $p->where('form', 'du')->where('angepassteFassungen', ['de-sie']));
        $this->get('/vorlagen/beitragsrechnung?form=sie')->assertInertia(fn ($p) => $p->where('vorlage.text', "{anrede}\n\nEigene Sie-Fassung."));

        $this->delete('/vorlagen/beitragsrechnung?form=du');
        $this->assertSame(1, Vorlage::count());
        $this->delete('/vorlagen/beitragsrechnung?form=sie');
        $this->assertSame(0, Vorlage::count());
    }

    public function test_the_mail_of_a_sie_contact_has_no_du(): void
    {
        $k = $this->person('sie');
        $k->update(['email' => 'anna@example.org']);
        Beitragsrechnung::factory()->create(['kontakt_id' => $k->id]);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $this->post('/versand/senden');

        Mail::assertSent(BriefMail::class, function (BriefMail $m) {
            $m->assertSeeInText('Sie können den QR-Code');
            $m->assertDontSeeInText(' du ');
            $m->assertDontSeeInText('dein');

            return true;
        });
    }

    public function test_contact_and_organisation_store_the_choice(): void
    {
        $k = $this->person(null);
        $this->put("/kontakte/{$k->id}", [...$k->only(Kontakt::FELDER), 'geburtsdatum' => null, 'anredeform' => 'sie'])->assertSessionHasNoErrors();
        $this->assertSame('sie', $k->fresh()->anredeform);
        $this->put("/kontakte/{$k->id}", [...$k->fresh()->only(Kontakt::FELDER), 'geburtsdatum' => null, 'anredeform' => 'ihr'])->assertSessionHasErrors('anredeform');

        $o = $this->user->organisation;
        $this->put('/organisation', [...$o->only(['name', 'land']), 'anredeform' => 'sie'])->assertSessionHasNoErrors();
        $this->assertSame('sie', $o->fresh()->anredeform);
    }

    private function erinnerung(Kontakt $k, int $stufe): array
    {
        $r = Beitragsrechnung::factory()->create(['kontakt_id' => $k->id, 'mahnstufe' => $stufe, 'gemahnt_am' => today()]);

        return app(Beitragslauf::class)->brief($r, 'mahnung');
    }

    public function test_the_second_reminder_has_its_own_text_and_falls_back_to_an_adapted_first(): void
    {
        $k = $this->person('sie');
        $this->assertStringContainsString('Vielleicht ist es untergegangen', implode(' ', $this->erinnerung($k, 1)['absaetze']));
        $zweite = $this->erinnerung($k, 2);
        $this->assertSame('mahnung_2', $zweite['art']);
        $this->assertStringContainsString('Zweite Erinnerung', $zweite['betreff']);
        $this->assertStringContainsString('trotz unserer Erinnerung', implode(' ', $zweite['absaetze']));
        $this->assertStringContainsString('Ihr Mitgliederbeitrag', implode(' ', $zweite['absaetze']));

        // Only the first reminder adapted: its wording also serves the second.
        $this->put('/vorlagen/mahnung', ['form' => 'sie', 'betreff' => 'Erinnerung {stufe}', 'text' => "{anrede}\n\nEigener Ton."])->assertSessionHasNoErrors();
        $this->assertSame('Erinnerung 2', $this->erinnerung($k, 2)['betreff']);

        $this->put('/vorlagen/mahnung_2', ['form' => 'sie', 'betreff' => 'Letzte Erinnerung', 'text' => "{anrede}\n\nNoch strenger."])->assertSessionHasNoErrors();
        $this->assertSame('Letzte Erinnerung', $this->erinnerung($k, 3)['betreff']);
        $this->assertSame('Erinnerung 1', $this->erinnerung($k, 1)['betreff']);
    }
}
