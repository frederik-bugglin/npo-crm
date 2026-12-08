<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Sicherung;
use App\Models\User;
use App\Services\Betrieb\Sicherungslauf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use ZipArchive;

class SicherungTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['rolle' => Rolle::Administration]);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(Sicherungslauf::ordner());
        File::deleteDirectory(storage_path('app/private/test-sicherung'));
        parent::tearDown();
    }

    /** @return array<string, string> entry name => content */
    private function inhalt(Sicherung $s): array
    {
        $zip = new ZipArchive;
        $zip->open(app(Sicherungslauf::class)->datei($s));
        $inhalt = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $inhalt[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $inhalt;
    }

    public function test_a_backup_holds_every_row_and_file_even_when_split_into_many_small_steps(): void
    {
        Kontakt::factory()->count(7)->create();
        File::ensureDirectoryExists(storage_path('app/private/test-sicherung'));
        file_put_contents(storage_path('app/private/test-sicherung/logo.png'), 'bild');

        // Tiny steps force many continuations, as on a slow host.
        $lauf = new Sicherungslauf(budgetSekunden: 0, zeilenProAbfrage: 3, dateienProSchritt: 1);
        $s = $lauf->starte('manuell', $this->user->id);
        $schritte = 0;
        while ($s->laeuft() && $schritte++ < 500) {
            $s = $lauf->weiter($s);
        }

        $this->assertSame('fertig', $s->status);
        $this->assertGreaterThan(10, $schritte);
        $inhalt = $this->inhalt($s);
        $zeilen = collect($inhalt)->filter(fn ($v, $k) => str_starts_with($k, 'datenbank/kontakte/'))->implode('');
        $this->assertSame(7, substr_count($zeilen, "\n"));
        $this->assertSame('bild', $inhalt['dateien/test-sicherung/logo.png']);
        $manifest = json_decode($inhalt['manifest.json'], true);
        $this->assertSame(config('app.version'), $manifest['version']);
        $this->assertNotContains('sessions', $manifest['tabellen']);
        $this->assertFalse(collect($inhalt)->keys()->contains(fn ($k) => str_starts_with($k, 'dateien/../')));
    }

    public function test_the_page_starts_drives_and_offers_the_download(): void
    {
        $this->get('/sicherungen')->assertInertia(fn (AssertableInertia $p) => $p->component('sicherungen/index')->where('sicherungen', []));

        $this->post('/sicherungen', ['mit_dateien' => false])->assertRedirect();
        $s = Sicherung::sole();
        while ($s->fresh()->laeuft()) {
            $this->post("/sicherungen/{$s->id}/weiter");
        }

        $this->get("/sicherungen/{$s->id}/download")->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertFalse($s->fresh()->mit_dateien);
    }

    public function test_only_the_administration_of_a_single_organisation_may_back_up(): void
    {
        $this->actingAs(User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Kasse]))->get('/sicherungen')->assertForbidden();

        // With several organisations a backup would hand out the others' data.
        Organisation::create(['name' => 'Andere']);
        $this->actingAs($this->user)->get('/sicherungen')->assertForbidden();
    }

    public function test_only_the_newest_backups_are_kept(): void
    {
        $lauf = app(Sicherungslauf::class);
        for ($i = 0; $i < Sicherungslauf::BEHALTEN + 2; $i++) {
            $lauf->komplett('manuell', null, false);
        }

        $this->assertSame(Sicherungslauf::BEHALTEN, Sicherung::count());
        $this->assertCount(Sicherungslauf::BEHALTEN, File::files(Sicherungslauf::ordner()));
    }

    public function test_cron_continues_a_running_backup(): void
    {
        $s = (new Sicherungslauf(budgetSekunden: 0, zeilenProAbfrage: 1))->starte('manuell');
        config(['app.cron_token' => 'token-1234567890']);

        for ($i = 0; $i < 300 && $s->fresh()->laeuft(); $i++) {
            $this->travel(1)->minutes();
            $this->get('/cron/token-1234567890')->assertOk();
        }

        $this->assertSame('fertig', $s->fresh()->status);
    }
}
