<?php

namespace Tests\Feature;

use App\Models\Bankbuchung;
use App\Models\Geschaeftsjahr;
use App\Models\Kassensturz;
use App\Models\Kontakt;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\Spende;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use App\Services\Verdankungen\Verdankungen;
use App\Services\Zahlungen\Zuordnung;
use App\Support\Betrag;
use App\Support\Referenz;
use App\Support\StandardVorlagen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

class RegionTest extends TestCase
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
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function euro(): Organisation
    {
        $o = $this->user->organisation;
        $o->update(['land' => 'DE', 'waehrung' => 'EUR', 'zahlenformat' => 'de']);

        return $o;
    }

    private function angaben(array $werte = []): array
    {
        $o = $this->user->organisation->fresh();

        return [...$o->only(['name', 'land', 'waehrung', 'zahlenformat']), 'mail_limit_stunde' => 100, ...$werte];
    }

    public function test_amounts_follow_the_number_format_of_the_organisation(): void
    {
        $this->assertSame("1'250.50", Betrag::formatiere(125050));
        $this->assertSame("CHF 1'250.50", Betrag::mitWaehrung(125050));
        $this->assertSame(125050, Betrag::lies("1'250.50"));
        $this->assertSame(125, Betrag::lies('1.25'));

        $this->euro();
        $this->assertSame('1.250,50', Betrag::formatiere(125050));
        $this->assertSame('EUR 1.250,50', Betrag::mitWaehrung(125050));
        $this->assertSame('-12,00', Betrag::formatiere(-1200));
        $this->assertSame(125050, Betrag::lies('1.250,50'));
        $this->assertSame(125000, Betrag::lies('1.250'));
        $this->assertSame(125, Betrag::lies('1,25'));
        $this->assertSame(125050, Betrag::lies('1,250.50'));
        $this->assertNull(Betrag::lies('12,345'));
        $this->assertNull(Betrag::lies('abc'));
    }

    public function test_pages_receive_the_region_and_the_settings_offer_currency_and_format(): void
    {
        $this->euro();

        $this->get('/organisation')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('region', ['waehrung' => 'EUR', 'zahlenformat' => 'de'])
            ->where('organisation.waehrung', 'EUR')
            ->where('organisation.zahlenformat', 'de')
            ->where('waehrungFest', false)
            ->has('waehrungen.EUR')
            ->has('zahlenformate.ch'));
    }

    public function test_thresholds_are_read_in_the_number_format_of_the_organisation(): void
    {
        $this->euro();

        $this->put('/organisation', $this->angaben(['dank_ab' => '1.000,00', 'dank_persoenlich_ab' => '2.500']))->assertSessionHasNoErrors();
        $o = $this->user->organisation->fresh();
        $this->assertSame(100000, $o->dank_ab_rappen);
        $this->assertSame(250000, $o->dank_persoenlich_ab_rappen);

        $this->put('/organisation', $this->angaben(['dank_ab' => 'zwanzig']))->assertSessionHasErrors('dank_ab');
        $this->put('/organisation', $this->angaben(['dank_ab' => '-5']))->assertSessionHasErrors('dank_ab');
    }

    public function test_the_currency_is_locked_once_amounts_exist(): void
    {
        $this->put('/organisation', $this->angaben(['waehrung' => 'EUR', 'zahlenformat' => 'de']))->assertSessionHasNoErrors();
        $this->assertSame('EUR', $this->user->organisation->fresh()->waehrung);

        Spende::create(['kontakt_id' => Kontakt::factory()->create()->id, 'betrag_rappen' => 5000, 'datum' => '2026-03-01', 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);

        $this->put('/organisation', $this->angaben(['waehrung' => 'CHF']))->assertSessionHasErrors('waehrung');
        $this->assertSame('EUR', $this->user->organisation->fresh()->waehrung);
        // The number format stays changeable.
        $this->put('/organisation', $this->angaben(['zahlenformat' => 'ch']))->assertSessionHasNoErrors();
        $this->assertSame('ch', $this->user->organisation->fresh()->zahlenformat);
    }

    public function test_a_euro_organisation_assigns_and_books_euro_credits_and_leaves_francs_for_review(): void
    {
        $this->euro();
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
        $kontakt = Kontakt::factory()->create();

        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug([
            ['betrag' => '50.00', 'waehrung' => 'EUR', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $kontakt->id)],
            ['betrag' => '30.00', 'waehrung' => 'CHF', 'ref' => 'F1'],
        ]))]);

        $this->assertSame(5000, (int) Spende::where('kontakt_id', $kontakt->id)->sum('betrag_rappen'));
        $franken = Bankbuchung::where('waehrung', 'CHF')->sole();
        $this->assertSame('Andere Währung (CHF).', $franken->hinweis);
        $this->assertSame(5000, app(Journal::class)->saldo(Konto::mitRolle('bank'), Geschaeftsjahr::orderBy('beginn')->first()));

        $this->expectExceptionMessage('in EUR von Hand');
        app(Zuordnung::class)->bestaetige($franken, $kontakt, ['spende' => 3000]);
    }

    public function test_letters_and_the_cash_count_use_the_currency_of_the_organisation(): void
    {
        $this->euro();

        $this->assertContains(1, Kassensturz::stueckelung());
        $this->assertNotContains(100000, Kassensturz::stueckelung());

        $k = Kontakt::factory()->create(['email' => 'a@example.org']);
        foreach ([[100000, '2026-03-01'], [2050, '2026-04-15']] as [$rappen, $datum]) {
            Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => $rappen, 'datum' => $datum, 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);
        }
        $dienst = app(Verdankungen::class);
        $brief = $dienst->brief($dienst->entwurf($k));

        $this->assertStringContainsString('deine 2 Spenden von insgesamt EUR 1.020,50', implode(' ', $brief['absaetze']));
        $this->assertStringContainsString('<th class="betrag">EUR</th>', $brief['zusatz']);
        $this->assertStringContainsString('1.000,00', $brief['zusatz']);
        // The default texts of fee invoices carry the currency as a placeholder.
        $this->assertStringContainsString('{waehrung} {betrag}', StandardVorlagen::text('beitragsrechnung')['text']);
        $this->assertSame('EUR', StandardVorlagen::organisationWerte($this->user->organisation->fresh())['waehrung']);
    }
}
