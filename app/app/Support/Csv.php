<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tables for spreadsheets: semicolons and a BOM so that Excel opens them with umlauts and columns. */
class Csv
{
    /** Spreadsheets would run a text starting with =, +, -, @ as a formula. Numbers and phone numbers stay as they are. */
    public static function zelle(mixed $wert): mixed
    {
        if (! is_string($wert) || $wert === '' || is_numeric($wert) || preg_match('/^\+[\d ]+$/D', $wert)) {
            return $wert;
        }

        return in_array($wert[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$wert : $wert;
    }

    /** @param  iterable<array>  $zeilen */
    public static function antwort(string $name, array $kopf, iterable $zeilen): StreamedResponse
    {
        return response()->streamDownload(function () use ($kopf, $zeilen) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $kopf, ';');
            foreach ($zeilen as $z) {
                fputcsv($out, array_map(self::zelle(...), $z), ';');
            }
            fclose($out);
        }, str_replace('/', '-', $name).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
