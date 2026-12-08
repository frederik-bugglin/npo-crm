<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Support\Installation;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InstallationTest extends TestCase
{
    use RefreshDatabase;

    private string $ordner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->ordner = sys_get_temp_dir().'/npo-installation-'.uniqid();
        File::makeDirectory($this->ordner);
        $this->app->instance(Installation::class, new Installation("{$this->ordner}/.env", "{$this->ordner}/db.sqlite", $this->ordner));
        config(['app.key' => '']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ordner);
        parent::tearDown();
    }

    private function daten(array $anders = []): array
    {
        return $anders + [
            'code' => app(Installation::class)->code(),
            'organisation' => 'Musikverein Harmonie', 'land' => 'CH', 'name' => 'Petra Muster', 'email' => 'petra@example.org',
            'passwort' => 'ein-langes-pa$$wort"', 'passwort_confirmation' => 'ein-langes-pa$$wort"', 'db' => 'sqlite',
        ];
    }

    public function test_every_page_leads_to_the_installer_until_the_app_is_installed(): void
    {
        $this->get('/login')->assertRedirect('/installieren');
        $this->get('/installieren')->assertOk()->assertSee('npo-crm einrichten')->assertSee('Installieren');
    }

    public function test_the_installer_sets_up_database_organisation_administrator_and_env(): void
    {
        $antwort = $this->post('/installieren', $this->daten());

        $antwort->assertOk()->assertSee('npo-crm ist eingerichtet')->assertSee('/cron/');
        $env = Dotenv::parse(file_get_contents("{$this->ordner}/.env"));
        $this->assertStringStartsWith('base64:', $env['APP_KEY']);
        $this->assertSame(["{$this->ordner}/db.sqlite", 'log', 'false', 'Musikverein Harmonie'], [$env['DB_DATABASE'], $env['MAIL_MAILER'], $env['APP_DEBUG'], $env['MAIL_FROM_NAME']]);
        $this->assertSame(40, strlen($env['CRON_TOKEN']));
        $this->assertStringContainsString($env['CRON_TOKEN'], $antwort->getContent());

        $benutzer = DB::connection('installation')->table('users')->sole();
        $this->assertSame(['petra@example.org', Rolle::Administration->value], [$benutzer->email, $benutzer->rolle]);
        $this->assertTrue(password_verify('ein-langes-pa$$wort"', $benutzer->password));
        $this->assertSame('CHF', DB::connection('installation')->table('organisationen')->value('waehrung'));
    }

    public function test_smtp_without_sender_uses_the_administrators_address(): void
    {
        $this->post('/installieren', $this->daten(['mail_host' => 'smtp.example.org', 'mail_benutzer' => 'kasse']))->assertOk();

        $env = Dotenv::parse(file_get_contents("{$this->ordner}/.env"));
        $this->assertSame(['smtp', 'smtp.example.org', '587', 'petra@example.org'], [$env['MAIL_MAILER'], $env['MAIL_HOST'], $env['MAIL_PORT'], $env['MAIL_FROM_ADDRESS']]);
    }

    public function test_errors_are_shown_on_the_page_without_echoing_passwords(): void
    {
        $antwort = $this->post('/installieren', $this->daten(['email' => 'kein-mail', 'passwort_confirmation' => 'anders', 'db' => 'mysql', 'db_passwort' => 'geheim-db']));

        $antwort->assertStatus(422)->assertSee('Bitte prüfe')->assertSee('href="#email"', false)->assertSee('href="#db_host"', false)->assertDontSee('geheim-db');
        $this->assertFileDoesNotExist("{$this->ordner}/.env");
    }

    public function test_an_unreachable_mysql_database_is_reported_and_nothing_is_written(): void
    {
        $antwort = $this->post('/installieren', $this->daten(['db' => 'mysql', 'db_host' => '127.0.0.1', 'db_port' => 1, 'db_name' => 'x', 'db_benutzer' => 'x']));

        $antwort->assertStatus(422)->assertSee('Keine Verbindung zur Datenbank');
        $this->assertFileDoesNotExist("{$this->ordner}/.env");
    }

    public function test_only_who_knows_the_code_from_the_server_can_install(): void
    {
        $this->get('/installieren')->assertOk()->assertSee('storage/app/installationscode.txt');
        $code = trim(file_get_contents("{$this->ordner}/installationscode.txt"));
        $this->assertSame(12, strlen($code));

        $this->post('/installieren', $this->daten(['code' => 'FALSCH']))->assertStatus(422)->assertSee('Installationscode stimmt nicht');
        $this->assertFileDoesNotExist("{$this->ordner}/.env");

        // Lower case and spaces from copying are fine; the code file is removed afterwards.
        $this->post('/installieren', $this->daten(['code' => ' '.strtolower($code).' ']))->assertOk();
        $this->assertFileDoesNotExist("{$this->ordner}/installationscode.txt");
    }

    public function test_a_second_installation_running_at_the_same_time_is_refused(): void
    {
        touch("{$this->ordner}/installation.lock");

        $this->post('/installieren', $this->daten())->assertStatus(422)->assertSee('läuft schon eine Installation');
        $this->assertFileDoesNotExist("{$this->ordner}/.env");
    }

    public function test_database_server_and_name_must_be_plain_values_and_connection_errors_stay_generic(): void
    {
        $this->post('/installieren', $this->daten(['db' => 'mysql', 'db_host' => 'h;unix_socket=/tmp/x', 'db_port' => 3306, 'db_name' => 'a;b', 'db_benutzer' => 'x']))
            ->assertStatus(422)->assertSee('href="#db_host"', false)->assertSee('href="#db_name"', false);

        $antwort = $this->post('/installieren', $this->daten(['db' => 'mysql', 'db_host' => '127.0.0.1', 'db_port' => 1, 'db_name' => 'x', 'db_benutzer' => 'x']));
        $antwort->assertStatus(422)->assertSee('Keine Verbindung zur Datenbank')->assertDontSee('SQLSTATE');
    }

    public function test_the_installer_is_gone_once_installed(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->get('/installieren')->assertNotFound();
        $this->post('/installieren', $this->daten())->assertNotFound();

        config(['app.key' => '']);
        file_put_contents("{$this->ordner}/.env", 'APP_NAME=x');
        $this->get('/installieren')->assertNotFound();
    }
}
