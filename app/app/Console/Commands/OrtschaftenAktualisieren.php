<?php

namespace App\Console\Commands;

use App\Support\Ortschaften;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/** For maintainers: refreshes the shipped locality directory from swisstopo (updated monthly). */
class OrtschaftenAktualisieren extends Command
{
    public const QUELLE = 'https://data.geo.admin.ch/ch.swisstopo-vd.ortschaftenverzeichnis_plz/ortschaftenverzeichnis_plz/ortschaftenverzeichnis_plz_4326.csv.zip';

    protected $signature = 'ortschaften:aktualisieren {datei? : Lokale Zip- oder CSV-Datei statt Download}';

    protected $description = 'Amtliches Ortschaftenverzeichnis (©swisstopo) laden und als resources/data/ortschaften-ch-li.csv ablegen';

    public function handle(): int
    {
        $quelle = $this->argument('datei');
        if (! $quelle) {
            $quelle = tempnam(sys_get_temp_dir(), 'plz');
            Http::timeout(60)->sink($quelle)->get(self::QUELLE)->throw();
        }
        $csv = str_ends_with(strtolower($quelle), '.csv') ? file_get_contents($quelle) : $this->csvAusZip($quelle);
        if ($csv === null || $csv === false) {
            $this->error('Im Archiv ist keine CSV-Datei.');

            return self::FAILURE;
        }

        $inhalt = Ortschaften::ausAmtlicherCsv($csv);
        file_put_contents(Ortschaften::pfad(), $inhalt);
        $this->info((substr_count($inhalt, "\n") - 1).' Ortschaften gespeichert.');

        return self::SUCCESS;
    }

    private function csvAusZip(string $pfad): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($pfad) !== true) {
            return null;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_ends_with(strtolower($zip->getNameIndex($i)), '.csv')) {
                $csv = $zip->getFromIndex($i);
                $zip->close();

                return $csv === false ? null : $csv;
            }
        }
        $zip->close();

        return null;
    }
}
