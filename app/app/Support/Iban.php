<?php

namespace App\Support;

/** IBAN helpers: normalising, display grouping and the ISO 13616 check digits (mod 97). */
final class Iban
{
    public static function normalisiere(?string $iban): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $iban));
    }

    public static function formatiere(?string $iban): string
    {
        return trim(chunk_split(self::normalisiere($iban), 4, ' '));
    }

    public static function istGueltig(?string $iban): bool
    {
        $iban = self::normalisiere($iban);
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }
        if (str_starts_with($iban, 'CH') || str_starts_with($iban, 'LI')) {
            if (strlen($iban) !== 21) {
                return false;
            }
        }

        return self::mod97(substr($iban, 4).substr($iban, 0, 4)) === 1;
    }

    /** Countries in the SEPA scheme with their own IBAN prefix: EU, EEA, Switzerland, UK, the microstates and the Crown Dependencies. */
    public const SEPA = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL',
        'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO', 'CH', 'GB', 'MC', 'SM', 'VA', 'AD', 'GI', 'JE', 'GG', 'IM',
    ];

    /** A Swiss or Liechtenstein account: a domestic payment in the Swiss Payment Standards. */
    public static function istInland(?string $iban): bool
    {
        return in_array(substr(self::normalisiere($iban), 0, 2), ['CH', 'LI'], true);
    }

    public static function istSepa(?string $iban): bool
    {
        return in_array(substr(self::normalisiere($iban), 0, 2), self::SEPA, true);
    }

    /** QR-IBAN: Swiss/Liechtenstein IBAN whose institution id is 30000–31999; requires a QR reference. */
    public static function istQrIban(?string $iban): bool
    {
        $iban = self::normalisiere($iban);
        if (! preg_match('/^(CH|LI)\d{2}(\d{5})/', $iban, $m)) {
            return false;
        }

        return (int) $m[2] >= 30000 && (int) $m[2] <= 31999;
    }

    /** Builds a valid IBAN from country and BBAN by computing the check digits. */
    public static function ausBban(string $land, string $bban): string
    {
        $pruefziffer = 98 - self::mod97($bban.strtoupper($land).'00');

        return strtoupper($land).str_pad((string) $pruefziffer, 2, '0', STR_PAD_LEFT).$bban;
    }

    /** Remainder of a long alphanumeric string modulo 97, letters as A=10 … Z=35. */
    public static function mod97(string $text): int
    {
        $ziffern = '';
        foreach (str_split($text) as $zeichen) {
            $ziffern .= ctype_alpha($zeichen) ? (string) (ord($zeichen) - 55) : $zeichen;
        }
        $rest = 0;
        foreach (str_split($ziffern, 7) as $teil) {
            $rest = (int) ($rest.$teil) % 97;
        }

        return $rest;
    }
}
