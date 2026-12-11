<?php

namespace App\Support;

/**
 * Phone numbers stored in one form: "+41 79 123 45 67". Same rules as resources/js/lib/telefon.ts.
 * Input with letters ("abends 079 …") is kept as typed, so nothing a person wrote gets lost.
 */
class Telefon
{
    /** Country => [code, leading 0 is a trunk prefix, groups or null for the general grouping]. */
    private const LAENDER = [
        'CH' => ['41', true, [2, 3, 2, 2]],
        'LI' => ['423', false, [3, 2, 2]],
        'DE' => ['49', true, null],
        'AT' => ['43', true, null],
        'FR' => ['33', true, [1, 2, 2, 2, 2]],
        'IT' => ['39', false, null],
        'LU' => ['352', false, null],
        'BE' => ['32', true, null],
        'NL' => ['31', true, null],
        'ES' => ['34', false, null],
        'PT' => ['351', false, null],
        'GB' => ['44', true, null],
        'US' => ['1', false, [3, 3, 4]],
    ];

    public static function normalisiere(?string $text, string $standard = 'CH'): ?string
    {
        $roh = trim((string) $text);
        if ($roh === '') {
            return null;
        }
        if (preg_match('/\p{L}/u', $roh)) {
            return $roh;
        }

        $ziffern = preg_replace('/\D/', '', $roh);
        $international = str_starts_with($roh, '+') || str_starts_with($roh, '00');
        if ($international) {
            $ziffern = str_starts_with($roh, '+') ? $ziffern : substr($ziffern, 2);
            $land = null;
            foreach (self::LAENDER as $code => [$vorwahl]) {
                if (str_starts_with($ziffern, $vorwahl) && (! $land || strlen($vorwahl) > strlen(self::LAENDER[$land][0]))) {
                    $land = $code;
                }
            }
            if (! $land) {
                return $ziffern === '' ? null : '+'.self::gruppiere($ziffern, self::allgemein($ziffern));
            }
            $ziffern = substr($ziffern, strlen(self::LAENDER[$land][0]));
        } else {
            $land = isset(self::LAENDER[$standard]) ? $standard : 'CH';
        }

        [$vorwahl, $null, $gruppen] = self::LAENDER[$land];
        if ($null) {
            $ziffern = ltrim($ziffern, '0');
        }
        if ($ziffern === '') {
            return null;
        }
        if ($land === 'CH' && preg_match('/^[89]/', $ziffern)) {
            $gruppen = [3, 3, 3];
        }

        return "+{$vorwahl} ".self::gruppiere($ziffern, $gruppen ?? self::allgemein($ziffern));
    }

    /** @return int[] groups of three, the last four digits as two pairs */
    private static function allgemein(string $n): array
    {
        $gruppen = [];
        $rest = strlen($n);
        while ($rest > 4) {
            $gruppen[] = 3;
            $rest -= 3;
        }

        return $rest === 4 ? [...$gruppen, 2, 2] : [...$gruppen, $rest];
    }

    /** @param  int[]  $gruppen */
    private static function gruppiere(string $ziffern, array $gruppen): string
    {
        $teile = [];
        $i = 0;
        foreach ($gruppen as $g) {
            if ($i >= strlen($ziffern)) {
                break;
            }
            $teile[] = substr($ziffern, $i, $g);
            $i += $g;
        }
        if ($i < strlen($ziffern)) {
            $teile[] = substr($ziffern, $i);
        }

        return implode(' ', $teile);
    }
}
