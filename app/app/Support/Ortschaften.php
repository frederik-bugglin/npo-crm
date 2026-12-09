<?php

namespace App\Support;

/**
 * Official directory of Swiss and Liechtenstein localities with postcodes (source: ©swisstopo, OGD).
 * Read from a file shipped with the app; `php artisan ortschaften:aktualisieren` refreshes it.
 */
class Ortschaften
{
    public const DATEI = 'data/ortschaften-ch-li.csv';

    /** Without the framework helper, so plain unit tests can read it too. */
    public static function pfad(): string
    {
        return dirname(__DIR__, 2).'/resources/'.self::DATEI;
    }

    /** @var list<array{plz: string, ort: string, kanton: string, land: string, sprache: string}>|null */
    private static ?array $alle = null;

    /** @return list<array{plz: string, ort: string, kanton: string, land: string, sprache: string}> */
    public static function alle(): array
    {
        if (self::$alle !== null) {
            return self::$alle;
        }
        $pfad = self::pfad();
        $zeilen = is_file($pfad) ? file($pfad, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

        return self::$alle = array_values(array_map(function (string $zeile) {
            [$plz, $ort, $kanton, $land, $sprache] = explode(';', $zeile);

            return compact('plz', 'ort', 'kanton', 'land', 'sprache');
        }, array_slice($zeilen, 1)));
    }

    /** @return list<array{plz: string, ort: string, kanton: string, land: string, sprache: string}> */
    public static function fuerPlz(?string $plz): array
    {
        $plz = trim((string) $plz);

        return $plz === '' ? [] : array_values(array_filter(self::alle(), fn ($o) => $o['plz'] === $plz));
    }

    /** The locality with exactly this postcode and place name (case ignored); the postcode alone is ambiguous across countries. */
    public static function finde(?string $plz, ?string $ort): ?array
    {
        $ort = mb_strtolower(trim((string) $ort));
        foreach (self::fuerPlz($plz) as $o) {
            if (mb_strtolower($o['ort']) === $ort) {
                return $o;
            }
        }

        return null;
    }

    /**
     * Builds the shipped file from the swisstopo CSV (AMTOVZ_CSV_*.csv, semicolon separated, UTF-8).
     * One line per postcode and place: rows split by municipality are merged, keeping the share with most addresses.
     */
    public static function ausAmtlicherCsv(string $csv): string
    {
        $zeilen = preg_split('/\r?\n/', trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv)));
        $kopf = str_getcsv(array_shift($zeilen), ';', '"', '');
        $spalte = array_flip($kopf);
        foreach (['Ortschaftsname', 'PLZ4', 'Zusatzziffer', 'BFS-Nr', 'Kantonskürzel', 'Adressenanteil', 'Sprache'] as $noetig) {
            if (! isset($spalte[$noetig])) {
                throw new \RuntimeException("Spalte «{$noetig}» fehlt im Ortschaftenverzeichnis.");
            }
        }

        $beste = [];
        foreach ($zeilen as $zeile) {
            $f = str_getcsv($zeile, ';', '"', '');
            if (count($f) < count($kopf)) {
                continue;
            }
            $plz = $f[$spalte['PLZ4']];
            $ort = trim($f[$spalte['Ortschaftsname']]);
            $anteil = (float) str_replace([' ', '%'], '', $f[$spalte['Adressenanteil']]);
            // Liechtenstein has no canton; its municipalities are numbered from 7001.
            $land = (int) $f[$spalte['BFS-Nr']] >= 7000 ? 'LI' : 'CH';
            $schluessel = $plz.';'.$ort;
            if (! isset($beste[$schluessel]) || $anteil > $beste[$schluessel]['anteil']) {
                $beste[$schluessel] = [
                    'plz' => $plz, 'zusatz' => $f[$spalte['Zusatzziffer']], 'ort' => $ort, 'anteil' => $anteil,
                    'kanton' => $land === 'LI' ? '' : $f[$spalte['Kantonskürzel']], 'land' => $land,
                    // Bilingual places are marked "multiple": no language then.
                    'sprache' => in_array($f[$spalte['Sprache']], ['de', 'fr', 'it', 'rm'], true) ? $f[$spalte['Sprache']] : '',
                ];
            }
        }
        // The address share refers to the municipality, not the postcode: places of one postcode go alphabetically.
        usort($beste, fn ($a, $b) => [$a['plz'], $a['zusatz'], $a['ort']] <=> [$b['plz'], $b['zusatz'], $b['ort']]);

        $aus = ['plz;ort;kanton;land;sprache'];
        foreach ($beste as $o) {
            $aus[] = implode(';', [$o['plz'], $o['ort'], $o['kanton'], $o['land'], $o['sprache']]);
        }

        return implode("\n", $aus)."\n";
    }
}
