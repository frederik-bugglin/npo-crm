<?php

namespace App\Support;

/**
 * Reads the payload of a Swiss QR bill (SIX implementation guidelines 2.x).
 * The browser decodes the QR code; this checks and splits the text.
 */
class QrZahlteil
{
    /** @return array{iban: string, lieferant: string, ort: string, adresse: array<string, string>, betrag: ?string, waehrung: string, referenz: ?string, mitteilung: ?string}|null */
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
        // Structured address (S): street 6, number 7, postal code 8, town 9; combined (K): street line 6, «postal code town» in 7.
        if ($z[4] === 'S') {
            $adresse = ['strasse' => trim($z[6]), 'hausnummer' => trim($z[7]), 'plz' => trim($z[8]), 'ort' => trim($z[9])];
        } else {
            preg_match('/^(\S+)\s+(.+)$/u', trim($z[7]), $m);
            $adresse = ['strasse' => trim($z[6]), 'hausnummer' => '', 'plz' => $m[1] ?? '', 'ort' => $m[2] ?? trim($z[7])];
        }
        $adresse['land'] = strtoupper(trim($z[10]));
        $ort = trim($adresse['plz'].' '.$adresse['ort']);
        $betrag = trim($z[18]);
        $referenzArt = trim($z[27]);

        return [
            'iban' => $iban,
            'lieferant' => mb_substr(trim($z[5]), 0, 100),
            'ort' => $ort,
            'adresse' => $adresse,
            'betrag' => $betrag !== '' && is_numeric($betrag) ? number_format((float) $betrag, 2, '.', '') : null,
            'waehrung' => trim($z[19]),
            'referenz' => in_array($referenzArt, ['QRR', 'SCOR'], true) && trim($z[28]) !== '' ? str_replace(' ', '', trim($z[28])) : null,
            'mitteilung' => trim($z[29]) !== '' ? mb_substr(trim($z[29]), 0, 140) : null,
        ];
    }
}
