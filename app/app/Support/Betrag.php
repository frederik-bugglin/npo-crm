<?php

namespace App\Support;

use App\Models\Organisation;

/**
 * Amounts are stored as integer cents (Rappen). Shown in the organisation's number format:
 * Swiss 1'250.00 or German/Austrian 1.250,00, with the organisation's currency.
 */
final class Betrag
{
    public static function formatiere(int $rappen, bool $mitWaehrung = false, ?string $waehrung = null, ?string $format = null): string
    {
        $region = Organisation::region();
        $text = ($format ?? $region['zahlenformat']) === 'de'
            ? number_format($rappen / 100, 2, ',', '.')
            : number_format($rappen / 100, 2, '.', "'");

        return $mitWaehrung ? ($waehrung ?? $region['waehrung']).' '.$text : $text;
    }

    /** "CHF 1'250.00" or "EUR 1.250,00", as the organisation is set up. */
    public static function mitWaehrung(int $rappen): string
    {
        return self::formatiere($rappen, true);
    }

    /** Currency of the current organisation, e.g. for labels such as "Betrag (CHF)". */
    public static function waehrung(): string
    {
        return Organisation::region()['waehrung'];
    }

    /**
     * Accepts "1250", "1'250.50", "1250,5", "1.250,50" and returns cents, or null if not a valid amount.
     * The last of "." and "," is the decimal mark; a lone "." followed by groups of three digits counts as
     * thousands separator in the German format only ("1.250" is 1250 there and 1.25 in Swiss).
     */
    public static function lies(string|int|float|null $eingabe): ?int
    {
        if ($eingabe === null || $eingabe === '') {
            return null;
        }
        if (is_int($eingabe) || is_float($eingabe)) {
            return (int) round($eingabe * 100);
        }
        $text = str_replace(["'", '’', ' ', "\u{00A0}"], '', $eingabe);
        $punkt = strrpos($text, '.');
        $komma = strrpos($text, ',');

        if ($punkt !== false && $komma !== false) {
            $tausender = $punkt < $komma ? '.' : ',';
            $text = str_replace($tausender, '', $text);
        } elseif ($punkt !== false && Organisation::region()['zahlenformat'] === 'de' && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $text)) {
            $text = str_replace('.', '', $text);
        }
        $text = str_replace(',', '.', $text);
        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $text)) {
            return null;
        }

        return (int) round(((float) $text) * 100);
    }
}
