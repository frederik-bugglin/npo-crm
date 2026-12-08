<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Haushalt;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Spende;
use App\Models\User;
use App\Services\Umzug\CsvImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class UmzugTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function hochladen(string $inhalt, string $art = 'kontakte'): string
    {
        $antwort = $this->post('/umzug', ['art' => $art, 'datei' => UploadedFile::fake()->createWithContent('export.csv', $inhalt)]);
        $antwort->assertRedirect();
        preg_match('#/umzug/([0-9a-f-]{36})#', $antwort->headers->get('Location'), $m);

        return $m[1];
    }

    public function test_columns_are_recognised_and_contacts_with_memberships_and_households_are_imported(): void
    {
        Mitgliedschaftstyp::create(['name' => 'Aktivmitglied', 'beitrag_rappen' => 5000, 'aktiv' => true]);
        $csv = "Anrede;Vorname;Name;Strasse;PLZ;Ort;E-Mail;Kategorie;Eintritt;Familie\n"
            ."Frau;Anna;Muster;Dorfstrasse 1;3000;Bern;anna@example.org;Aktivmitglied;01.03.2015;F1\n"
            ."Herr;Beat;Muster;Dorfstrasse 1;3000;Bern;;Passivmitglied;2019;F1\n";
        $id = $this->hochladen($csv);

        $this->get("/umzug/{$id}?art=kontakte")->assertInertia(fn (AssertableInertia $p) => $p
            ->component('umzug/pruefen')
            ->where('zuordnung.2', 'nachname')->where('zuordnung.7', 'mitgliedschaft')->where('zuordnung.9', 'haushalt')
            ->where('zahlen.ok', 2)->where('neueTypen', ['Passivmitglied']));

        $this->post("/umzug/{$id}", ['art' => 'kontakte'])->assertRedirect('/kontakte')->assertSessionHas('status', '2 Kontakte importiert.');

        $anna = Kontakt::where('email', 'anna@example.org')->first();
        $this->assertSame(['frau', 'CH', '2015-03-01'], [$anna->anrede, $anna->land, $anna->mitgliedschaften()->first()->beginn->format('Y-m-d')]);
        $this->assertSame(1, Haushalt::count());
        $this->assertSame(2, Kontakt::whereNotNull('haushalt_id')->count());
        $this->assertSame(2, Mitgliedschaft::count());
        $this->assertTrue(Mitgliedschaftstyp::where('name', 'Passivmitglied')->exists());
        Storage::disk('local')->assertMissing("importe/organisation-{$this->user->organisation_id}/{$id}.csv");
    }

    public function test_rows_with_errors_and_duplicates_are_skipped_unless_duplicates_are_wanted(): void
    {
        Kontakt::factory()->create(['email' => 'da@example.org']);
        $csv = "Nachname,Vorname,E-Mail,PLZ,Land\n"
            ."Schon,Da,da@example.org,3000,CH\n"
            .",Ohne,ohne@example.org,3000,CH\n"
            ."Neu,Nina,nina@example.org,123,CH\n"
            ."Gut,Gabi,gabi@example.org,8000,Schweiz\n"
            ."Gut,Gabi,gabi@example.org,8000,CH\n";
        $id = $this->hochladen($csv);

        $this->get("/umzug/{$id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('zahlen', ['zeilen' => 5, 'ok' => 1, 'dubletten' => 2, 'fehler' => 2])
            ->where('probleme.0.dublette', 'bestand')->where('probleme.3.dublette', 'datei'));

        $this->post("/umzug/{$id}", ['art' => 'kontakte']);
        $this->assertSame(1, Kontakt::where('email', 'gabi@example.org')->count());
        $this->assertSame(1, Kontakt::where('email', 'da@example.org')->count());
        $this->assertFalse(Kontakt::where('email', 'nina@example.org')->exists());
    }

    public function test_duplicates_can_be_created_on_request(): void
    {
        Kontakt::factory()->create(['email' => 'da@example.org']);
        $id = $this->hochladen("Nachname;E-Mail\nSchon;da@example.org\n");

        $this->post("/umzug/{$id}", ['art' => 'kontakte', 'dubletten_anlegen' => true]);

        $this->assertSame(2, Kontakt::where('email', 'da@example.org')->count());
    }

    public function test_a_manual_column_mapping_overrides_the_guess(): void
    {
        $id = $this->hochladen("Spalte A;Spalte B\nMeier;meier@example.org\n");
        $this->get("/umzug/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.fehler', 1));

        $this->post("/umzug/{$id}", ['art' => 'kontakte', 'zuordnung' => ['0' => 'nachname', '1' => 'email']]);

        $this->assertTrue(Kontakt::where('nachname', 'Meier')->where('email', 'meier@example.org')->exists());
    }

    public function test_dates_are_read_in_common_formats_and_impossible_dates_are_errors(): void
    {
        $id = $this->hochladen("Nachname;Geburtsdatum\nA;1.3.1980\nB;1980-03-01\nC;31.02.1980\n");

        $this->get("/umzug/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.ok', 2)->where('probleme.0.fehler.0', 'Datum «31.02.1980» nicht lesbar'));
        $this->post("/umzug/{$id}", ['art' => 'kontakte']);

        $this->assertSame(['1980-03-01', '1980-03-01'], Kontakt::orderBy('nachname')->get()->map(fn ($k) => $k->geburtsdatum->format('Y-m-d'))->all());
    }

    public function test_windows_encoded_files_are_read(): void
    {
        $id = $this->hochladen(mb_convert_encoding("Nachname;Ort\nMüller;Zürich\n", 'Windows-1252', 'UTF-8'));

        $this->post("/umzug/{$id}", ['art' => 'kontakte']);

        $this->assertSame('Zürich', Kontakt::where('nachname', 'Müller')->value('ort'));
    }

    public function test_donations_of_earlier_years_are_matched_to_existing_contacts(): void
    {
        $k = Kontakt::factory()->create(['email' => 'spender@example.org']);
        $csv = "E-Mail;Betrag;Datum;Zweck\nspender@example.org;1'250.50;15.06.2024;Orgel\nunbekannt@example.org;50;2024-01-01;\n";
        $id = $this->hochladen($csv, 'spenden');

        $this->get("/umzug/{$id}?art=spenden")->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.ok', 1)->where('zahlen.fehler', 1));
        $this->post("/umzug/{$id}", ['art' => 'spenden'])->assertRedirect('/verdankungen');

        $s = Spende::sole();
        $this->assertSame([$k->id, 125050, '2024-06-15', 'csv', 'nicht_noetig'], [$s->kontakt_id, $s->betrag_rappen, $s->datum->format('Y-m-d'), $s->herkunft, $s->dank_status]);
    }

    public function test_uploads_of_other_organisations_and_non_administrators_are_refused(): void
    {
        $id = $this->hochladen("Nachname\nMeier\n");

        $this->actingAs($this->fremderBenutzer())->get("/umzug/{$id}")->assertNotFound();
        $this->actingAs(User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Kasse]))->get('/umzug')->assertForbidden();
    }

    public function test_the_template_lists_the_recognised_columns(): void
    {
        $inhalt = $this->get('/umzug/vorlage/kontakte')->assertOk()->streamedContent();

        $this->assertStringContainsString('Vorname;Nachname', $inhalt);
    }

    public function test_the_own_templates_are_recognised_column_by_column(): void
    {
        foreach (['kontakte', 'spenden'] as $art) {
            $kopf = str_getcsv(trim(substr($this->get("/umzug/vorlage/{$art}")->streamedContent(), 3)), ';');
            $this->assertCount(count($kopf), app(CsvImport::class)->vorschlag($kopf, $art), $art);
        }
    }

    public function test_importing_donations_twice_does_not_double_them_and_a_second_click_on_the_same_file_does_nothing(): void
    {
        Kontakt::factory()->create(['email' => 'spender@example.org']);
        $csv = "E-Mail;Betrag;Datum\nspender@example.org;50;15.06.2024\nspender@example.org;50;15.06.2024\n";
        $id = $this->hochladen($csv, 'spenden');

        $this->get("/umzug/{$id}?art=spenden")->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.ok', 1)->where('zahlen.dubletten', 1));
        $this->post("/umzug/{$id}", ['art' => 'spenden']);
        $this->post("/umzug/{$id}", ['art' => 'spenden'])->assertNotFound();
        $this->assertSame(1, Spende::count());

        $nochmals = $this->hochladen($csv, 'spenden');
        $this->get("/umzug/{$nochmals}?art=spenden")->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.ok', 0)->where('zahlen.dubletten', 2));
        $this->post("/umzug/{$nochmals}", ['art' => 'spenden']);
        $this->assertSame(1, Spende::count());
    }

    public function test_a_donation_matching_two_contacts_is_not_guessed(): void
    {
        Kontakt::factory()->count(2)->create(['email' => 'familie@example.org']);
        $id = $this->hochladen("E-Mail;Betrag;Datum\nfamilie@example.org;50;15.06.2024\n", 'spenden');

        $this->get("/umzug/{$id}?art=spenden")->assertInertia(fn (AssertableInertia $p) => $p->where('zahlen.ok', 0)->where('zahlen.fehler', 1)
            ->where('probleme.0.fehler.0', fn ($f) => str_contains($f, 'Mehrere')));
    }
}
