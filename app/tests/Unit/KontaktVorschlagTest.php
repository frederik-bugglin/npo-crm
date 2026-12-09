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

    public function test_no_name_gives_no_proposal(): void
    {
        $this->assertNull(KontaktVorschlag::ausZahlung('  ', 'Gasse 1, 8000 Zürich'));
        $this->assertNull(KontaktVorschlag::ausZahlung(null, null));
    }
}
