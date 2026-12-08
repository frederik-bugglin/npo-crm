<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Organisation;
use App\Models\Sicherung;
use App\Models\User;
use App\Services\Betrieb\Sicherungslauf;
use App\Support\Aktualisierung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AktualisierungTest extends TestCase
{
    use RefreshDatabase;

    private string $ordner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->ordner = sys_get_temp_dir().'/npo-update-'.uniqid();
        File::makeDirectory("{$this->ordner}/migrations", 0755, true);
        file_put_contents("{$this->ordner}/migrations/2099_01_01_000000_neue_tabelle.php", <<<'PHP'
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;
            return new class extends Migration {
                public function up(): void { Schema::create('test_update', fn (Blueprint $t) => $t->id()); }
                public function down(): void { Schema::dropIfExists('test_update'); }
            };
            PHP);
        $this->app->instance(Aktualisierung::class, new Aktualisierung(app('migrator'), $this->ordner, [database_path('migrations'), "{$this->ordner}/migrations"]));
        config(['app.version' => '0.2.0']);
        $this->admin = User::factory()->create(['rolle' => Rolle::Administration]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ordner);
        File::deleteDirectory(Sicherungslauf::ordner());
        parent::tearDown();
    }

    public function test_after_new_files_the_administration_is_led_to_the_update_and_others_see_a_notice(): void
    {
        $this->actingAs($this->admin)->get('/kontakte')->assertRedirect('/aktualisieren');
        $this->get('/aktualisieren')->assertOk()->assertSee('Update auf Version 0.2.0')->assertSee('1 Schritt');

        $this->actingAs(User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]))
            ->get('/kontakte')->assertStatus(503)->assertSee('wird gerade aktualisiert');

        config(['app.cron_token' => 'token-1234567890']);
        $this->get('/cron/token-1234567890')->assertSee('Update ausstehend');
    }

    public function test_the_update_backs_up_first_then_migrates_step_by_step(): void
    {
        $this->actingAs($this->admin)->post('/aktualisieren')->assertRedirect('/aktualisieren');
        $this->assertSame('update', Sicherung::sole()->anlass);

        for ($i = 0; $i < 100; $i++) {
            $d = $this->postJson('/aktualisieren/weiter')->json();
            if ($d['phase'] === 'fertig') {
                break;
            }
        }

        $this->assertSame('fertig', $d['phase']);
        $this->assertSame('fertig', Sicherung::sole()->status);
        $this->assertFalse(Sicherung::sole()->mit_dateien);
        $this->assertTrue(Schema::hasTable('test_update'));
        $this->assertSame('0.2.0', trim(file_get_contents("{$this->ordner}/schema-version.txt")));
        $this->get('/kontakte')->assertOk();
    }

    public function test_a_failing_step_stops_the_update_and_says_what_to_do(): void
    {
        file_put_contents("{$this->ordner}/migrations/2099_01_02_000000_kaputt.php", "<?php\nreturn new class extends Illuminate\\Database\\Migrations\\Migration { public function up(): void { throw new RuntimeException('Spalte fehlt'); } };\n");

        $this->actingAs($this->admin)->post('/aktualisieren');
        for ($i = 0; $i < 100; $i++) {
            $d = $this->postJson('/aktualisieren/weiter')->json();
            if (in_array($d['phase'], ['fertig', 'fehler'], true)) {
                break;
            }
        }

        $this->assertSame('fehler', $d['phase']);
        $this->assertStringContainsString('kaputt', $d['meldung']);
        $this->assertStringContainsString('Sicherung', $d['meldung']);
        $this->get('/aktualisieren')->assertSee('Erneut versuchen');
    }

    public function test_without_pending_migrations_nothing_is_in_the_way(): void
    {
        File::delete("{$this->ordner}/migrations/2099_01_01_000000_neue_tabelle.php");

        $this->actingAs($this->admin)->get('/kontakte')->assertOk();
        $this->assertSame('0.2.0', trim(file_get_contents("{$this->ordner}/schema-version.txt")));
    }

    public function test_only_the_administration_runs_the_update(): void
    {
        $kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);

        $this->actingAs($kasse)->post('/aktualisieren')->assertForbidden();
        $this->postJson('/aktualisieren/weiter')->assertForbidden();

        // With several organisations, their administrators only see the notice.
        Organisation::create(['name' => 'Andere']);
        $this->actingAs($this->admin)->get('/kontakte')->assertStatus(503);
        $this->post('/aktualisieren')->assertForbidden();
    }
}
