<?php

namespace Tests\Feature;

use App\Models\Buchung;
use App\Models\Buchungszeile;
use App\Models\Eroeffnungssaldo;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\BuchungAbgelehnt;
use App\Services\Buchhaltung\Journal;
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
        $this->travelTo('2027-06-01');
        $this->einrichten();
        $b = app(Buchhaltung::class);

        $this->assertNull($b->jahrFuer(new \DateTime('2025-12-31')));
        $this->assertSame('2028', $b->jahrFuer(new \DateTime('2028-03-15'))->bezeichnung());
        $this->assertSame(3, Geschaeftsjahr::count());
        // More than a year ahead is a typo, not a reason to create years.
        $this->assertNull($b->jahrFuer(new \DateTime('2062-03-05')));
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

    public function test_manual_entries_are_numbered_per_year_and_move_the_balances(): void
    {
        $this->einrichten();
        $bank = Konto::mitRolle('bank');
        $miete = Konto::where('nummer', '6000')->sole();
        $this->put('/buchhaltung/eroeffnung', ['betraege' => [$bank->id => '1000']]);

        $this->post('/buchhaltung/buchungen', ['art' => 'ausgabe', 'datum' => '2026-02-01', 'text' => 'Miete Februar', 'betrag' => '400', 'soll' => $miete->id, 'haben' => $bank->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Buchung 1 gespeichert.');
        $this->post('/buchhaltung/buchungen', ['art' => 'einnahme', 'datum' => '2026-03-01', 'text' => 'Kollekte', 'betrag' => '150.50', 'soll' => $bank->id, 'haben' => Konto::mitRolle('spenden')->id]);
        $this->post('/buchhaltung/buchungen', ['art' => 'einnahme', 'datum' => '2027-01-05', 'text' => 'Kollekte', 'betrag' => '10', 'soll' => $bank->id, 'haben' => Konto::mitRolle('spenden')->id]);

        $jahr = Geschaeftsjahr::orderBy('beginn')->first();
        $journal = app(Journal::class);
        $this->assertSame(100000 - 40000 + 15050, $journal->saldo($bank, $jahr));
        $this->assertSame(40000, $journal->salden($jahr)[$miete->id]);
        $this->assertSame([1, 2], Buchung::where('geschaeftsjahr_id', $jahr->id)->orderBy('nummer')->pluck('nummer')->all());
        $this->assertSame(1, Buchung::whereHas('geschaeftsjahr', fn ($q) => $q->whereDate('beginn', '2027-01-01'))->sole()->nummer);

        $this->get("/buchhaltung/konten/{$bank->id}/blatt?jahr={$jahr->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('eroeffnung', '1\'000.00 S')->where('zeilen.0.saldo', '600.00 S')->where('schluss', '750.50 S'));
        $this->get("/buchhaltung/journal?jahr={$jahr->id}&q=Miete")->assertInertia(fn (AssertableInertia $p) => $p->where('buchungen.total', 1)->where('buchungen.data.0.konten', '6000 an 1020'));
    }

    public function test_entries_cannot_break_the_books(): void
    {
        $this->einrichten();
        $bank = Konto::mitRolle('bank');
        $journal = app(Journal::class);

        $this->post('/buchhaltung/buchungen', ['art' => 'umbuchung', 'datum' => '2026-02-01', 'text' => 'x', 'betrag' => '0', 'soll' => $bank->id, 'haben' => Konto::mitRolle('kasse')->id])->assertSessionHasErrors('betrag');
        $this->post('/buchhaltung/buchungen', ['art' => 'umbuchung', 'datum' => '2026-02-01', 'text' => 'x', 'betrag' => '5', 'soll' => $bank->id, 'haben' => $bank->id])->assertSessionHasErrors('soll');
        $this->post('/buchhaltung/buchungen', ['art' => 'umbuchung', 'datum' => '2025-12-31', 'text' => 'x', 'betrag' => '5', 'soll' => $bank->id, 'haben' => Konto::mitRolle('kasse')->id])->assertSessionHasErrors('datum');

        $this->expectException(BuchungAbgelehnt::class);
        $journal->buche(new \DateTime('2026-02-01'), 'schief', [['konto' => $bank, 'soll' => 100], ['konto' => Konto::mitRolle('kasse'), 'haben' => 90]]);
    }

    public function test_a_reversal_mirrors_the_entry_once_and_closed_years_take_no_entries(): void
    {
        $this->einrichten();
        $bank = Konto::mitRolle('bank');
        $kasse = Konto::mitRolle('kasse');
        $journal = app(Journal::class);
        $b = $journal->buche(new \DateTime('2026-04-01'), 'Bargeld bezogen', [['konto' => $kasse, 'soll' => 5000], ['konto' => $bank, 'haben' => 5000]]);

        $this->post("/buchhaltung/buchungen/{$b->id}/storno", ['grund' => 'doppelt'])->assertSessionHas('status');
        $storno = Buchung::where('storno_von_id', $b->id)->sole();
        $this->assertSame('Storno 1: Bargeld bezogen (doppelt)', $storno->text);
        $jahr = $b->geschaeftsjahr;
        $this->assertSame(0, $journal->saldo($kasse, $jahr));
        $this->post("/buchhaltung/buchungen/{$b->id}/storno")->assertSessionHas('fehler');
        $this->post("/buchhaltung/buchungen/{$storno->id}/storno")->assertSessionHas('fehler');

        $jahr->update(['abgeschlossen_am' => now()]);
        $this->expectException(BuchungAbgelehnt::class);
        $journal->buche(new \DateTime('2026-05-01'), 'zu spät', [['konto' => $kasse, 'soll' => 100], ['konto' => $bank, 'haben' => 100]]);
    }

    public function test_entries_of_another_organisation_stay_hidden_and_used_accounts_cannot_be_deleted(): void
    {
        $this->einrichten();
        $druck = Konto::create(['nummer' => '6520', 'name' => 'Druck', 'art' => 'aufwand']);
        $b = app(Journal::class)->buche(new \DateTime('2026-02-01'), 'Flyer', [['konto' => $druck, 'soll' => 100], ['konto' => Konto::mitRolle('bank'), 'haben' => 100]]);
        $this->delete("/buchhaltung/konten/{$druck->id}")->assertSessionHas('fehler');
        $this->put("/buchhaltung/konten/{$druck->id}", ['nummer' => '6520', 'name' => 'Druck', 'art' => 'ertrag'])->assertSessionHasErrors('art');

        Organisation::setzeAktuelle(null);
        $andere = User::factory()->create(['organisation_id' => Organisation::factory()->create()->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($andere)->get("/buchhaltung/buchungen/{$b->id}")->assertNotFound();
        $this->actingAs($andere)->post("/buchhaltung/buchungen/{$b->id}/storno")->assertNotFound();
    }

    public function test_cost_centres_are_booked_on_income_and_expenses_and_show_their_result(): void
    {
        $this->einrichten();
        $bank = Konto::mitRolle('bank');
        $spenden = Konto::mitRolle('spenden');
        $miete = Konto::where('nummer', '6000')->sole();
        $this->post('/buchhaltung/kostenstellen', ['nummer' => 'P1', 'name' => 'Ferienlager', 'art' => 'projekt', 'beginn' => '2026-06-01', 'ende' => '2026-08-31'])->assertRedirect('/buchhaltung/kostenstellen');
        $this->post('/buchhaltung/kostenstellen', ['nummer' => 'P1', 'name' => 'Doppelt', 'art' => 'anlass'])->assertSessionHasErrors('nummer');
        $lager = Kostenstelle::sole();

        $this->post('/buchhaltung/buchungen', ['art' => 'einnahme', 'datum' => '2026-07-01', 'text' => 'Beitrag Lager', 'betrag' => '500', 'soll' => $bank->id, 'haben' => $spenden->id, 'kostenstelle' => $lager->id])->assertSessionHasNoErrors();
        $this->post('/buchhaltung/buchungen', ['art' => 'ausgabe', 'datum' => '2026-07-10', 'text' => 'Lagerhaus', 'betrag' => '320', 'soll' => $miete->id, 'haben' => $bank->id, 'kostenstelle' => $lager->id])->assertSessionHasNoErrors();
        $this->post('/buchhaltung/buchungen', ['art' => 'ausgabe', 'datum' => '2026-10-01', 'text' => 'Zu spät', 'betrag' => '10', 'soll' => $miete->id, 'haben' => $bank->id, 'kostenstelle' => $lager->id])->assertSessionHasErrors('kostenstelle');
        $this->post('/buchhaltung/buchungen', ['art' => 'umbuchung', 'datum' => '2026-07-01', 'text' => 'Bargeld', 'betrag' => '10', 'soll' => Konto::mitRolle('kasse')->id, 'haben' => $bank->id, 'kostenstelle' => $lager->id])->assertSessionHasErrors('kostenstelle');

        // Only the income or expense line carries the cost centre.
        $this->assertSame(2, Buchungszeile::where('kostenstelle_id', $lager->id)->count());
        $this->assertNull(Buchungszeile::where('konto_id', $bank->id)->whereNotNull('kostenstelle_id')->first());

        $this->get("/buchhaltung/kostenstellen/{$lager->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('auswertung.einnahmen', '500.00')->where('auswertung.ausgaben', '320.00')->where('auswertung.ergebnis', '180.00')->where('loeschbar', false));
        $this->get("/buchhaltung/journal?kostenstelle={$lager->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('buchungen.total', 2)->where('buchungen.data.0.kostenstelle', 'P1 Ferienlager'));
        $this->delete("/buchhaltung/kostenstellen/{$lager->id}")->assertSessionHas('fehler');

        // A reversal keeps the cost centre, even outside its period rules.
        $b = Buchung::where('text', 'Lagerhaus')->sole();
        $this->post("/buchhaltung/buchungen/{$b->id}/storno")->assertSessionHas('status');
        $this->assertSame(3, Buchungszeile::where('kostenstelle_id', $lager->id)->count());
    }

    public function test_an_account_can_require_a_cost_centre(): void
    {
        $this->einrichten();
        $bank = Konto::mitRolle('bank');
        $miete = Konto::where('nummer', '6000')->sole();
        $this->put("/buchhaltung/konten/{$miete->id}", ['nummer' => '6000', 'name' => $miete->name, 'art' => 'aufwand', 'aktiv' => true, 'kostenstelle_pflicht' => true]);
        $this->assertTrue($miete->fresh()->kostenstelle_pflicht);
        // Balance sheet accounts never require one.
        $this->put("/buchhaltung/konten/{$bank->id}", ['nummer' => '1020', 'name' => 'Bank', 'art' => 'aktiv', 'kostenstelle_pflicht' => true]);
        $this->assertFalse($bank->fresh()->kostenstelle_pflicht);

        $daten = ['art' => 'ausgabe', 'datum' => '2026-02-01', 'text' => 'Miete', 'betrag' => '400', 'soll' => $miete->id, 'haben' => $bank->id];
        $this->post('/buchhaltung/buchungen', $daten)->assertSessionHasErrors('kostenstelle');
        $verwaltung = Kostenstelle::create(['name' => 'Verwaltung', 'art' => 'bereich']);
        $this->post('/buchhaltung/buchungen', [...$daten, 'kostenstelle' => $verwaltung->id])->assertSessionHasNoErrors();
        $verwaltung->update(['aktiv' => false]);
        $this->post('/buchhaltung/buchungen', [...$daten, 'kostenstelle' => $verwaltung->id])->assertSessionHasErrors('kostenstelle');
    }
}
