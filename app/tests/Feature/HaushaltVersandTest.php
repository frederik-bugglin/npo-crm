<?php

namespace Tests\Feature;

use App\Models\Beitragsrechnung;
use App\Models\Haushalt;
use App\Models\Kontakt;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\User;
use App\Services\Versand\Versand;
use App\Support\PdfTeile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class HaushaltVersandTest extends TestCase
{
    use RefreshDatabase;

    private Haushalt $haushalt;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->organisation->update(['iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern', 'anredeform' => 'du']);
        $this->haushalt = Haushalt::create(['name' => 'Familie Muster']);
    }

    private function person(string $vorname, string $nachname, string $anrede, array $mehr = []): Kontakt
    {
        return Kontakt::factory()->create([
            'anrede' => $anrede, 'vorname' => $vorname, 'nachname' => $nachname, 'email' => null, 'anredeform' => null,
            'strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH', 'haushalt_id' => $this->haushalt->id, ...$mehr,
        ]);
    }

    private function spende(Kontakt $k, int $rappen, string $datum): void
    {
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => $rappen, 'datum' => $datum, 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);
    }

    private function postBriefe(): array
    {
        return app(Versand::class)->postBriefe(Sendung::postOffen()->with(['kontakt', 'bezug'])->orderBy('id')->get());
    }

    public function test_a_household_at_one_address_gets_one_thank_you_letter(): void
    {
        $anna = $this->person('Anna', 'Muster', 'frau');
        $beat = $this->person('Beat', 'Muster', 'herr');
        $this->spende($anna, 5000, '2026-03-01');
        $this->spende($beat, 2000, '2026-04-15');
        $this->spende($anna, 1000, '2026-05-01');

        $this->post('/verdankungen/versenden');
        $this->assertSame(2, Sendung::postOffen()->count());

        $briefe = $this->postBriefe();
        $this->assertCount(1, $briefe);
        $brief = $briefe[0];
        $this->assertSame('dankesbrief_haushalt', $brief['art']);
        $this->assertSame(['Anna und Beat Muster', 'Gasse 1', '8000 Zürich'], $brief['empfaenger']);
        $this->assertSame('Liebe Anna, lieber Beat', $brief['absaetze'][0]);
        $this->assertStringContainsString('eure 3 Spenden von insgesamt CHF 80.00', implode(' ', $brief['absaetze']));
        $this->assertStringContainsString('(Anna)', $brief['zusatz']);
        $this->assertStringContainsString('(Beat)', $brief['zusatz']);

        $ids = Sendung::pluck('id')->all();
        $pdf = $this->get('/versand/druck-pdf?'.http_build_query(['ids' => $ids]))->assertOk();
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf->getContent()));

        // Both people count as thanked once the shared letter is printed.
        $this->post('/versand/gedruckt', ['ids' => $ids]);
        $this->assertSame(['verschickt'], Spende::pluck('dank_status')->unique()->values()->all());
    }

    public function test_mail_stays_personal_and_a_different_address_gets_its_own_letter(): void
    {
        $anna = $this->person('Anna', 'Muster', 'frau');
        $beat = $this->person('Beat', 'Muster', 'herr', ['email' => 'beat@example.org']);
        $carla = $this->person('Carla', 'Muster', 'frau', ['strasse' => 'Weg 9']);
        foreach ([$anna, $beat, $carla] as $k) {
            $this->spende($k, 5000, '2026-03-01');
        }

        $this->post('/verdankungen/versenden');

        $this->assertSame('email', Sendung::where('kontakt_id', $beat->id)->value('kanal'));
        $briefe = $this->postBriefe();
        $this->assertSame(['dankesbrief', 'dankesbrief'], array_column($briefe, 'art'));
        $this->assertSame(['Frau', 'Anna Muster', 'Gasse 1', '8000 Zürich'], $briefe[0]['empfaenger']);
        $this->assertSame(['Frau', 'Carla Muster', 'Weg 9', '8000 Zürich'], $briefe[1]['empfaenger']);
    }

    public function test_different_languages_get_separate_letters_in_one_envelope(): void
    {
        $anna = $this->person('Anna', 'Muster', 'frau');
        $luc = $this->person('Luc', 'Muster', 'herr', ['sprache' => 'fr']);
        $this->spende($anna, 5000, '2026-03-01');
        $this->spende($luc, 5000, '2026-03-01');

        $this->post('/verdankungen/versenden');
        $briefe = $this->postBriefe();

        $this->assertSame(['dankesbrief', 'dankesbrief'], array_column($briefe, 'art'));
        $this->assertSame('Anna und Luc Muster', $briefe[0]['empfaenger'][0]);
        $this->assertSame('Luc Muster', $briefe[1]['empfaenger'][1]);
    }

    public function test_invoices_stay_personal_but_go_into_one_envelope(): void
    {
        $anna = $this->person('Anna', 'Muster', 'frau');
        $beat = $this->person('Beat', 'Keller', 'herr');
        $carl = $this->person('Carl', 'Lang', 'herr', ['haushalt_id' => null]);
        foreach ([$anna, $beat, $carl] as $k) {
            Beitragsrechnung::factory()->create(['kontakt_id' => $k->id]);
        }
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $id = fn (Kontakt $k) => Sendung::where('kontakt_id', $k->id)->value('id');

        // By name Keller, Lang, Muster; Muster moves up next to Keller because they share the envelope.
        $this->get('/versand')->assertInertia(fn (AssertableInertia $p) => $p->where('druck_stapel', [[$id($beat), $id($anna), $id($carl)]]));

        $briefe = app(Versand::class)->postBriefe(Sendung::whereIn('id', [$id($beat), $id($anna), $id($carl)])->with(['kontakt', 'bezug'])->get()
            ->sortBy(fn ($s) => array_search($s->id, [$id($beat), $id($anna), $id($carl)]))->values());
        $this->assertCount(3, $briefe);
        $this->assertSame(['Beat Keller und Anna Muster', 'Gasse 1', '8000 Zürich'], $briefe[0]['empfaenger']);
        $this->assertSame('Anna Muster', $briefe[1]['empfaenger'][1]);
        $this->assertNotEmpty($briefe[1]['zahlteil']);
    }

    public function test_a_batch_never_splits_an_envelope(): void
    {
        $gruppen = collect(range(1, PdfTeile::groesse() - 1))->map(fn ($i) => [$i])->push([1000, 1001]);

        $teile = PdfTeile::stapel($gruppen);

        $this->assertCount(2, $teile);
        $this->assertSame([1000, 1001], $teile[1]);
    }

    public function test_household_template_is_listed_and_previewed(): void
    {
        $this->get('/vorlagen')->assertInertia(fn (AssertableInertia $p) => $p->where('arten', fn ($arten) => collect($arten)->contains('art', 'dankesbrief_haushalt')));
        $this->get('/vorlagen/dankesbrief_haushalt?form=du')->assertOk();
        $this->post('/vorlagen/dankesbrief_haushalt/vorschau', ['betreff' => 'Danke', 'text' => "{anrede_du}\n\n{spenden_text}", 'form' => 'du'])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
