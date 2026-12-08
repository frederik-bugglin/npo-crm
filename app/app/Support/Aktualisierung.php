<?php

namespace App\Support;

use App\Models\Sicherung;
use App\Services\Betrieb\Sicherungslauf;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Update from the browser: after new files were uploaded over FTP, the database is backed up and
 * then migrated one migration per request, so even a slow host stays within its time limit.
 */
class Aktualisierung
{
    public function __construct(private Migrator $migrator, private ?string $ordner = null, private ?array $pfade = null)
    {
        $this->ordner ??= storage_path('app');
        $this->pfade ??= [database_path('migrations')];
    }

    /** Fast path for every request: the stored schema version equals the version of the files. */
    public function noetig(): bool
    {
        if ($this->schemaVersion() === config('app.version')) {
            return false;
        }
        if ($this->ausstehend() === []) {
            $this->merkeVersion();

            return false;
        }

        return true;
    }

    public function schemaVersion(): ?string
    {
        $datei = $this->ordner.'/schema-version.txt';

        return is_file($datei) ? trim((string) file_get_contents($datei)) : null;
    }

    public function merkeVersion(): void
    {
        @file_put_contents($this->ordner.'/schema-version.txt', config('app.version')."\n", LOCK_EX);
        @unlink($this->standDatei());
    }

    /** @return array<string, string> migration name => file, oldest first */
    public function ausstehend(): array
    {
        if (! $this->migrator->repositoryExists()) {
            return [];
        }
        $dateien = $this->migrator->getMigrationFiles($this->pfade);
        $gelaufen = array_flip($this->migrator->getRepository()->getRan());

        return array_diff_key($dateien, $gelaufen);
    }

    /** @return array{phase: string, sicherung: ?Sicherung, offen: int, meldung: ?string} */
    public function stand(): array
    {
        $stand = $this->leseStand();
        $sicherung = isset($stand['sicherung_id']) ? Sicherung::find($stand['sicherung_id']) : null;

        return [
            'phase' => $stand['phase'] ?? 'bereit',
            'sicherung' => $sicherung,
            'offen' => count($this->ausstehend()),
            'meldung' => $stand['meldung'] ?? null,
        ];
    }

    public function starte(?int $userId): void
    {
        $s = Schema::hasTable('sicherungen') ? app(Sicherungslauf::class)->starte('update', $userId, false) : null;
        $this->schreibeStand(['phase' => $s ? 'sicherung' : 'migration', 'sicherung_id' => $s?->id]);
    }

    /** One step: continue the backup, or run the next migration. */
    public function weiter(): void
    {
        $stand = $this->leseStand();
        $phase = $stand['phase'] ?? 'bereit';

        if ($phase === 'sicherung') {
            $s = app(Sicherungslauf::class)->weiter(Sicherung::findOrFail($stand['sicherung_id']));
            if ($s->status === 'fehler') {
                $this->schreibeStand(['phase' => 'fehler', 'meldung' => 'Die Sicherung vor dem Update ist fehlgeschlagen: '.$s->meldung.' Die Datenbank ist unverändert.'] + $stand);
            } elseif ($s->status === 'fertig') {
                $this->schreibeStand(['phase' => 'migration'] + $stand);
            }

            return;
        }

        if ($phase !== 'migration') {
            return;
        }

        $naechste = array_slice($this->ausstehend(), 0, 1);
        if ($naechste === []) {
            $this->merkeVersion();

            return;
        }

        try {
            $this->migrator->requireFiles($naechste);
            $this->migrator->runPending(array_values($naechste), ['step' => true]);
        } catch (Throwable $e) {
            report($e);
            $name = array_key_first($naechste);
            $this->schreibeStand(['phase' => 'fehler', 'meldung' => "Der Schritt «{$name}» ist fehlgeschlagen. Die Sicherung vom Beginn des Updates liegt unter Sicherungen bereit. Meldung: ".$e->getMessage()] + $stand);
        }
    }

    private function standDatei(): string
    {
        return $this->ordner.'/aktualisierung.json';
    }

    private function leseStand(): array
    {
        return is_file($this->standDatei()) ? (json_decode((string) file_get_contents($this->standDatei()), true) ?: []) : [];
    }

    private function schreibeStand(array $stand): void
    {
        file_put_contents($this->standDatei(), json_encode($stand), LOCK_EX);
    }
}
