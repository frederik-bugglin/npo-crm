<?php

namespace Tests\Unit;

use App\Support\KontaktVorschlag;
use App\Support\Ortschaften;
use PHPUnit\Framework\TestCase;

class OrtschaftenTest extends TestCase
{
    public function test_official_csv_becomes_one_line_per_postcode_and_place(): void
    {
        $csv = "\xEF\xBB\xBFOrtschaftsname;PLZ4;Zusatzziffer;ZIP_ID;Gemeindename;BFS-Nr;Kantonskürzel;Adressenanteil;E;N;Sprache;Validity\n"
            ."Musterdorf;9999;00;1;Nachbargemeinde;100;ZH;2.5 %;8.5;47.3;de;2008-07-01\n"
            ."Musterdorf;9999;00;1;Musterdorf;101;ZH;97.5 %;8.5;47.3;de;2008-07-01\n"
            ."Ahausen;9999;00;2;Musterdorf;101;ZH;100 %;8.5;47.3;de;2008-07-01\n"
            ."Exemple-Ville;1999;00;3;Exemple;5000;VD;100 %;6.6;46.5;multiple;2008-07-01\n"
            ."Vaduz;9490;00;4;Vaduz;7001;;100 %;9.5;47.1;de;2008-07-01\n";

        $this->assertSame(
            "plz;ort;kanton;land;sprache\n1999;Exemple-Ville;VD;CH;\n9490;Vaduz;;LI;de\n9999;Ahausen;ZH;CH;de\n9999;Musterdorf;ZH;CH;de\n",
            Ortschaften::ausAmtlicherCsv($csv),
        );
    }

    public function test_missing_columns_are_reported(): void
    {
        $this->expectException(\RuntimeException::class);
        Ortschaften::ausAmtlicherCsv("PLZ;Ort\n8000;Zürich\n");
    }

    public function test_shipped_directory_finds_places_by_postcode_and_exact_name(): void
    {
        $this->assertGreaterThan(4000, count(Ortschaften::alle()));
        $this->assertContains('Brig', array_column(Ortschaften::fuerPlz('3900'), 'ort'));
        $this->assertSame('LI', Ortschaften::finde('9490', 'vaduz')['land']);
        $this->assertNull(Ortschaften::finde('1010', 'Wien'));
    }

    public function test_new_contact_takes_country_and_language_from_the_directory(): void
    {
        $vaduz = KontaktVorschlag::ausZahlung('Lea Beispiel', 'Gasse 1, 9490 Vaduz');
        $this->assertSame(['LI', 'de'], [$vaduz['land'], $vaduz['sprache']]);

        $genf = KontaktVorschlag::ausZahlung('Léa Exemple', 'Rue Modèle 1, 1201 Genève');
        $this->assertSame(['CH', 'fr'], [$genf['land'], $genf['sprache']]);

        $lugano = KontaktVorschlag::ausZahlung('Lia Esempio', 'Via Modello 1, 6900 Lugano', 'CH5604835012345678009');
        $this->assertSame(['CH', 'it'], [$lugano['land'], $lugano['sprache']]);

        // Bilingual Biel and Romansh places keep German as the letter language.
        $this->assertSame('de', KontaktVorschlag::ausZahlung('Lea Beispiel', 'Gasse 1, 2502 Biel/Bienne')['sprache']);
        $this->assertSame('de', KontaktVorschlag::ausZahlung('Lea Beispiel', 'Via 1, 7500 St. Moritz')['sprache']);

        // An Austrian place with a Swiss postcode is not taken for Switzerland's 1010 Lausanne.
        $wien = KontaktVorschlag::ausZahlung('Lea Beispiel', 'Gasse 1, 1010 Wien', null, 'AT');
        $this->assertSame(['AT', 'de'], [$wien['land'], $wien['sprache']]);
    }
}
