<?php

namespace Tests\Feature;

use App\Models\Beitragsrechnung;
use App\Models\Kontakt;
use App\Models\Spende;
use App\Models\User;
use App\Models\Vorlage;
use App\Services\Beitraege\Beitragslauf;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use App\Services\Verdankungen\Verdankungen;
use App\Support\Folgeseiten;
use App\Support\StandardVorlagen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BriefspracheTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->user->organisation->update(['iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern']);
    }

    private function person(string $sprache, ?string $form, string $anrede = 'frau'): Kontakt
    {
        return Kontakt::factory()->create(['typ' => 'person', 'anrede' => $anrede, 'vorname' => 'Anna', 'nachname' => 'Muster', 'land' => 'CH', 'plz' => '3000', 'ort' => 'Bern', 'strasse' => 'Gasse 1', 'sprache' => $sprache, 'anredeform' => $form])->fresh();
    }

    private function rechnung(Kontakt $k): array
    {
        return app(Beitragslauf::class)->brief(Beitragsrechnung::factory()->create(['kontakt_id' => $k->id]), 'beitragsrechnung');
    }

    public function test_letters_are_written_in_the_language_and_form_of_the_contact(): void
    {
        $fr = $this->rechnung($this->person('fr', 'sie'));
        $this->assertSame('Madame,', $fr['absaetze'][0]);
        $this->assertStringContainsString('votre cotisation', implode(' ', $fr['absaetze']));
        $this->assertStringContainsString('application bancaire', $fr['mail_zusatz']);
        $this->assertSame('fr', $fr['sprache']);
        $this->assertSame('Madame', $fr['empfaenger'][0]);

        $it = $this->rechnung($this->person('it', 'du', 'herr'));
        $this->assertSame('Caro Anna,', $it['absaetze'][0]);
        $this->assertSame('Signor', $it['empfaenger'][0]);
        $this->assertStringContainsString('la tua quota', implode(' ', $it['absaetze']));

        $lei = $this->rechnung($this->person('it', 'sie'));
        $this->assertSame('Gentile signora Muster,', $lei['absaetze'][0]);
        $this->assertStringContainsString('la Sua quota', implode(' ', $lei['absaetze']));

        // Languages without texts get German.
        $en = $this->rechnung($this->person('en', null));
        $this->assertSame('Liebe Anna', $en['absaetze'][0]);
        $this->assertSame('de', $en['sprache']);
    }

    public function test_receipts_and_thank_you_letters_translate_the_fixed_parts(): void
    {
        $k = $this->person('fr', 'sie');
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 5000, 'datum' => '2026-03-01', 'zahlungsart' => 'bank', 'herkunft' => 'manuell', 'zweck' => 'Orgel']);
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 2000, 'datum' => '2026-04-01', 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);

        $dienst = app(Verdankungen::class);
        $dank = $dienst->brief($dienst->entwurf($k));
        $this->assertStringContainsString('vos 2 dons d’un total de CHF 70.00', implode(' ', $dank['absaetze']));
        $this->assertStringContainsString('<th>Libéralité</th>', $dank['zusatz']);
        $this->assertStringContainsString('Don, Orgel', $dank['zusatz']);

        $lauf = app(Bescheinigungslauf::class);
        $b = $lauf->erstelle(2026)->first();
        $brief = $lauf->brief($b);
        $this->assertSame('Attestation de dons 2026', $brief['betreff']);
        $this->assertStringContainsString('Total 2026', $brief['zusatz']);
        $this->assertStringContainsString('Attestation n° '.$b->nummer, $brief['zusatz']);
        $this->assertStringContainsString('Aucune contrepartie', $brief['zusatz']);
    }

    public function test_templates_are_edited_per_language_and_form(): void
    {
        $this->get('/vorlagen/beitragsrechnung?sprache=it&form=sie')->assertInertia(fn ($p) => $p->where('sprache', 'it')->where('form', 'sie')
            ->where('vorlage.betreff', StandardVorlagen::text('beitragsrechnung', 'it', 'sie')['betreff']));
        $this->put('/vorlagen/beitragsrechnung', ['sprache' => 'fr', 'form' => 'du', 'betreff' => 'Cotisation', 'text' => "{anrede_du}\n\nTexte propre."])->assertSessionHasNoErrors();

        $this->assertSame(['fr-du'], Vorlage::get()->map(fn ($v) => "{$v->sprache}-{$v->form}")->all());
        $this->assertStringContainsString('Texte propre.', implode(' ', $this->rechnung($this->person('fr', 'du'))['absaetze']));
        $this->assertStringContainsString('Merci de soutenir', implode(' ', $this->rechnung($this->person('fr', 'sie'))['absaetze']));

        $this->post('/vorlagen/beitragsrechnung/vorschau', ['sprache' => 'it', 'form' => 'sie', 'betreff' => 'Quota', 'text' => '{anrede}'])->assertOk();
        $this->delete('/vorlagen/beitragsrechnung?sprache=de&form=du');
        $this->assertSame(1, Vorlage::count());
        $this->delete('/vorlagen/beitragsrechnung?sprache=fr&form=du');
        $this->assertSame(0, Vorlage::count());
    }

    public function test_every_language_and_form_has_all_texts(): void
    {
        foreach (array_keys(StandardVorlagen::SPRACHEN) as $sprache) {
            foreach (['du', 'sie'] as $form) {
                foreach (array_keys(StandardVorlagen::ARTEN) as $art) {
                    $t = StandardVorlagen::text($art, $sprache, $form);
                    $this->assertNotSame('', $t['betreff'], "{$sprache} {$form} {$art}");
                    $this->assertStringStartsWith($form === 'sie' ? '{anrede}' : '{anrede_du}', $t['text'], "{$sprache} {$form} {$art}");
                }
            }
        }
    }

    public function test_continuation_pages_are_counted_in_the_letter_language(): void
    {
        $anfaenge = [1 => ['text' => 'Anna Muster', 'format' => 'Page :seite sur :total'], 3 => 'Beat Beispiel'];

        $this->assertSame('Anna Muster · Page 2 sur 2', Folgeseiten::kopfzeile($anfaenge, 2, 4));
        $this->assertSame('Beat Beispiel · Seite 2 von 2', Folgeseiten::kopfzeile($anfaenge, 4, 4));
    }
}
