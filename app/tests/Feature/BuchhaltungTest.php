<?php

namespace Tests\Feature;

use App\Models\Eroeffnungssaldo;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Buchhaltung\Buchhaltung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BuchhaltungTest extends TestCase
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

    private function einrichten(int $monat = 1): void
    {
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => $monat])->assertRedirect('/buchhaltung/eroeffnung');
    }

    public function test_setup_creates_the_default_chart_and_the_first_year(): void
    {
        $this->get('/buchhaltung')->assertInertia(fn (AssertableInertia $p) => $p->component('buchhaltung/einrichten'));
        $this->einrichten(7);

        $this->assertSame('1020', Konto::mitRolle('bank')->nummer);
        $this->assertSame('ertrag', Konto::mitRolle('spenden')->art);
        $jahr = Geschaeftsjahr::sole();
        $this->assertSame('2026-07-01', $jahr->beginn->toDateString());
        $this->assertSame('2027-06-30', $jahr->ende->toDateString());
        $this->assertSame('2026/27', $jahr->bezeichnung());
        $this->post('/buchhaltung/einrichten', ['jahr' => 2027, 'monat' => 1])->assertStatus(409);
        $this->get('/buchhaltung')->assertInertia(fn (AssertableInertia $p) => $p->component('buchhaltung/index')->where('konten', Konto::count()));
    }

    public function test_later_years_are_created_on_demand_and_earlier_dates_have_none(): void
    {
        $this->einrichten();
        $b = app(Buchhaltung::class);

        $this->assertNull($b->jahrFuer(new \DateTime('2025-12-31')));
        $this->assertSame('2028', $b->jahrFuer(new \DateTime('2028-03-15'))->bezeichnung());
        $this->assertSame(3, Geschaeftsjahr::count());
    }

    public function test_opening_balances_put_the_difference_on_capital(): void
    {
        $this->einrichten();
        $bank = Konto::mitRolle('bank');
        $guthaben = Konto::mitRolle('guthaben');

        $this->put('/buchhaltung/eroeffnung', ['betraege' => [$bank->id => "12'500.50", $guthaben->id => '300']])->assertRedirect('/buchhaltung');

        $salden = Eroeffnungssaldo::pluck('saldo_rappen', 'konto_id');
        $this->assertSame(1250050, $salden[$bank->id]);
        $this->assertSame(-30000, $salden[$guthaben->id]);
        $this->assertSame(-1220050, $salden[Konto::mitRolle('kapital')->id]);
        $this->assertSame(0, $salden->sum());

        // Saving again replaces the balances instead of adding to them.
        $this->put('/buchhaltung/eroeffnung', ['betraege' => [$bank->id => '100', $guthaben->id => '']]);
        $this->assertSame(2, Eroeffnungssaldo::count());
        $this->put('/buchhaltung/eroeffnung', ['betraege' => [$bank->id => 'viel']])->assertSessionHasErrors("betraege.{$bank->id}");
    }

    public function test_accounts_can_be_added_but_role_accounts_keep_their_kind(): void
    {
        $this->einrichten();
        $this->post('/buchhaltung/konten', ['nummer' => '6520', 'name' => 'Druck', 'art' => 'aufwand', 'aktiv' => true])->assertRedirect('/buchhaltung/konten');
        $this->post('/buchhaltung/konten', ['nummer' => '6520', 'name' => 'Doppelt', 'art' => 'aufwand'])->assertSessionHasErrors('nummer');

        $bank = Konto::mitRolle('bank');
        $this->put("/buchhaltung/konten/{$bank->id}", ['nummer' => '1021', 'name' => 'PostFinance', 'art' => 'aufwand', 'aktiv' => false]);
        $bank->refresh();
        $this->assertSame(['1021', 'PostFinance', 'aktiv', true], [$bank->nummer, $bank->name, $bank->art, $bank->aktiv]);

        $this->delete("/buchhaltung/konten/{$bank->id}")->assertSessionHas('fehler');
        $druck = Konto::where('nummer', '6520')->sole();
        $this->delete("/buchhaltung/konten/{$druck->id}")->assertRedirect('/buchhaltung/konten');
        $this->assertNull(Konto::find($druck->id));
    }

    public function test_books_are_separated_per_organisation_and_read_only_users_cannot_change_them(): void
    {
        $this->einrichten();
        $fremd = Organisation::factory()->create();
        $andere = User::factory()->create(['organisation_id' => $fremd->id]);
        $konto = Konto::mitRolle('bank');

        Organisation::setzeAktuelle(null);
        $this->actingAs($andere)->get("/buchhaltung/konten/{$konto->id}")->assertNotFound();

        Organisation::setzeAktuelle(null);
        $lesen = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => 'lesen']);
        $this->actingAs($lesen)->get('/buchhaltung/konten')->assertOk();
        $this->actingAs($lesen)->put('/buchhaltung/eroeffnung', ['betraege' => []])->assertForbidden();
    }
}
