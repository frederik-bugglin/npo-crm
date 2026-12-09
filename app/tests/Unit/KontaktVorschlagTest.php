<?php

namespace Tests\Unit;

use App\Support\KontaktVorschlag;
use PHPUnit\Framework\TestCase;

class KontaktVorschlagTest extends TestCase
{
    public function test_person_takes_the_last_word_as_last_name_and_the_address_apart(): void
    {
        $d = KontaktVorschlag::ausZahlung('Anna Maria Muster', 'Gasse 1, 8000 Zürich');

        $this->assertSame(['typ' => 'person', 'vorname' => 'Anna Maria', 'nachname' => 'Muster', 'strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH', 'sprache' => 'de'], $d);
    }

    public function test_compound_organisation_names_are_organisations(): void
    {
        foreach (['Musikverein Beispielhausen', 'Turnverein Musterdorf', 'Reformierte Kirchgemeinde Beispiel', 'Elternverein Schulhaus Muster', 'Kantonalverband Beispiel', 'Musterstiftung für Bildung', 'Wohnbaugenossenschaft Beispiel', 'Pfarrei St. Muster', 'Skiclub Beispielberg'] as $name) {
            $this->assertSame('organisation', KontaktVorschlag::ausZahlung($name, null)['typ'], $name);
        }
    }

    public function test_legal_forms_count_only_as_words_of_their_own(): void
    {
        foreach (['Muster AG', 'Beispiel GmbH', 'Exemple Sàrl', 'Beispiel e.V.', 'Verein Beispielhausen', 'Beispiel'] as $name) {
            $this->assertSame('organisation', KontaktVorschlag::ausZahlung($name, null)['typ'], $name);
        }
        // "Sa" and "Ag" inside a name are not legal forms.
        foreach (['Sabine Agner', 'Lea Sager'] as $name) {
            $this->assertSame('person', KontaktVorschlag::ausZahlung($name, null)['typ'], $name);
        }
    }

    public function test_country_comes_from_postcode_prefix_then_iban_then_organisation(): void
    {
        $land = fn (?string $adresse, ?string $iban, string $standard = 'CH') => KontaktVorschlag::ausZahlung('Lea Beispiel', $adresse, $iban, $standard)['land'];

        $this->assertSame('DE', $land('Musterweg 2, D-10115 Berlin', 'CH5604835012345678009'));
        $this->assertSame('LI', $land('Gasse 1, FL-9490 Vaduz', null));
        $this->assertSame('AT', $land('Gasse 1, 1010 Wien', 'AT611904300234573201'));
        $this->assertSame('DE', $land(null, 'DE89370400440532013000'));
        // A German account of someone with a Swiss postcode stays with the organisation's country.
        $this->assertSame('CH', $land('Gasse 1, 8000 Zürich', 'DE89370400440532013000'));
        // Unknown account countries fall back to the organisation's country.
        $this->assertSame('AT', $land(null, 'NL91ABNA0417164300', 'AT'));
        $this->assertSame('CH', $land(null, null));
    }

    public function test_the_reported_address_country_comes_first(): void
    {
        $land = fn (?string $adressLand, ?string $adresse = 'Gasse 1, 10115 Berlin') => KontaktVorschlag::ausZahlung('Lea Beispiel', $adresse, 'CH5604835012345678009', 'CH', $adressLand)['land'];

        $this->assertSame('DE', $land('DE'));
        $this->assertSame('AT', $land('AT', 'Gasse 1, D-10115 Berlin'));
        // Countries the app does not know fall through to the other sources.
        $this->assertSame('CH', $land('NL', 'Gasse 1, 8000 Zürich'));
        $this->assertSame('CH', $land(null));
    }

    public function test_language_follows_the_country(): void
    {
        $this->assertSame('fr', KontaktVorschlag::ausZahlung('Léa Exemple', '1 rue Modèle, 75001 Paris', 'FR1420041010050500013M02606')['sprache']);
        $this->assertSame('it', KontaktVorschlag::ausZahlung('Lia Esempio', 'Via Modello 1, 00100 Roma', 'IT60X0542811101000000123456')['sprache']);
        $this->assertSame('de', KontaktVorschlag::ausZahlung('Lea Beispiel', null, 'CH5604835012345678009')['sprache']);
    }

    public function test_no_name_gives_no_proposal(): void
    {
        $this->assertNull(KontaktVorschlag::ausZahlung('  ', 'Gasse 1, 8000 Zürich'));
        $this->assertNull(KontaktVorschlag::ausZahlung(null, null));
    }
}
