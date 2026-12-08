<?php

namespace App\Support;

use App\Enums\Rolle;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

/**
 * First installation from the browser: checks the hosting, sets up the database, creates the
 * organisation and its first administrator and only then writes .env. Without an APP_KEY the
 * application counts as not installed.
 */
class Installation
{
    /** PHP extensions the application and its libraries need. */
    public const ERWEITERUNGEN = ['bcmath', 'ctype', 'dom', 'fileinfo', 'filter', 'gd', 'iconv', 'json', 'mbstring', 'openssl', 'pdo', 'session', 'tokenizer', 'xml', 'zip'];

    public function __construct(private ?string $envPfad = null, private ?string $sqlitePfad = null, private ?string $ordner = null)
    {
        $this->envPfad ??= base_path('.env');
        $this->sqlitePfad ??= database_path('npo-crm.sqlite');
        $this->ordner ??= storage_path('app');
    }

    /**
     * Whoever reaches a fresh upload first must not take it over: the installer asks for a code
     * that is written to a file only readable over FTP (storage/ is never served).
     */
    public function codeDatei(): string
    {
        return $this->ordner.'/installationscode.txt';
    }

    public function code(): string
    {
        $datei = $this->codeDatei();
        if (! is_file($datei)) {
            @file_put_contents($datei, strtoupper(bin2hex(random_bytes(6)))."\n", LOCK_EX);
        }

        return trim((string) @file_get_contents($datei));
    }

    public function codeStimmt(string $eingabe): bool
    {
        $code = $this->code();

        return $code !== '' && hash_equals($code, strtoupper(preg_replace('/\s+/', '', $eingabe)));
    }

    public static function istInstalliert(): bool
    {
        return filled(config('app.key'));
    }

    /** Installing is possible only on a fresh upload: no key and no .env yet. */
    public function moeglich(): bool
    {
        return ! self::istInstalliert() && ! file_exists($this->envPfad);
    }

