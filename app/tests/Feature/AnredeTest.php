<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Anrede;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\User;
use App\Support\StandardVorlagen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AnredeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function person(array $werte = []): array
    {
        return $werte + ['typ' => 'person', 'nachname' => 'Muster', 'vorname' => 'Anna', 'land' => 'CH', 'sprache' => 'de'];
    }

    private function familie(): Anrede
    {
        $texte = [
            'de' => ['anschrift' => 'Familie', 'sie' => 'Liebe Familie {nachname}', 'du' => ''],
            'fr' => ['anschrift' => 'Famille', 'sie' => 'Chère famille {nachname},', 'du' => ''],
        ];
        $this->post('/stammdaten/anreden', ['name' => 'Familie'])->assertSessionHasNoErrors();
        $a = Anrede::where('name', 'Familie')->sole();
        $this->put("/stammdaten/anreden/{$a->id}", ['name' => 'Familie', 'texte' => $texte])->assertSessionHasNoErrors();

        return $a->fresh();
    }

    public function test_defaults_keep_the_wording_and_a_custom_salutation_is_used_in_letters_per_language(): void
    {
        $this->assertSame(['frau' => 'Frau', 'herr' => 'Herr', 'divers' => 'Ohne Anrede'], Anrede::optionen());
        $this->post('/kontakte', $this->person(['anrede' => 'frau', 'sprache' => 'it']));
        $giulia = Kontakt::sole();
        $this->assertSame('Gentile signora Muster,', StandardVorlagen::kontaktWerte($giulia)['anrede']);
        $this->assertSame('Signora', $giulia->adresszeilen()[0]);

        $familie = $this->familie();
        $this->post('/kontakte', $this->person(['nachname' => 'Rochat', 'anrede' => $familie->schluessel, 'sprache' => 'fr']))->assertSessionHasNoErrors();
        $rochat = Kontakt::where('nachname', 'Rochat')->sole();
        $werte = StandardVorlagen::kontaktWerte($rochat);
        $this->assertSame('Chère famille Rochat,', $werte['anrede']);
        // A blank text falls back to the neutral greeting of the language.
        $this->assertSame('Bonjour Anna,', $werte['anrede_du']);
        $this->assertSame(['Famille', 'Anna Rochat'], array_slice($rochat->adresszeilen(), 0, 2));
        $this->assertSame('Liebe Familie Rochat', StandardVorlagen::kontaktWerte($rochat, 'de')['anrede']);
        // Italian was left blank, so the neutral Italian greeting applies.
        $this->assertSame('Gentile Anna Rochat,', StandardVorlagen::kontaktWerte($rochat, 'it')['anrede']);

        $this->get('/stammdaten')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('anreden.3.name', 'Familie')->where('anreden.3.anzahl', 1)
            ->where('anreden.3.beispiel.fr.sie', 'Chère famille Muster,')
            ->where('anreden.3.beispiel.it.sie', 'Gentile Anna Muster,'));
    }

    public function test_a_used_salutation_cannot_be_deleted_and_names_stay_unique(): void
    {
        $familie = $this->familie();
        $this->post('/stammdaten/anreden', ['name' => 'Familie'])->assertSessionHasErrors('name');
        $this->put("/stammdaten/anreden/{$familie->id}", ['name' => 'Familie', 'texte' => ['de' => ['anschrift' => str_repeat('x', 41)]]])
            ->assertSessionHasErrors('texte.de.anschrift');

        $this->post('/kontakte', $this->person(['anrede' => $familie->schluessel]));
        $this->delete("/stammdaten/anreden/{$familie->id}")->assertSessionHas('fehler');
        $this->assertModelExists($familie);

        Kontakt::sole()->update(['anrede' => 'frau']);
        $this->delete("/stammdaten/anreden/{$familie->id}")->assertSessionHas('status');
        $this->assertModelMissing($familie);
    }

    public function test_only_administration_manages_salutations_and_organisations_stay_apart(): void
    {
        $familie = $this->familie();
        $kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)->post('/stammdaten/anreden', ['name' => 'Dr.'])->assertForbidden();

        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd)->put("/stammdaten/anreden/{$familie->id}", ['name' => 'Fremd'])->assertNotFound();
        $this->actingAs($fremd)->post('/kontakte', $this->person(['anrede' => $familie->schluessel]))->assertSessionHasErrors('anrede');
        // The new organisation got its own defaults.
        $this->assertSame(['frau', 'herr', 'divers'], array_keys(Anrede::optionen()));
    }

    public function test_the_import_matches_a_salutation_by_its_name(): void
    {
        Storage::fake('local');
        $familie = $this->familie();
        $csv = "Anrede;Vorname;Name;PLZ;Ort\nMadame;Claire;Rochat;1000;Lausanne\nFamilie;Hans;Brunner;3000;Bern\nDr.;Eva;Keller;3000;Bern\n";
        $antwort = $this->post('/umzug', ['art' => 'kontakte', 'datei' => UploadedFile::fake()->createWithContent('export.csv', $csv)]);
        preg_match('#/umzug/([0-9a-f-]{36})#', $antwort->headers->get('Location'), $m);
        $this->post("/umzug/{$m[1]}", ['art' => 'kontakte'])->assertSessionHasNoErrors();

        $this->assertSame(['frau', $familie->schluessel, 'divers'], [
            Kontakt::where('nachname', 'Rochat')->value('anrede'),
            Kontakt::where('nachname', 'Brunner')->value('anrede'),
            Kontakt::where('nachname', 'Keller')->value('anrede'),
        ]);
    }
}
