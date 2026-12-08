<?php

namespace App\Support;

/** Amounts are stored as integer Rappen/cents; this formats and parses them Swiss style (1'250.00). */
final class Betrag
{
    public static function formatiere(int $rappen, bool $mitWaehrung = false, string $waehrung = 'CHF'): string
    {
        $text = number_format($rappen / 100, 2, '.', "'");

        return $mitWaehrung ? "{$waehrung} {$text}" : $text;
    }

    /** Accepts "1250", "1'250.50", "1250,5" and returns Rappen, or null if not a valid amount. */
    public static function lies(string|int|float|null $eingabe): ?int
    {
        if ($eingabe === null || $eingabe === '') {
            return null;
        }
        $text = str_replace(["'", '’', ' ', "\u{00A0}"], '', (string) $eingabe);
        $text = str_replace(',', '.', $text);
        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $text)) {
            return null;
        }

        return (int) round(((float) $text) * 100);
    }
}
