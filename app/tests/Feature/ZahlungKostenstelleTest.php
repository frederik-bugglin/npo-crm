<?php

namespace Tests\Feature;

use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Buchung;
use App\Models\Kontakt;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\Spende;
use App\Models\User;
use App\Support\Referenz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Camt;
use Tests\TestCase;

class ZahlungKostenstelleTest extends TestCase
{
    use RefreshDatabase;

    private Kontakt $kontakt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->kontakt = Kontakt::factory()->create(['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster']);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function importiere(array $buchungen): void
    {
        $this->post('/zahlungen/import', ['datei' => UploadedFile::fake()->createWithContent('auszug.xml', Camt::auszug($buchungen))])->assertSessionHasNoErrors();
    }

    /** Cost centre of the live journal line on the account with this role. */
    private function kostenstelleDerZeile(Bankbuchung $b, string $rolle): ?int
    {
        $buchung = Buchung::where('quelle_id', $b->id)->where('quelle_type', $b->getMorphClass())->doesntHave('storniertDurch')->whereNull('storno_von_id')->latest('id')->first();

        return $buchung?->zeilen->firstWhere('konto_id', Konto::mitRolle($rolle)->id)?->kostenstelle_id;
    }

    public function test_credits_get_the_general_cost_centre_on_import_and_book_on_it(): void
    {
        $this->importiere([
            ['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $this->kontakt->id), 'ref' => 'G1'],
            ['betrag' => '20.00', 'richtung' => 'belastung', 'ref' => 'B1'],
        ]);
        $allgemein = Kostenstelle::where('nummer', '0')->sole();
        $this->assertSame('0 Allgemein', $allgemein->bezeichnung());

        $gutschrift = Bankbuchung::where('bankreferenz', 'G1')->sole();
        $this->assertSame($allgemein->id, $gutschrift->kostenstelle_id);
        $this->assertNull(Bankbuchung::where('bankreferenz', 'B1')->sole()->kostenstelle_id);
        $this->assertSame($allgemein->id, Spende::sole()->kostenstelle_id);
        $this->assertSame($allgemein->id, $this->kostenstelleDerZeile($gutschrift, 'spenden'));
    }

    public function test_the_review_can_choose_another_cost_centre_and_a_purpose_naming_one_still_decides(): void
    {
        $lager = Kostenstelle::create(['nummer' => '20', 'name' => 'Lager', 'art' => 'anlass']);
        $orgel = Kostenstelle::create(['name' => 'Orgel', 'art' => 'fonds']);
        Kostenstelle::create(['nummer' => '30', 'name' => 'Alt', 'art' => 'projekt', 'aktiv' => false]);
        $rechnung = Beitragsrechnung::factory()->create(['kontakt_id' => $this->kontakt->id, 'betrag_rappen' => 4000, 'jahr' => 2026, 'rechnungsdatum' => '2026-02-01']);
        $this->importiere([['betrag' => '100.00', 'name' => 'Niemand', 'ref' => 'P1'], ['betrag' => '30.00', 'name' => 'Niemand', 'ref' => 'P2']]);
        $b = Bankbuchung::where('bankreferenz', 'P1')->sole();

        $this->get("/zahlungen/{$b->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('buchung.kostenstelle', (string) Kostenstelle::allgemein()->id)
            ->where("kostenstellen.{$lager->id}", '20 Lager')->missing('kostenstellen.'.Kostenstelle::where('nummer', '30')->value('id')));

        $this->post("/zahlungen/{$b->id}/bestaetigen", ['kontakt_id' => $this->kontakt->id, 'beitrag' => '40', 'beitragsrechnung_id' => $rechnung->id, 'spende' => '60', 'kostenstelle_id' => 'x'])
            ->assertSessionHasErrors('kostenstelle_id');
        $this->post("/zahlungen/{$b->id}/bestaetigen", ['kontakt_id' => $this->kontakt->id, 'beitrag' => '40', 'beitragsrechnung_id' => $rechnung->id, 'spende' => '60', 'kostenstelle_id' => (string) $lager->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($lager->id, $b->fresh()->kostenstelle_id);
        $this->assertSame($lager->id, $this->kostenstelleDerZeile($b, 'spenden'));
        $this->assertSame($lager->id, $this->kostenstelleDerZeile($b, 'beitraege'));
        $this->get("/zahlungen/{$b->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('buchung.kostenstelle_name', '20 Lager'));

        $mitZweck = Bankbuchung::where('bankreferenz', 'P2')->sole();
        $this->post("/zahlungen/{$mitZweck->id}/bestaetigen", ['kontakt_id' => $this->kontakt->id, 'spende' => '30', 'zweck' => 'Orgel', 'kostenstelle_id' => (string) $lager->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($orgel->id, $this->kostenstelleDerZeile($mitZweck, 'spenden'));
    }

    public function test_a_deactivated_general_cost_centre_is_not_used_or_recreated(): void
    {
        Kostenstelle::allgemein()->update(['aktiv' => false]);
        $this->importiere([['betrag' => '50.00', 'referenz' => Referenz::qr(Referenz::ZWECK_SPENDE, $this->kontakt->id)]]);

        $this->assertNull(Bankbuchung::sole()->kostenstelle_id);
        $this->assertNull(Spende::sole()->kostenstelle_id);
        $this->assertSame(1, Kostenstelle::where('nummer', '0')->count());
    }
}
