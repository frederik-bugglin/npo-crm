<?php

namespace App\Support;

/**
 * Header for continuation pages of multi-page letters: letters printed together must be
 * told apart when they are put into envelopes.
 */
class Folgeseiten
{
    /**
     * @param  array<int, string|array{text: string, format: string}>  $anfaenge  first page of each letter => its header text
     *                                                                            (and page wording with :seite and :total), in page order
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
        $eintrag = $anfaenge[$start];
        $text = trim(is_array($eintrag) ? $eintrag['text'] : $eintrag);
        $format = is_array($eintrag) ? $eintrag['format'] : 'Seite :seite von :total';
        $zaehler = str_replace([':seite', ':total'], [(string) ($seite - $start + 1), (string) ($ende - $start + 1)], $format);

        return ($text !== '' ? $text.' · ' : '').$zaehler;
    }
}
