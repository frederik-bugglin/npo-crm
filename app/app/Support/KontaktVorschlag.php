<?php

namespace App\Support;

use App\Models\Bankbuchung;
use App\Models\Kontakt;
use App\Models\Organisation;

/** Contact attributes guessed from a payer's name and address as the bank delivers them. */
class KontaktVorschlag
{
    /** Legal forms that only count as a word of their own ("Muster AG", "Beispiel e.V."). */
    private const RECHTSFORMEN = '/(?<![\p{L}\p{N}])(AG|GmbH|KG|KlG|SA|Sàrl|Sarl|Ltd|Inc|e\.\s?V\.)(?![\p{L}\p{N}])/iu';

    /** Organisation words that also count at the end of a compound ("Musikverein", "Kirchgemeinde"). */
    private const ORGANISATIONSWOERTER = '/(verein|verband|stiftung|genossenschaft|gesellschaft|gemeinschaft|gemeinde|kirche|pfarrei|club|klub)(?![\p{L}\p{N}])/iu';

    /** Old postal country prefixes in front of a postcode ("D-10115 Berlin"). */
    private const PLZ_PRAEFIXE = ['CH' => 'CH', 'FL' => 'LI', 'LI' => 'LI', 'D' => 'DE', 'DE' => 'DE', 'A' => 'AT', 'AT' => 'AT', 'F' => 'FR', 'FR' => 'FR', 'I' => 'IT', 'IT' => 'IT'];

    private const PLZ_STELLEN = ['CH' => 4, 'LI' => 4, 'AT' => 4, 'DE' => 5, 'FR' => 5, 'IT' => 5];

    private const SPRACHE_NACH_LAND = ['FR' => 'fr', 'IT' => 'it'];

    /** @return array<string, string|null>|null null without a name */
    public static function ausBuchung(Bankbuchung $b): ?array
    {
        return self::ausZahlung($b->gegenpartei_name, $b->gegenpartei_adresse, $b->gegenpartei_iban, Organisation::aktuelle()?->land ?? 'CH', $b->gegenpartei_land);
    }

    /**
     * Country order: the address's country as the bank reports it, a postcode prefix, the account's country, the organisation's.
     *
     * @return array<string, string|null>|null null without a name
     */
    public static function ausZahlung(?string $name, ?string $adresse, ?string $iban = null, string $standardLand = 'CH', ?string $adressLand = null): ?array
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        [$strasse, $plz, $ort, $praefixLand] = self::zerlegeAdresse($adresse);
        $adressLand = array_key_exists((string) $adressLand, Kontakt::LAENDER) ? $adressLand : null;
        $land = $adressLand ?? $praefixLand ?? self::landAusIban($iban, $plz) ?? $standardLand;
        $sprache = self::SPRACHE_NACH_LAND[$land] ?? 'de';
        // A Swiss or Liechtenstein place from the official directory settles the country and, in Switzerland, the language.
        if (in_array($land, ['CH', 'LI'], true) && ($ortschaft = Ortschaften::finde($plz, $ort))) {
            $land = $ortschaft['land'];
            $sprache = in_array($ortschaft['sprache'], ['fr', 'it'], true) ? $ortschaft['sprache'] : 'de';
        }
        $anschrift = ['strasse' => $strasse, 'plz' => $plz, 'ort' => $ort, 'land' => $land, 'sprache' => $sprache];
        $teile = preg_split('/\s+/u', $name);

        // Bank names are "Firstname Lastname" or an organisation; a single word is never a full person name.
        if (count($teile) === 1 || preg_match(self::RECHTSFORMEN, $name) || preg_match(self::ORGANISATIONSWOERTER, $name)) {
            return ['typ' => 'organisation', 'firma' => $name, ...$anschrift];
        }

        return ['typ' => 'person', 'vorname' => implode(' ', array_slice($teile, 0, -1)), 'nachname' => end($teile), ...$anschrift];
    }

    /** The account's country, unless the postcode clearly belongs elsewhere (a German account of someone living in Zurich). */
    private static function landAusIban(?string $iban, ?string $plz): ?string
    {
        $land = strtoupper(substr(preg_replace('/\s+/', '', (string) $iban), 0, 2));
        if (! array_key_exists($land, Kontakt::LAENDER)) {
            return null;
        }

        return $plz === null || strlen($plz) === self::PLZ_STELLEN[$land] ? $land : null;
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string, 3: ?string} street, postcode, place, country from a postcode prefix */
    private static function zerlegeAdresse(?string $adresse): array
    {
        $strasse = null;
        $plz = null;
        $ort = null;
        $land = null;
        foreach (array_map('trim', explode(',', (string) $adresse)) as $teil) {
            if (preg_match('/^(?:([A-Z]{1,2})-)?(\d{4,5})\s+(.+)$/u', $teil, $m)) {
                [$land, $plz, $ort] = [self::PLZ_PRAEFIXE[$m[1]] ?? null, $m[2], $m[3]];
            } elseif ($teil !== '' && ! $strasse) {
                $strasse = $teil;
            }
        }

        return [$strasse, $plz, $ort, $land];
    }
}
