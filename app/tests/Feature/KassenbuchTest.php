<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Beitragsrechnung;
use App\Models\Buchung;
use App\Models\Geschaeftsjahr;
use App\Models\Kasse;
use App\Models\Kassenabschluss;
use App\Models\Kontakt;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\Spende;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class KassenbuchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function saldo(Konto $k): int
    {
        return app(Journal::class)->saldo($k, Geschaeftsjahr::orderBy('beginn')->first());
    }

    public function test_the_main_cash_box_exists_and_takes_income_expenses_and_bank_transfers(): void
    {
        $kasse = Kasse::sole();
        $this->assertSame('kasse', $kasse->konto->rolle);
        $anlaesse = Konto::where('nummer', '3600')->sole();
        $aufwand = Konto::where('nummer', '6600')->sole();

        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'einnahme', 'datum' => '2026-05-02', 'text' => 'Kuchenverkauf', 'betrag' => '180', 'konto' => $anlaesse->id])
            ->assertSessionHasNoErrors();
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", [
            'art' => 'ausgabe', 'datum' => '2026-05-03', 'text' => 'Servietten', 'betrag' => '12.50', 'konto' => $aufwand->id,
            'belege' => [UploadedFile::fake()->create('quittung.pdf', 20, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'einzahlung', 'datum' => '2026-05-04', 'text' => 'Auf Bank', 'betrag' => '150'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1750, $this->saldo($kasse->konto));
        $this->assertSame(15000, $this->saldo(Konto::mitRolle('bank')));
        // More than the box holds is refused.
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'ausgabe', 'datum' => '2026-05-05', 'text' => 'Zu viel', 'betrag' => '20', 'konto' => $aufwand->id])
            ->assertSessionHasErrors('betrag');

        $this->get("/buchhaltung/kassen/{$kasse->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->component('buchhaltung/kasse')->where('bestand', '17.50')->has('bewegungen', 3)
            ->where('bewegungen.1.text', 'Servietten')->where('bewegungen.1.belege', 1)->where('bewegungen.1.bestand', '167.50'));
    }

    public function test_cash_donations_and_cash_fees_go_to_the_chosen_cash_box(): void
    {
        $this->post('/buchhaltung/kassen', ['name' => 'Anlasskasse', 'verantwortlich' => 'Beat'])->assertSessionHasNoErrors();
        $anlass = Kasse::where('name', 'Anlasskasse')->sole();
        $this->assertSame('1001', $anlass->konto->nummer);
        $kontakt = Kontakt::factory()->create();

        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '40', 'datum' => '2026-06-01', 'zahlungsart' => 'bar', 'kasse' => $anlass->id])->assertSessionHasNoErrors();
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '10', 'datum' => '2026-06-01', 'zahlungsart' => 'bar'])->assertSessionHasNoErrors();
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $kontakt->id, 'betrag_rappen' => 5000, 'jahr' => 2026]);
        $this->post("/beitraege/{$rechnung->id}/barzahlung", ['betrag' => '50', 'datum' => '2026-06-02', 'kasse' => $anlass->id])->assertSessionHasNoErrors();

        $this->assertSame(9000, $this->saldo($anlass->konto));
        $this->assertSame(1000, $this->saldo(Konto::mitRolle('kasse')));
    }

    public function test_reading_roles_see_the_cash_book_but_only_keepers_book_and_organisations_stay_apart(): void
    {
        $kasse = Kasse::sole();
        $revision = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Revision, 'gueltig_bis' => today()->addMonth()]);
        $this->actingAs($revision)->get("/buchhaltung/kassen/{$kasse->id}")->assertOk();
        $this->actingAs($revision)->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'bezug', 'datum' => '2026-05-02', 'text' => 'x', 'betrag' => '10'])
            ->assertForbidden();

        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd)->get("/buchhaltung/kassen/{$kasse->id}")->assertNotFound();
        $kontakt = Kontakt::factory()->create();
        $this->actingAs($fremd)->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '40', 'datum' => '2026-06-01', 'zahlungsart' => 'bar', 'kasse' => $kasse->id])
            ->assertSessionHasErrors('kasse');
    }

    public function test_a_cash_count_books_the_difference_with_its_reason(): void
    {
        $this->travelTo('2026-06-10');
        $kasse = Kasse::sole();
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'bezug', 'datum' => '2026-06-01', 'text' => 'Wechselgeld', 'betrag' => '100']);

        // 2 x 50 = 100.00, matches.
        $this->post("/buchhaltung/kassen/{$kasse->id}/kassensturz", ['stueck' => ['5000' => '2']])->assertSessionHasNoErrors();
        // 1 x 50 + 4 x 10 + 3 x 2 + 1 x 0.50 = 96.50: short by 3.50, a reason is required.
        $zaehlung = ['stueck' => ['5000' => '1', '1000' => '4', '200' => '3', '50' => '1']];
        $this->post("/buchhaltung/kassen/{$kasse->id}/kassensturz", $zaehlung)->assertSessionHasErrors('begruendung');
        $this->post("/buchhaltung/kassen/{$kasse->id}/kassensturz", $zaehlung + ['begruendung' => 'Wechselgeld falsch'])->assertSessionHasNoErrors();

        $this->assertSame(9650, $this->saldo($kasse->konto));
        $this->assertSame(350, $this->saldo(Konto::mitRolle('kassendifferenzen')));
        $this->get("/buchhaltung/kassen/{$kasse->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sollHeute', 9650)->has('stuerze', 2)->where('stuerze.0.differenz', 'CHF 3.50 fehlten')->where('stuerze.1.differenz', null));
    }

    public function test_a_closed_cash_period_refuses_entries_reversals_and_rebookings_until_reopened(): void
    {
        $this->travelTo('2026-07-15');
        $kasse = Kasse::sole();
        $kontakt = Kontakt::factory()->create();
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '40', 'datum' => '2026-06-20', 'zahlungsart' => 'bar'])->assertSessionHasNoErrors();

        $this->post("/buchhaltung/kassen/{$kasse->id}/abschluss", ['bis' => '2026-06-30'])->assertSessionHasNoErrors();
        $this->assertSame(4000, Kassenabschluss::sole()->bestand_rappen);
        $this->post("/buchhaltung/kassen/{$kasse->id}/abschluss", ['bis' => '2026-06-15'])->assertSessionHasErrors('bis');

        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'bezug', 'datum' => '2026-06-30', 'text' => 'Zu spät', 'betrag' => '10'])
            ->assertSessionHasErrors('datum');
        $this->post("/buchhaltung/kassen/{$kasse->id}/buchungen", ['art' => 'bezug', 'datum' => '2026-07-01', 'text' => 'Juli', 'betrag' => '10'])
            ->assertSessionHasNoErrors();
        $buchung = Buchung::where('quelle_type', (new Spende)->getMorphClass())->sole();
        $this->post("/buchhaltung/buchungen/{$buchung->id}/storno")->assertSessionHas('fehler');
        // Changing, adding or deleting a cash donation in the closed period is refused, so record and books never drift apart.
        $spende = Spende::sole();
        $this->put("/spenden/{$spende->id}", ['betrag' => '50', 'datum' => '2026-06-20', 'zahlungsart' => 'bar'])->assertSessionHasErrors('datum');
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '25', 'datum' => '2026-06-25', 'zahlungsart' => 'bar'])->assertSessionHasErrors('datum');
        $this->delete("/spenden/{$spende->id}")->assertSessionHasErrors('datum');
        $this->assertSame(4000, $spende->fresh()->betrag_rappen);
        $this->assertSame(1, Spende::count());
        // A cash donation after the closing date is fine.
        $this->post("/kontakte/{$kontakt->id}/spenden", ['betrag' => '25', 'datum' => '2026-07-02', 'zahlungsart' => 'bar'])->assertSessionHasNoErrors();
        Spende::latest('id')->first()->delete();

        $this->delete("/buchhaltung/kassen/{$kasse->id}/abschluss")->assertSessionHasNoErrors();
        $this->post("/buchhaltung/buchungen/{$buchung->id}/storno")->assertSessionMissing('fehler');
    }
}