    /** @return list<array{text: string, ok: bool}> */
    public function voraussetzungen(): array
    {
        $liste = [['text' => 'PHP 8.2 oder neuer (vorhanden: '.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>=')]];
        foreach (self::ERWEITERUNGEN as $e) {
            $liste[] = ['text' => "PHP-Erweiterung {$e}", 'ok' => extension_loaded($e)];
        }
        $liste[] = ['text' => 'Datenbank-Treiber MySQL/MariaDB oder SQLite', 'ok' => extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite')];
        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache'), 'Programmordner (für .env)' => dirname($this->envPfad)] as $name => $pfad) {
            $liste[] = ['text' => "Schreibrecht: {$name}", 'ok' => is_writable($pfad)];
        }

        return $liste;
    }

    public function bereit(): bool
    {
        return collect($this->voraussetzungen())->every(fn ($v) => $v['ok']);
    }

    /**
     * @param  array<string, mixed>  $d  validated form data
     * @return array{cron_token: string}
     */
    public function installiere(array $d, string $url): array
    {
        if (! $this->moeglich()) {
            throw new RuntimeException('npo-crm ist bereits installiert.');
        }

        // Only one installation at a time; a second request in parallel stops here.
        $sperre = @fopen($this->ordner.'/installation.lock', 'x');
        if ($sperre === false) {
            throw new RuntimeException('Gerade läuft schon eine Installation. Warte einen Moment und lade die Seite neu. Hängt sie, lösche per FTP die Datei storage/app/installation.lock.');
        }
        try {
            return $this->installiereGesperrt($d, $url);
        } finally {
            fclose($sperre);
            @unlink($this->ordner.'/installation.lock');
        }
    }

    /** @return array{cron_token: string} */
    private function installiereGesperrt(array $d, string $url): array
    {
        $verbindung = $this->verbindung($d);
        $this->pruefeVerbindung($verbindung);

        $schluessel = 'base64:'.base64_encode(random_bytes(32));
        $cronToken = Str::random(40);
        // Built before the database changes, so a mistake here leaves nothing half done.
        $text = $this->envText($d, $verbindung, $schluessel, $cronToken, $url);
        $vorher = [config('database.default'), config('app.key')];
        config(['app.key' => $schluessel, 'database.default' => 'installation', 'database.connections.installation' => $verbindung]);
        try {
            $this->richteDatenbankEin($d);
        } finally {
            // The real key and connection take effect with .env on the next request.
            config(['database.default' => $vorher[0], 'app.key' => $vorher[1]]);
            app()->forgetInstance('encrypter');
        }

        // A fresh database is up to date: no update pending.
        @file_put_contents($this->ordner.'/schema-version.txt', config('app.version')."\n", LOCK_EX);

        $this->schreibeEnv($text);

        return ['cron_token' => $cronToken];
    }

    /** Runs on the new connection, which is the default only for the duration of the call. */
    private function richteDatenbankEin(array $d): void
    {
        app()->forgetInstance('encrypter');
        DB::purge('installation');
        $schema = DB::connection('installation')->getSchemaBuilder();
        if ($schema->hasTable('users') && DB::connection('installation')->table('users')->exists()) {
            throw new RuntimeException('Diese Datenbank enthält bereits Benutzer. Wähle eine leere Datenbank.');
        }

        if (Artisan::call('migrate', ['--force' => true, '--database' => 'installation']) !== 0) {
            throw new RuntimeException('Die Datenbank liess sich nicht einrichten: '.trim(Artisan::output()));
        }

        DB::connection('installation')->transaction(function () use ($d) {
            $o = Organisation::create(['name' => $d['organisation'], 'land' => $d['land'], 'waehrung' => $d['land'] === 'CH' ? 'CHF' : 'EUR']);
            User::create([
                'name' => $d['name'], 'email' => $d['email'], 'password' => $d['passwort'],
                'organisation_id' => $o->id, 'rolle' => Rolle::Administration, 'email_verified_at' => now(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    private function verbindung(array $d): array
    {
        if ($d['db'] === 'sqlite') {
            $datei = $this->sqlitePfad;
            if (! file_exists($datei)) {
                touch($datei);
            }

            return ['driver' => 'sqlite', 'database' => $datei, 'prefix' => '', 'foreign_key_constraints' => true];
        }

        return [
            'driver' => 'mysql', 'host' => $d['db_host'], 'port' => (int) $d['db_port'], 'database' => $d['db_name'],
            'username' => $d['db_benutzer'], 'password' => (string) ($d['db_passwort'] ?? ''),
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true, 'engine' => null,
        ];
    }

    private function pruefeVerbindung(array $v): void
    {
        if ($v['driver'] === 'sqlite') {
            return;
        }
        try {
            new PDO("mysql:host={$v['host']};port={$v['port']};dbname={$v['database']}", $v['username'], $v['password'], [PDO::ATTR_TIMEOUT => 5]);
        } catch (\PDOException $e) {
            report($e);
            throw new RuntimeException('Keine Verbindung zur Datenbank. Prüfe Server, Port, Name, Benutzer und Passwort.');
        }
    }

    private function envText(array $d, array $v, string $schluessel, string $cronToken, string $url): string
    {
        $mail = filled($d['mail_host'] ?? null)
            ? ['MAIL_MAILER' => 'smtp', 'MAIL_HOST' => $d['mail_host'], 'MAIL_PORT' => ($d['mail_port'] ?? null) ?: '587', 'MAIL_USERNAME' => $d['mail_benutzer'] ?? '', 'MAIL_PASSWORD' => $d['mail_passwort'] ?? '', 'MAIL_FROM_ADDRESS' => ($d['mail_absender'] ?? null) ?: $d['email']]
            : ['MAIL_MAILER' => 'log', 'MAIL_FROM_ADDRESS' => $d['email']];
        $db = $v['driver'] === 'sqlite'
            ? ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $v['database']]
            : ['DB_CONNECTION' => 'mysql', 'DB_HOST' => $v['host'], 'DB_PORT' => (string) $v['port'], 'DB_DATABASE' => $v['database'], 'DB_USERNAME' => $v['username'], 'DB_PASSWORD' => $v['password']];

        $werte = [
            'APP_NAME' => 'npo-crm', 'APP_ENV' => 'production', 'APP_KEY' => $schluessel, 'APP_DEBUG' => 'false', 'APP_URL' => $url,
            'APP_LOCALE' => 'de', 'LOG_CHANNEL' => 'daily', 'LOG_DAILY_DAYS' => '14',
            ...$db,
            'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'database',
            ...$mail, 'MAIL_FROM_NAME' => $d['organisation'],
            'CRON_TOKEN' => $cronToken,
        ];

        // Double quotes with \, " and $ escaped: phpdotenv reads every value back unchanged (passwords included).
        return collect($werte)->map(fn ($w, $k) => $k.'="'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], (string) $w).'"')->implode("\n")."\n";
    }

    private function schreibeEnv(string $text): void
    {

        // 'x' never overwrites: an existing .env means someone else finished first.
        $datei = @fopen($this->envPfad, 'x');
        if ($datei === false || fwrite($datei, $text) !== strlen($text)) {
            throw new RuntimeException('Die Datei .env liess sich nicht anlegen.');
        }
        fclose($datei);
        @chmod($this->envPfad, 0640);
        @unlink($this->codeDatei());
    }
}
