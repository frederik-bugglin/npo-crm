<?php

namespace App\Support;

/**
 * Header for continuation pages of multi-page letters: letters printed together must be
 * told apart when they are put into envelopes.
 */
class Folgeseiten
{
    /**
     * @param  array<int, string>  $anfaenge  first page of each letter => its header text, in page order
     */
    public static function kopfzeile(array $anfaenge, int $seite, int $seitenTotal): ?string
    {
        $start = null;
        $ende = $seitenTotal;
        foreach (array_keys($anfaenge) as $i => $anfang) {
            if ($anfang <= $seite) {
                $start = $anfang;
                $naechster = array_keys($anfaenge)[$i + 1] ?? null;
                $ende = $naechster !== null ? $naechster - 1 : $seitenTotal;
            }
        }
        if ($start === null || $seite === $start) {
            return null;
        }
        $text = trim($anfaenge[$start]);

        return ($text !== '' ? $text.' · ' : '').'Seite '.($seite - $start + 1).' von '.($ende - $start + 1);
    }
}
