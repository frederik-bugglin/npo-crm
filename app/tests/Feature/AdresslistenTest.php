<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Haushalt;
use App\Models\Kategorie;
use App\Models\Kontakt;
use App\Models\Mitgliedschaftstyp;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\User;
use App\Services\Kontakte\Adresslisten;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdresslistenTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Kategorie $vorstand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->vorstand = Kategorie::where('name', 'Vorstand')->sole();
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function person(string $vorname, array $mehr = []): Kontakt
    {
        $k = Kontakt::factory()->create([
            'typ' => 'person', 'anrede' => 'frau', 'titel' => null, 'vorname' => $vorname, 'nachname' => 'Muster', 'firma' => null, 'email' => null,
            'telefon' => null, 'adresszusatz' => null, 'postfach' => null, 'haushalt_id' => null, 'anredeform' => null, 'sprache' => 'de',
            'strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH', ...$mehr,
        ]);
        $this->vorstand->kontakte()->attach($k);

        return $k;
    }

    private function mitglied(Kontakt $k, array $werte = []): void
    {
        $typ = Mitgliedschaftstyp::firstOrCreate(['name' => 'Aktiv'], ['beitrag_rappen' => 5000]);
        $k->mitgliedschaften()->create(['mitgliedschaftstyp_id' => $typ->id, 'beginn' => '2020-01-01', ...$werte]);
    }

    private function csv(string $liste): array
    {
        $inhalt = $this->get('/adresslisten/adressen.csv?liste='.$liste)->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $inhalt);
        $zeilen = array_map(fn ($z) => str_getcsv($z, ';', '"', '\\'), explode("\n", trim(substr($inhalt, 3))));
        $kopf = array_shift($zeilen);

        return array_map(fn ($z) => array_combine($kopf, $z), $zeilen);
    }

    public function test_every_organisation_starts_with_the_usual_lists(): void
    {
        $this->assertEqualsCanonicalizing(Kategorie::STANDARD, Kategorie::pluck('name')->all());
        $this->assertSame(0, Protokoll::where('objekt_typ', 'Kategorie')->count());

        $this->get('/adresslisten')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('adresslisten/index')
            ->where('listen', fn ($l) => collect($l)->pluck('name')->all() === ['Mitglieder', 'Freiwillige', 'Mitarbeitende', 'Stiftungen', 'Vorstand']));
    }

    public function test_the_migration_adds_only_missing_categories(): void
    {
        Kategorie::query()->delete();
        $eigene = Kategorie::create(['name' => 'vorstand']);

        (require database_path('migrations/2026_12_11_000200_add_standard_kategorien.php'))->up();

        $this->assertEqualsCanonicalizing(['vorstand', 'Mitarbeitende', 'Freiwillige', 'Stiftungen'], Kategorie::pluck('name')->all());
        $this->assertTrue($eigene->fresh()->exists);
    }

    public function test_a_new_category_becomes_a_list_and_counts_match_the_contact_list(): void
    {
        $this->post('/stammdaten/kategorien', ['name' => 'Chor']);
        $aktiv = $this->person('Anna');
        $this->mitglied($aktiv);
        $this->mitglied($this->person('Berta'), ['ende' => '2021-12-31']);
        $this->person('Clara', ['keine_post' => true]);

        $this->get('/adresslisten')->assertInertia(fn (AssertableInertia $p) => $p->where('listen', function ($l) {
            $l = collect($l)->keyBy('name');

            return $l->has('Chor') && $l['Mitglieder']['anzahl'] === 1 && $l['Vorstand']['anzahl'] === 3 && $l['Vorstand']['etiketten'] === 2;
        }));
        $this->get('/kontakte?mitgliedschaft=aktiv')->assertInertia(fn (AssertableInertia $p) => $p->has('kontakte.data', 1)->where('kontakte.data.0.id', $aktiv->id));
        $this->get('/kontakte?kategorie='.$this->vorstand->id)->assertInertia(fn (AssertableInertia $p) => $p->has('kontakte.data', 3));
    }

    public function test_the_csv_holds_addresses_but_no_notes_and_is_logged(): void
    {
        $this->user->organisation->update(['anredeform' => 'du']);
        $this->person('Anna', ['email' => 'anna@example.org', 'telefon' => '+41 44 000 00 00', 'notiz' => 'Vertraulich', 'geburtsdatum' => '1980-05-17']);
        $this->person('Berta', ['anredeform' => 'sie', 'keine_post' => true, 'nachname' => '=1+1']);

        $zeilen = $this->csv("kategorie:{$this->vorstand->id}");

        $anna = collect($zeilen)->firstWhere('Vorname', 'Anna');
        $this->assertSame(['Frau', '8000', '+41 44 000 00 00', 'Ja', 'Ja'], [$anna['Anrede'], $anna['PLZ'], $anna['Telefon'], $anna['Per E-Mail'], $anna['Per Post']]);
        $this->assertStringContainsString('Anna', $anna['Briefanrede']);
        $berta = collect($zeilen)->firstWhere('Vorname', 'Berta');
        $this->assertSame(["'=1+1", 'Nein', 'Nein'], [$berta['Nachname'], $berta['Per E-Mail'], $berta['Per Post']]);
        $this->assertStringContainsString('Frau', $berta['Briefanrede']);
        $alles = json_encode($zeilen);
        $this->assertStringNotContainsString('Vertraulich', $alles);
        $this->assertStringNotContainsString('1980', $alles);

        $eintrag = Protokoll::where('objekt_typ', 'Adressliste')->sole();
        $this->assertSame(['exportiert (CSV)', 'Vorstand', $this->user->id], [$eintrag->aktion, $eintrag->bezeichnung, $eintrag->user_id]);
    }

    public function test_a_household_shares_a_label_and_people_without_post_are_left_out(): void
    {
        $haus = Haushalt::create(['name' => 'Muster']);
        $this->person('Anna', ['haushalt_id' => $haus->id]);
        $this->person('Beat', ['haushalt_id' => $haus->id, 'anrede' => 'herr']);
        $this->person('Carl', ['haushalt_id' => $haus->id, 'strasse' => 'Anderswo 2']);
        $this->person('Dora', ['keine_post' => true]);
        $this->person('Emil', ['adresse_ungueltig' => true]);
        $listen = app(Adresslisten::class);

        $etiketten = $listen->etiketten($listen->kontakte("kategorie:{$this->vorstand->id}"))
            ->map(fn ($p) => $listen->adresse($p, $this->user->organisation));

        $this->assertCount(2, $etiketten);
        $this->assertSame(['Anna und Beat Muster', 'Gasse 1', '8000 Zürich'], $etiketten[0]);
        $this->assertContains('Anderswo 2', $etiketten[1]);

        $pdf = $this->get("/adresslisten/etiketten.pdf?liste=kategorie:{$this->vorstand->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(1, Protokoll::where('aktion', 'exportiert (Etiketten)')->count());
    }

    public function test_labels_fill_whole_sheets(): void
    {
        foreach (range(1, 25) as $i) {
            $this->person("Person {$i}");
        }

        $pdf = $this->get("/adresslisten/etiketten.pdf?liste=kategorie:{$this->vorstand->id}")->assertOk()->getContent();

        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdf));
        $this->get("/adresslisten/etiketten.pdf?liste=kategorie:{$this->vorstand->id}&teil=2")->assertRedirect('/adresslisten')->assertSessionHas('fehler');
    }

    public function test_a_list_is_preselected_for_a_circular_letter(): void
    {
        $this->get("/rundschreiben/neu?auswahl=kategorie:{$this->vorstand->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('rundschreiben.auswahl', "kategorie:{$this->vorstand->id}"));
        $this->get('/rundschreiben/neu')->assertInertia(fn (AssertableInertia $p) => $p->where('rundschreiben.auswahl', 'mitglieder'));
        $this->get('/rundschreiben/neu?auswahl=kategorie:999999')->assertInertia(fn (AssertableInertia $p) => $p->where('rundschreiben.auswahl', ''));
    }

    public function test_exports_need_editing_rights_and_stay_within_the_organisation(): void
    {
        $this->person('Anna');
        $fremdeOrg = Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF']);
        $fremdeListe = DB::table('kategorien')->where('organisation_id', $fremdeOrg->id)->value('id');

        $this->get('/adresslisten/adressen.csv?liste=alle')->assertNotFound();
        $this->get("/adresslisten/adressen.csv?liste=kategorie:{$fremdeListe}")->assertNotFound();
        $this->get("/adresslisten/etiketten.pdf?liste=kategorie:{$fremdeListe}")->assertNotFound();

        foreach ([Rolle::Lesen, Rolle::Revision] as $rolle) {
            $nurLesen = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => $rolle]);
            foreach (['/adresslisten', '/adresslisten/adressen.csv?liste=mitglieder', '/adresslisten/etiketten.pdf?liste=mitglieder'] as $pfad) {
                $this->assertNotSame(200, $this->actingAs($nurLesen)->get($pfad)->status());
            }
        }
        $this->assertSame(0, Protokoll::where('objekt_typ', 'Adressliste')->count());
    }

    public function test_text_cells_cannot_start_a_formula(): void
    {
        $this->assertSame(["'=A1", "'@x", "'+1-2", '+41 44 000 00 00', '-12.50', 'Anna', null, 5],
            array_map(Csv::zelle(...), ['=A1', '@x', '+1-2', '+41 44 000 00 00', '-12.50', 'Anna', null, 5]));
    }
}
