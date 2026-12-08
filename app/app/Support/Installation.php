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

    public function __construct(private ?string $envPfad = null, private ?string $sqlitePfad = null)
    {
        $this->envPfad ??= base_path('.env');
        $this->sqlitePfad ??= database_path('npo-crm.sqlite');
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

        $verbindung = $this->verbindung($d);
        $this->pruefeVerbindung($verbindung);

        $schluessel = 'base64:'.base64_encode(random_bytes(32));
        $vorher = [config('database.default'), config('app.key')];
        config(['app.key' => $schluessel, 'database.default' => 'installation', 'database.connections.installation' => $verbindung]);
        try {
            $this->richteDatenbankEin($d);
        } finally {
            // The real key and connection take effect with .env on the next request.
            config(['database.default' => $vorher[0], 'app.key' => $vorher[1]]);
            app()->forgetInstance('encrypter');
        }

        $cronToken = Str::random(40);
        $this->schreibeEnv($d, $verbindung, $schluessel, $cronToken, $url);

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
            throw new RuntimeException('Keine Verbindung zur Datenbank. Prüfe Server, Name, Benutzer und Passwort. Meldung: '.$e->getMessage());
        }
    }

    private function schreibeEnv(array $d, array $v, string $schluessel, string $cronToken, string $url): void
    {
        $mail = filled($d['mail_host'] ?? null)
            ? ['MAIL_MAILER' => 'smtp', 'MAIL_HOST' => $d['mail_host'], 'MAIL_PORT' => $d['mail_port'] ?: '587', 'MAIL_USERNAME' => $d['mail_benutzer'] ?? '', 'MAIL_PASSWORD' => $d['mail_passwort'] ?? '', 'MAIL_FROM_ADDRESS' => $d['mail_absender'] ?: $d['email']]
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
        $text = collect($werte)->map(fn ($w, $k) => $k.'="'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], (string) $w).'"')->implode("\n")."\n";

        if (file_put_contents($this->envPfad, $text, LOCK_EX) === false) {
            throw new RuntimeException('Die Datei .env liess sich nicht schreiben.');
        }
        @chmod($this->envPfad, 0640);
    }
}
