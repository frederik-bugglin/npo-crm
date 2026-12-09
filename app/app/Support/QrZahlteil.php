<?php

namespace App\Support;

/**
 * Reads the payload of a Swiss QR bill (SIX implementation guidelines 2.x).
 * The browser decodes the QR code; this checks and splits the text.
 */
class QrZahlteil
{
    /** @return array{iban: string, lieferant: string, ort: string, betrag: ?string, waehrung: string, referenz: ?string, mitteilung: ?string}|null */
    public static function lies(string $text): ?array
    {
        $z = preg_split('/\r\n|\n|\r/', trim($text)) ?: [];
        if (count($z) < 31 || $z[0] !== 'SPC' || ! str_starts_with($z[1], '02')) {
            return null;
        }
        $iban = Iban::normalisiere($z[3]);
        if (! Iban::istGueltig($iban) || ! in_array(substr($iban, 0, 2), ['CH', 'LI'], true)) {
            return null;
        }
        // Structured address: postal code in line 8, town in 9; combined address: both in line 7.
        $ort = $z[4] === 'S' ? trim($z[8].' '.$z[9]) : trim($z[7]);
        $betrag = trim($z[18]);
        $referenzArt = trim($z[27]);

        return [
            'iban' => $iban,
            'lieferant' => mb_substr(trim($z[5]), 0, 100),
            'ort' => $ort,
            'betrag' => $betrag !== '' && is_numeric($betrag) ? number_format((float) $betrag, 2, '.', '') : null,
            'waehrung' => trim($z[19]),
            'referenz' => in_array($referenzArt, ['QRR', 'SCOR'], true) && trim($z[28]) !== '' ? str_replace(' ', '', trim($z[28])) : null,
            'mitteilung' => trim($z[29]) !== '' ? mb_substr(trim($z[29]), 0, 140) : null,
        ];
    }
}
