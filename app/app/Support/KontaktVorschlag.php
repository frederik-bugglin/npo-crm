<?php

namespace App\Support;

/** Contact attributes guessed from a payer's name and address as the bank delivers them. */
class KontaktVorschlag
{
    /** Legal forms that only count as a word of their own ("Muster AG", "Beispiel e.V."). */
    private const RECHTSFORMEN = '/(?<![\p{L}\p{N}])(AG|GmbH|KG|KlG|SA|Sàrl|Sarl|Ltd|Inc|e\.\s?V\.)(?![\p{L}\p{N}])/iu';

    /** Organisation words that also count at the end of a compound ("Musikverein", "Kirchgemeinde"). */
    private const ORGANISATIONSWOERTER = '/(verein|verband|stiftung|genossenschaft|gesellschaft|gemeinschaft|gemeinde|kirche|pfarrei|club|klub)(?![\p{L}\p{N}])/iu';

    /** @return array<string, string|null>|null null without a name */
    public static function ausZahlung(?string $name, ?string $adresse): ?array
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        [$strasse, $plz, $ort] = self::zerlegeAdresse($adresse);
        $teile = preg_split('/\s+/u', $name);
        $anschrift = ['strasse' => $strasse, 'plz' => $plz, 'ort' => $ort, 'land' => 'CH', 'sprache' => 'de'];

        // Bank names are "Firstname Lastname" or an organisation; a single word is never a full person name.
        if (count($teile) === 1 || preg_match(self::RECHTSFORMEN, $name) || preg_match(self::ORGANISATIONSWOERTER, $name)) {
            return ['typ' => 'organisation', 'firma' => $name, ...$anschrift];
        }

        return ['typ' => 'person', 'vorname' => implode(' ', array_slice($teile, 0, -1)), 'nachname' => end($teile), ...$anschrift];
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} street, postcode, place */
    private static function zerlegeAdresse(?string $adresse): array
    {
        $strasse = null;
        $plz = null;
        $ort = null;
        foreach (array_map('trim', explode(',', (string) $adresse)) as $teil) {
            if (preg_match('/^(\d{4,5})\s+(.+)$/u', $teil, $m)) {
                [$plz, $ort] = [$m[1], $m[2]];
            } elseif ($teil !== '' && ! $strasse) {
                $strasse = $teil;
            }
        }

        return [$strasse, $plz, $ort];
    }
}
