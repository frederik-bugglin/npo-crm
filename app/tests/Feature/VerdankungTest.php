<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Mail\BriefMail;
use App\Models\Kontakt;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\User;
use App\Models\Verdankung;
use App\Services\Verdankungen\Verdankungen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class VerdankungTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function spende(Kontakt $k, int $rappen, string $datum = '2026-03-01', array $mehr = []): Spende
    {
        return Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => $rappen, 'datum' => $datum, 'zahlungsart' => 'bank', 'herkunft' => 'manuell', ...$mehr]);
    }

    private function gruppe(string $key): array
    {
        return app(Verdankungen::class)->offen()->where('gruppe', $key)->map(fn ($z) => $z['kontakt']->id)->values()->all();
    }

    public function test_open_donations_of_a_person_are_thanked_in_one_letter_and_marked_when_sent(): void
    {
        $k = Kontakt::factory()->create(['email' => 'anna@example.org']);
        $a = $this->spende($k, 5000, '2026-03-01', ['zweck' => 'Jugendlager']);
        $b = $this->spende($k, 2000, '2026-04-15');

        $this->post('/verdankungen/versenden')->assertSessionHas('status', fn ($s) => str_starts_with($s, '1 Dankesbriefe vorbereitet'));

        $v = Verdankung::sole();
        $this->assertSame([7000, 'brief'], [$v->betrag_rappen, $v->art]);
        $this->assertSame([$v->id, $v->id], [$a->fresh()->verdankung_id, $b->fresh()->verdankung_id]);
        // Not yet thanked until the letter actually went out.
        $this->assertSame('vorgeschlagen', $a->fresh()->dank_status);

        $this->post('/versand/senden');

        $this->assertSame(['verschickt', 'verschickt'], [$a->fresh()->dank_status, $b->fresh()->dank_status]);
        Mail::assertSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('anna@example.org'));
        $this->post('/verdankungen/versenden')->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Keine neuen'));
    }

    public function test_letter_names_a_single_donation_and_lists_several(): void
    {
        $einzeln = Kontakt::factory()->create(['email' => 'a@example.org']);
        $this->spende($einzeln, 5000, '2026-03-01');
        $mehrere = Kontakt::factory()->create(['email' => 'b@example.org']);
        $this->spende($mehrere, 5000, '2026-03-01', ['zweck' => 'Jugendlager']);
        $this->spende($mehrere, 2000, '2026-04-15');
        $dienst = app(Verdankungen::class);

        $brief = $dienst->brief($dienst->entwurf($einzeln));
        $this->assertStringContainsString('deine Spende von CHF 50.00 vom 01.03.2026', implode(' ', $brief['absaetze']));
        $this->assertArrayNotHasKey('zusatz', $brief);
        $this->assertNotContains('{zuwendungen}', $brief['absaetze']);

        $brief = $dienst->brief($dienst->entwurf($mehrere));
        $this->assertStringContainsString('deine 2 Spenden von insgesamt CHF 70.00', implode(' ', $brief['absaetze']));
        $this->assertStringContainsString('Jugendlager', $brief['zusatz']);
        $this->assertIsInt($brief['zusatz_nach']);

        $this->get("/verdankungen/{$mehrere->id}/vorschau")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_thresholds_split_small_letter_and_personal_thanks(): void
    {
        $this->user->organisation->update(['dank_ab_rappen' => 2000, 'dank_persoenlich_ab_rappen' => 100000]);
        $klein = Kontakt::factory()->create(['email' => 'k@example.org']);
        $normal = Kontakt::factory()->create(['email' => 'n@example.org']);
        $gross = Kontakt::factory()->create(['email' => 'g@example.org']);
        $niemand = Kontakt::factory()->create(['email' => null, 'strasse' => null, 'postfach' => null, 'plz' => null, 'ort' => null]);
        $this->spende($klein, 1000);
        $this->spende($normal, 5000);
        $this->spende($gross, 60000);
        $this->spende($gross, 40000);
        $this->spende($niemand, 5000);

        $this->assertSame([[$klein->id], [$normal->id], [$gross->id], [$niemand->id]], [
            $this->gruppe('klein'), $this->gruppe('brief'), $this->gruppe('persoenlich'), $this->gruppe('unerreichbar'),
        ]);

        $this->post('/verdankungen/versenden');
        $this->assertSame([$normal->id], Sendung::pluck('kontakt_id')->all());
    }

    public function test_personal_thanks_are_recorded_with_a_note(): void
    {
        $this->user->organisation->update(['dank_persoenlich_ab_rappen' => 100000]);
        $k = Kontakt::factory()->create();
        $s = $this->spende($k, 150000);

        $this->post("/verdankungen/{$k->id}/persoenlich", ['notiz' => 'Angerufen am 12.01.'])->assertSessionHas('status');

        $v = Verdankung::sole();
        $this->assertSame(['persoenlich', 'Angerufen am 12.01.', 'persoenlich'], [$v->art, $v->notiz, $s->fresh()->dank_status]);
        $this->assertSame(0, Sendung::count());
        $this->get('/verdankungen')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('verdankungen/index')->where('zuletzt.0.art', 'Persönlich')->where('zuletzt.0.notiz', 'Angerufen am 12.01.'));
    }

    public function test_a_personal_donor_can_still_get_a_letter_and_small_ones_can_be_skipped(): void
    {
        $this->user->organisation->update(['dank_ab_rappen' => 2000, 'dank_persoenlich_ab_rappen' => 100000]);
        $gross = Kontakt::factory()->create(['email' => 'g@example.org']);
        $klein = Kontakt::factory()->create(['email' => 'k@example.org']);
        $this->spende($gross, 150000);
        $s = $this->spende($klein, 500);

        $this->post('/verdankungen/versenden', ['kontakte' => [$gross->id]]);
        $this->assertSame([$gross->id], Sendung::pluck('kontakt_id')->all());

        $this->post('/verdankungen/kein-dank', ['gruppe' => 'klein'])->assertSessionHas('status', '1 Spenden als «kein Dank nötig» markiert.');
        $this->assertSame('nicht_noetig', $s->fresh()->dank_status);
        $this->assertSame([], app(Verdankungen::class)->offen()->all());
    }

    public function test_first_donation_is_recognised(): void
    {
        $neu = Kontakt::factory()->create(['email' => 'n@example.org']);
        $treu = Kontakt::factory()->create(['email' => 't@example.org']);
        $this->spende($neu, 5000);
        $this->spende($treu, 5000, '2025-03-01', ['dank_status' => 'verschickt']);
        $this->spende($treu, 5000);

        $offen = app(Verdankungen::class)->offen()->keyBy(fn ($z) => $z['kontakt']->id);

        $this->assertTrue($offen[$neu->id]['erste']);
        $this->assertFalse($offen[$treu->id]['erste']);
    }

    public function test_reversed_donations_and_other_organisations_are_left_out(): void
    {
        $k = Kontakt::factory()->create(['email' => 'a@example.org']);
        $this->spende($k, 5000, '2026-03-01', ['storniert_am' => '2026-03-05']);
        $this->assertSame([], app(Verdankungen::class)->offen()->all());

        $fremd = $this->fremderBenutzer();
        $andere = Kontakt::factory()->create(['email' => 'b@example.org']);
        $this->spende($andere, 5000);
        $this->actingAs($fremd)->post('/verdankungen/versenden', ['kontakte' => [$andere->id]]);
        $this->actingAs($fremd)->get("/verdankungen/{$andere->id}/vorschau")->assertNotFound();
        $this->assertSame(0, Verdankung::withoutGlobalScopes()->count());
    }

    public function test_thresholds_are_saved_in_francs(): void
    {
        $daten = ['name' => 'Musikverein', 'land' => 'CH'];
        $this->put('/organisation', [...$daten, 'dank_ab' => '20', 'dank_persoenlich_ab' => '1000'])->assertSessionHasNoErrors();
        $o = $this->user->organisation->fresh();
        $this->assertSame([2000, 100000], [$o->dank_ab_rappen, $o->dank_persoenlich_ab_rappen]);

        $this->put('/organisation', [...$daten, 'dank_ab' => '', 'dank_persoenlich_ab' => ''])->assertSessionHasNoErrors();
        $o = $o->fresh();
        $this->assertSame([0, null], [$o->dank_ab_rappen, $o->dank_persoenlich_ab_rappen]);
    }

    public function test_read_only_role_cannot_thank(): void
    {
        $leser = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]);

        $this->actingAs($leser)->post('/verdankungen/versenden')->assertForbidden();
    }

    public function test_an_unreachable_personal_donor_chosen_for_a_letter_keeps_the_donations_open(): void
    {
        $this->user->organisation->update(['dank_persoenlich_ab_rappen' => 100000]);
        $k = Kontakt::factory()->create(['email' => null, 'strasse' => null, 'plz' => null, 'ort' => null]);
        $this->spende($k, 200000);

        $this->post('/verdankungen/versenden', ['kontakte' => [$k->id]]);

        $this->assertSame(0, Verdankung::count());
        $this->assertSame(0, Sendung::count());
        $this->assertSame([$k->id], $this->gruppe('persoenlich'));
    }
}
