<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Bescheinigung;
use App\Models\Kontakt;
use App\Models\Kontoimport;
use App\Models\Mitgliedschaft;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\User;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use App\Services\Datenschutz\Anonymisierung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AufbewahrungTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2037-03-01');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /** A donor with records from the given year, anonymised. */
    private function anonymisiert(int $jahr): Kontakt
    {
        $k = Kontakt::factory()->create(['vorname' => 'Anna', 'nachname' => 'Muster']);
        Mitgliedschaft::factory()->create(['kontakt_id' => $k->id, 'beginn' => "{$jahr}-01-01", 'ende' => "{$jahr}-12-31"]);
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 5000, 'datum' => "{$jahr}-05-01", 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);
        Beitragsrechnung::factory()->create(['kontakt_id' => $k->id, 'jahr' => $jahr, 'rechnungsdatum' => "{$jahr}-02-01", 'faellig_am' => "{$jahr}-03-01"]);
        $this->travelTo("{$jahr}-12-30");
        app(Bescheinigungslauf::class)->erstelle($jahr);
        $this->travelTo('2037-03-01');
        app(Anonymisierung::class)->anonymisiere($k);

        return $k->fresh();
    }

    public function test_anonymised_contacts_are_deleted_with_all_records_after_ten_years(): void
    {
        $abgelaufen = $this->anonymisiert(2026);
        $frisch = $this->anonymisiert(2027);
        $aktiv = Kontakt::factory()->create(['nachname' => 'Bleibt']);
        Spende::create(['kontakt_id' => $aktiv->id, 'betrag_rappen' => 100, 'datum' => '2020-01-01', 'zahlungsart' => 'bar', 'herkunft' => 'manuell']);
        $import = Kontoimport::create(['dateiname' => 'a.xml', 'format' => 'camt.053', 'dateihash' => 'h1']);
        $buchung = Bankbuchung::create(['kontoimport_id' => $import->id, 'bankreferenz' => 'R1', 'richtung' => 'gutschrift', 'betrag_rappen' => 5000, 'valuta' => '2026-05-01', 'status' => 'zugeordnet', 'kontakt_id' => $abgelaufen->id]);

        Artisan::call('datenschutz:aufraeumen');

        $this->assertNull(Kontakt::find($abgelaufen->id));
        $this->assertSame(0, Spende::where('kontakt_id', $abgelaufen->id)->count());
        $this->assertSame(0, Beitragsrechnung::where('kontakt_id', $abgelaufen->id)->count());
        $this->assertSame(0, Bescheinigung::where('kontakt_id', $abgelaufen->id)->count());
        $this->assertSame(0, Sendung::where('kontakt_id', $abgelaufen->id)->count());
        $this->assertSame(0, Protokoll::where('objekt_typ', 'Kontakt')->where('objekt_id', $abgelaufen->id)->count());
        $this->assertNull($buchung->fresh()->kontakt_id);
        $this->assertSame(1, Protokoll::where('aktion', 'endgültig gelöscht')->count());

        // 2027 + 10 years runs until the end of 2037; the not anonymised contact stays anyway.
        $this->assertNotNull(Kontakt::find($frisch->id));
        $this->assertSame(1, Spende::where('kontakt_id', $frisch->id)->count());
        $this->assertNotNull(Kontakt::find($aktiv->id));

        $this->travelTo('2038-01-01');
        Artisan::call('datenschutz:aufraeumen');
        $this->assertNull(Kontakt::find($frisch->id));
    }

    public function test_the_page_shows_when_and_administrators_may_delete_now(): void
    {
        $k = $this->anonymisiert(2026);
        $spaeter = $this->anonymisiert(2030);

        $this->get('/aufbewahrung')->assertInertia(fn ($p) => $p->component('aufbewahrung/index')->where('faellig', 1)
            ->where('kontakte.0.id', $k->id)->where('kontakte.0.faellig', true)
            ->where('kontakte.1.ab', '01.01.2041')->where('kontakte.1.letztes_jahr', 2030));

        $kasse = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)->delete('/aufbewahrung')->assertForbidden();
        $this->assertNotNull(Kontakt::find($k->id));

        $this->actingAs($this->user)->delete('/aufbewahrung')->assertSessionHas('status', '1 Kontakt endgültig gelöscht.');
        $this->assertNull(Kontakt::find($k->id));
        $this->assertNotNull(Kontakt::find($spaeter->id));
    }

    public function test_other_organisations_are_handled_separately(): void
    {
        $k = $this->anonymisiert(2026);
        $fremd = Organisation::factory()->create();
        Organisation::setzeAktuelle($fremd);
        $andere = Kontakt::factory()->create(['nachname' => 'Fremd']);
        Organisation::setzeAktuelle($this->user->organisation);

        $this->delete('/aufbewahrung');

        $this->assertNull(Kontakt::find($k->id));
        $this->assertSame(1, Kontakt::withoutGlobalScopes()->whereKey($andere->id)->count());
    }
}
