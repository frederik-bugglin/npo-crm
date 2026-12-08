<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Bankbuchung;
use App\Models\Bankverbindung;
use App\Models\Haushalt;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Protokoll;
use App\Models\SelbstpflegeAnfrage;
use App\Models\SelbstpflegeRunde;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\User;
use App\Models\Verdankung;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\PdfA;
use Tests\TestCase;

class DatenschutzTest extends TestCase
{
    use PdfA, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function spender(): Kontakt
    {
        $haushalt = Haushalt::create(['name' => 'Familie Muster']);
        $k = Kontakt::factory()->create(['vorname' => 'Anna', 'nachname' => 'Muster', 'email' => 'anna@example.org', 'strasse' => 'Gasse 1', 'notiz' => 'mag Orgelmusik', 'haushalt_id' => $haushalt->id]);
        $k->update(['ort' => 'Bern']); // leaves an audit entry with old and new values
        Bankverbindung::create(['kontakt_id' => $k->id, 'iban' => 'CH9300762011623852957']);
        Mitgliedschaft::factory()->create(['kontakt_id' => $k->id, 'beginn' => '2020-01-01', 'ende' => null]);
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 12000, 'datum' => '2026-05-01', 'zahlungsart' => 'bar', 'herkunft' => 'manuell', 'dank_status' => 'vorgeschlagen', 'zweck' => 'Orgel']);

        return $k;
    }

    public function test_the_access_report_lists_all_data_as_csv_and_pdf_and_is_logged(): void
    {
        $k = $this->spender();
        $k->update(['telefon' => '=HYPERLINK("http://example.org")']);

        $csv = $this->get("/kontakte/{$k->id}/auskunft.csv")->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        foreach (['Stammdaten', 'anna@example.org', 'mag Orgelmusik', 'CH93 0076 2011 6238 5295 7', 'Spenden', '120.00', 'Orgel', 'Familie Muster'] as $text) {
            $this->assertStringContainsString($text, $csv);
        }
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertArchivtauglich($this->get("/kontakte/{$k->id}/auskunft.pdf")->assertOk()->getContent());
        $this->assertSame(2, Protokoll::where('objekt_typ', 'Kontakt')->where('objekt_id', $k->id)->where('aktion', 'like', 'Auskunft%')->count());
    }

    public function test_anonymising_removes_personal_data_and_keeps_the_amounts(): void
    {
        $k = $this->spender();
        $buchung = Bankbuchung::create(['bankreferenz' => 'R1', 'richtung' => 'gutschrift', 'betrag_rappen' => 12000, 'valuta' => '2026-05-01', 'gegenpartei_name' => 'Anna Muster', 'gegenpartei_iban' => 'CH9300762011623852957', 'mitteilung' => 'Für die Orgel, Anna', 'status' => 'bestaetigt', 'kontakt_id' => $k->id]);
        Verdankung::create(['kontakt_id' => $k->id, 'art' => 'persoenlich', 'betrag_rappen' => 12000, 'notiz' => 'Anruf bei Muster']);
        Sendung::create(['kontakt_id' => $k->id, 'art' => 'dankesbrief', 'bezug_typ' => 'spende', 'bezug_id' => 1, 'kanal' => 'email', 'status' => 'wartend', 'email' => 'anna@example.org']);

        $this->post("/kontakte/{$k->id}/anonymisieren")->assertRedirect("/kontakte/{$k->id}/edit");

        $k->refresh();
        $this->assertSame(['Anonymisiert', null, null, null, null], [$k->nachname, $k->vorname, $k->email, $k->strasse, $k->notiz]);
        $this->assertNotNull($k->anonymisiert_am);
        $this->assertSame(0, Bankverbindung::count());
        $this->assertSame(0, Haushalt::count());
        $this->assertSame(0, Sendung::count());
        $this->assertSame(today()->format('Y-m-d'), Mitgliedschaft::sole()->ende->format('Y-m-d'));
        $this->assertSame(['nicht_noetig', 12000], [Spende::sole()->dank_status, Spende::sole()->betrag_rappen]);
        $this->assertSame(['Anonymisiert', null, null], [$buchung->fresh()->gegenpartei_name, $buchung->fresh()->gegenpartei_iban, $buchung->fresh()->mitteilung]);
        $this->assertSame(12000, app(Bescheinigungslauf::class)->zuwendungen(2026)->get($k->id)['betrag_rappen']);

        // The audit trail keeps that something happened, not the old values.
        $protokoll = Protokoll::all()->toJson();
        foreach (['Muster', 'anna@example.org', 'Orgelmusik', 'CH93'] as $text) {
            $this->assertStringNotContainsString($text, $protokoll);
        }
        $this->assertTrue(Protokoll::where('aktion', 'anonymisiert')->exists());

        $this->post("/kontakte/{$k->id}/anonymisieren")->assertSessionHas('fehler');
    }

    public function test_only_administrators_anonymise_and_other_organisations_get_nothing(): void
    {
        $k = $this->spender();

        $this->actingAs(User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Kasse]))->post("/kontakte/{$k->id}/anonymisieren")->assertForbidden();
        $this->actingAs(User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Lesen]))->get("/kontakte/{$k->id}/auskunft.csv")->assertForbidden();
        $this->actingAs($this->fremderBenutzer())->get("/kontakte/{$k->id}/auskunft.csv")->assertNotFound();
        $this->assertNull($k->fresh()->anonymisiert_am);
    }

    public function test_changes_nobody_took_over_are_deleted_90_days_after_the_round_ended(): void
    {
        $alt = SelbstpflegeRunde::create(['titel' => 'Alt', 'frist' => '2026-01-31', 'gueltig_bis' => today()->subDays(91)]);
        $neu = SelbstpflegeRunde::create(['titel' => 'Neu', 'frist' => '2026-01-31', 'gueltig_bis' => today()->subDays(10)]);
        $anfrage = fn ($runde, $status) => SelbstpflegeAnfrage::create([
            'runde_id' => $runde->id, 'kontakt_id' => Kontakt::factory()->create()->id, 'token' => 't', 'token_hash' => bin2hex(random_bytes(32)),
            'code' => 'c', 'code_hash' => bin2hex(random_bytes(32)), 'status' => $status, 'aenderungen' => ['ort' => ['Bern', 'Thun']], 'nachricht' => 'Hallo',
        ]);
        $verfaellt = $anfrage($alt, 'eingereicht');
        $abgelehnt = $anfrage($alt, 'abgelehnt');
        $uebernommen = $anfrage($alt, 'uebernommen');
        $frisch = $anfrage($neu, 'eingereicht');

        Artisan::call('datenschutz:aufraeumen');

        $this->assertSame(['verfallen', null, null], [$verfaellt->fresh()->status, $verfaellt->fresh()->aenderungen, $verfaellt->fresh()->nachricht]);
        $this->assertSame(['abgelehnt', null], [$abgelehnt->fresh()->status, $abgelehnt->fresh()->aenderungen]);
        $this->assertNotNull($uebernommen->fresh()->aenderungen);
        $this->assertSame('eingereicht', $frisch->fresh()->status);
    }
}
