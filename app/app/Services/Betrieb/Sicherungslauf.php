<?php

namespace App\Services\Betrieb;

use App\Models\Sicherung;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;
use ZipArchive;

/**
 * Backup of database and files into one zip, in steps that each stay well below the PHP time
 * limit of shared hosting. A step continues where the last one stopped, triggered by the open
 * browser page or by cron, so a backup survives aborted requests.
 *
 * Format: manifest.json, datenbank/<tabelle>.jsonl (one JSON row per line), dateien/<pfad>.
 */
class Sicherungslauf
{
    /** Tables with transient state only. */
    public const OHNE = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'sicherungen'];

    public const BEHALTEN = 5;

    public function __construct(
        private float $budgetSekunden = 10,
        private int $zeilenProAbfrage = 500,
        private int $dateienProSchritt = 50,
    ) {}

    public static function ordner(): string
    {
        return storage_path('app/sicherungen');
    }

    public function starte(string $anlass = 'manuell', ?int $userId = null, bool $mitDateien = true): Sicherung
    {
        File::ensureDirectoryExists(self::ordner());
        $tabellen = collect(Schema::getTables())->pluck('name')->reject(fn ($t) => in_array($t, self::OHNE, true))->sort()->values()->all();

        $s = Sicherung::create([
            'anlass' => $anlass, 'status' => 'laufend', 'user_id' => $userId, 'mit_dateien' => $mitDateien,
            'pfad' => 'npo-crm-'.now()->format('Y-m-d-His').'-'.bin2hex(random_bytes(3)).'.zip',
            'stand' => ['tabellen' => $tabellen, 'tabelle' => 0, 'offset' => 0, 'datei' => 0, 'dateien_fertig' => ! $mitDateien],
        ]);

        $zip = $this->oeffne($s, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', json_encode([
            'programm' => 'npo-crm', 'version' => config('app.version'), 'erstellt' => now()->toIso8601String(),
            'datenbank' => DB::getDriverName(), 'tabellen' => $tabellen,
            'migrationen' => DB::table('migrations')->orderBy('id')->pluck('migration'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->close();

        return $s;
    }

    /** One step. Safe to call from several places at once: only one step runs at a time. */
    public function weiter(Sicherung $s): Sicherung
    {
        if (! $s->laeuft()) {
            return $s;
        }

        $sperre = Cache::lock("sicherung:{$s->id}", 120);
        if (! $sperre->get()) {
            return $s;
        }

        try {
            $s->refresh();
            $ende = microtime(true) + $this->budgetSekunden;
            $stand = $s->stand;
            $zip = $this->oeffne($s);

            // At least one piece per step, so even a tiny time budget makes progress.
            $erstes = true;
            while (($erstes || microtime(true) < $ende) && ! ($stand['tabelle'] >= count($stand['tabellen']) && $stand['dateien_fertig'])) {
                $stand = $stand['tabelle'] < count($stand['tabellen']) ? $this->tabellenSchritt($zip, $stand) : $this->dateienSchritt($zip, $stand);
                $erstes = false;
            }

            if (! $zip->close()) {
                throw new \RuntimeException('Das Archiv liess sich nicht schreiben. Ist genug Speicherplatz frei?');
            }

            $fertig = $stand['tabelle'] >= count($stand['tabellen']) && $stand['dateien_fertig'];
            $s->update(['stand' => $stand] + ($fertig ? ['status' => 'fertig', 'groesse' => filesize($this->datei($s))] : []));
            if ($fertig) {
                $this->raeumeAuf();
            }
        } catch (Throwable $e) {
            report($e);
            $s->update(['status' => 'fehler', 'meldung' => $e->getMessage()]);
            File::delete($this->datei($s));
        } finally {
            $sperre->release();
        }

        return $s;
    }

    /** Runs a backup to the end in one go; for the backup before an update and for tests. */
    public function komplett(string $anlass, ?int $userId = null, bool $mitDateien = true): Sicherung
    {
        $s = $this->starte($anlass, $userId, $mitDateien);
        while ($s->laeuft()) {
            $s = $this->weiter($s);
        }

        return $s;
    }

    public function datei(Sicherung $s): string
    {
        return self::ordner().'/'.$s->pfad;
    }

    private function tabellenSchritt(ZipArchive $zip, array $stand): array
    {
        $tabelle = $stand['tabellen'][$stand['tabelle']];
        $spalten = Schema::getColumnListing($tabelle);
        $abfrage = DB::table($tabelle);
        foreach (in_array('id', $spalten, true) ? ['id'] : $spalten as $spalte) {
            $abfrage->orderBy($spalte);
        }
        $zeilen = $abfrage->offset($stand['offset'])->limit($this->zeilenProAbfrage)->get();

        // Each slice is its own entry, so a step never rewrites what earlier steps stored.
        if ($zeilen->isNotEmpty()) {
            $text = $zeilen->map(fn ($z) => json_encode($z, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))->implode("\n")."\n";
            $zip->addFromString(sprintf('datenbank/%s/%08d.jsonl', $tabelle, $stand['offset']), $text);
        }

        if ($zeilen->count() < $this->zeilenProAbfrage) {
            return ['tabelle' => $stand['tabelle'] + 1, 'offset' => 0] + $stand;
        }

        return ['offset' => $stand['offset'] + $zeilen->count()] + $stand;
    }

    private function dateienSchritt(ZipArchive $zip, array $stand): array
    {
        $dateien = $this->dateiliste();
        $teil = array_slice($dateien, $stand['datei'], $this->dateienProSchritt);
        foreach ($teil as $relativ) {
            $zip->addFile(storage_path('app/private/'.$relativ), 'dateien/'.$relativ);
        }
        $weiter = $stand['datei'] + count($teil);

        return ['datei' => $weiter, 'dateien_fertig' => $weiter >= count($dateien)] + $stand;
    }

    /** @return list<string> paths relative to the private disk, in a stable order */
    private function dateiliste(): array
    {
        $basis = storage_path('app/private');
        if (! is_dir($basis)) {
            return [];
        }

        return collect(File::allFiles($basis))
            ->map(fn ($f) => str_replace('\\', '/', $f->getRelativePathname()))
            ->reject(fn ($p) => $p === '.gitignore')
            ->sort()->values()->all();
    }

    private function oeffne(Sicherung $s, int $flags = 0): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($this->datei($s), $flags) !== true) {
            throw new \RuntimeException('Das Archiv liess sich nicht öffnen.');
        }

        return $zip;
    }

    /** Keeps the newest finished backups and removes files of failed ones. */
    private function raeumeAuf(): void
    {
        Sicherung::where('status', 'fertig')->orderByDesc('id')->skip(self::BEHALTEN)->take(PHP_INT_MAX)->get()
            ->each(function (Sicherung $alt) {
                File::delete($this->datei($alt));
                $alt->delete();
            });
    }
}
