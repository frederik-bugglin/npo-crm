<?php

namespace App\Support;

use App\Models\Anrede;
use App\Models\Kontakt;
use App\Models\Organisation;
use Illuminate\Support\Collection;

/**
 * Built-in texts for every document type. Organisations may override them per language;
 * mandatory content (amounts, legal notes, payment part) is added by the document itself
 * and cannot be removed through the text.
 */
final class StandardVorlagen
{
    public const PLATZHALTER_ALLGEMEIN = [
        'anrede' => 'Briefanrede per Sie, z.B. «Sehr geehrte Frau Muster»',
        'anrede_du' => 'Briefanrede per du, z.B. «Liebe Anna»',
        'vorname' => 'Vorname',
        'nachname' => 'Nachname',
        'name' => 'Vor- und Nachname oder Name der Organisation',
        'organisation' => 'Name eures Vereins',
        'waehrung' => 'Währung, z.B. CHF oder EUR',
        'datum' => 'Datum des Dokuments',
    ];

    public const ARTEN = [
        'beitragsrechnung' => [
            'titel' => 'Beitragsrechnung',
            'mail' => true,
            'beschreibung' => 'Jährliche Rechnung für den Mitgliederbeitrag, mit QR-Einzahlungsschein.',
            'platzhalter' => ['betrag' => 'Beitrag ohne Währung, z.B. 80.00', 'jahr' => 'Beitragsjahr', 'faellig' => 'Zahlbar bis', 'mitgliedschaft' => 'Art der Mitgliedschaft'],
        ],
        'mahnung' => [
            'titel' => 'Zahlungserinnerung',
            'mail' => true,
            'beschreibung' => 'Freundliche Erinnerung für offene Beiträge, mit QR-Einzahlungsschein.',
            'platzhalter' => ['betrag' => 'Offener Betrag ohne Währung', 'jahr' => 'Beitragsjahr', 'faellig' => 'Neues Zahlungsziel', 'stufe' => 'Mahnstufe (1, 2, …)'],
        ],
        'mahnung_2' => [
            'titel' => 'Zweite Zahlungserinnerung',
            'mail' => true,
            'beschreibung' => 'Ab der zweiten Erinnerung, etwas bestimmter. Passt ihr nur die erste Erinnerung an, gilt deren Text auch hier.',
            'platzhalter' => ['betrag' => 'Offener Betrag ohne Währung', 'jahr' => 'Beitragsjahr', 'faellig' => 'Neues Zahlungsziel', 'stufe' => 'Mahnstufe (2, 3, …)'],
        ],
        'spendenbescheinigung' => [
            'titel' => 'Spendenbescheinigung',
            'mail' => true,
            'beschreibung' => 'Jahresbescheinigung für die Steuererklärung. Die Liste der Zuwendungen und der Pflichthinweis werden immer angefügt.',
            'platzhalter' => ['betrag' => 'Total der Zuwendungen ohne Währung', 'jahr' => 'Bescheinigungsjahr', 'zuwendungen' => 'Liste der Zuwendungen als eigener Absatz (ohne diesen Platzhalter steht sie nach dem Text)'],
        ],
        'dankesbrief' => [
            'titel' => 'Dankesbrief',
            'mail' => true,
            'beschreibung' => 'Dank für alle noch nicht verdankten Spenden einer Person in einem Brief.',
            'platzhalter' => ['spenden_text' => '«deine Spende von CHF 50.00 vom 01.04.2026» oder bei mehreren «deine 3 Spenden von insgesamt CHF 320.00»', 'betrag' => 'Total der verdankten Spenden ohne Währung', 'spendendatum' => 'Datum der letzten Spende', 'anzahl' => 'Anzahl Spenden', 'zuwendungen' => 'Liste der Spenden als eigener Absatz, nur bei mehreren Spenden (ohne diesen Platzhalter steht sie nach dem Text)'],
        ],
        'dankesbrief_haushalt' => [
            'titel' => 'Dankesbrief an einen Haushalt',
            'mail' => false,
            'beschreibung' => 'Gemeinsamer Brief, wenn mehrere Personen am selben Wohnort per Post verdankt werden. Wer E-Mail hat, bekommt den persönlichen Dankesbrief. Die Unterschriften sind dieselben wie beim Dankesbrief, solange ihr hier keine eigenen wählt.',
            'platzhalter' => ['spenden_text' => '«eure Spende von CHF 50.00 vom 01.04.2026» oder bei mehreren «eure 3 Spenden von insgesamt CHF 320.00»', 'betrag' => 'Total der verdankten Spenden ohne Währung', 'spendendatum' => 'Datum der letzten Spende', 'anzahl' => 'Anzahl Spenden', 'zuwendungen' => 'Liste der Spenden mit Vornamen als eigener Absatz, nur bei mehreren Spenden'],
        ],
        'selbstpflege' => [
            'titel' => 'Adressen prüfen lassen',
            'mail' => true,
            'beschreibung' => 'Brief oder E-Mail mit persönlichem Link, über den Mitglieder ihre Angaben selbst prüfen.',
            'platzhalter' => ['link' => 'Persönlicher Link', 'code' => 'Kurzcode für den Brief', 'frist' => 'Antwort bis'],
        ],
        'einladung' => [
            'titel' => 'Einladung zur Sitzung',
            'mail' => true,
            'beschreibung' => 'Einladung zur Mitgliederversammlung, Vorstandssitzung oder einer anderen Sitzung, mit Traktanden. Der Satz für die E-Mail erscheint nur, wenn Unterlagen angehängt sind.',
            'platzhalter' => ['sitzung' => 'Titel der Sitzung', 'sitzungsdatum' => 'Datum mit Wochentag, z.B. «Freitag, 20. März 2027»', 'zeit' => 'Beginn, z.B. 19:30', 'ort' => 'Ort', 'traktanden' => 'Traktandenliste als eigener Absatz, nummeriert', 'hinweis' => 'Hinweis aus der Sitzung, z.B. Anmeldung oder Apéro'],
        ],
        'rundschreiben' => [
            'titel' => 'Rundschreiben und Einladung',
            'mail' => false,
            'beschreibung' => 'Anfangstext für ein neues Rundschreiben, z.B. die Einladung zur Vereinsversammlung. Angaben in eckigen Klammern füllt ihr bei jedem Versand aus.',
            'platzhalter' => [],
        ],
        'abstimmung' => [
            'titel' => 'Online-Abstimmung',
            'mail' => true,
            'beschreibung' => 'Persönlicher Link zur Online-Abstimmung vor einer Sitzung. Auf Papier steht zusätzlich ein QR-Code unter dem Link.',
            'platzhalter' => ['abstimmung' => 'Titel der Abstimmung', 'sitzung' => 'Titel der Sitzung', 'frist' => 'Abstimmen bis, mit Wochentag und Zeit', 'fragen' => 'Die Fragen, nummeriert', 'link' => 'Persönlicher Link als eigener Absatz'],
        ],
        'brief' => [
            'titel' => 'Allgemeiner Brief',
            'beschreibung' => 'Grundlage für einzelne Briefe und den Einzahlungsschein ohne Rechnung.',
            'platzhalter' => [],
        ],
    ];

    /** Languages with their own letter texts; other contact languages get German. */
    public const SPRACHEN = ['de' => 'Deutsch', 'fr' => 'Französisch', 'it' => 'Italienisch'];

    /** @var array<string, array> */
    private static array $texte = [];

    public static function sprache(?string $sprache): string
    {
        return isset(self::SPRACHEN[$sprache]) ? $sprache : 'de';
    }

    /** @return array{betreff: string, text: string, mail_zusatz: string} */
    public static function text(string $art, string $sprache = 'de', string $form = 'du'): array
    {
        $sprache = self::sprache($sprache);
        self::$texte[$sprache] ??= require __DIR__."/Vorlagentexte/{$sprache}.php";

        return (self::$texte[$sprache][$form === 'sie' ? 'sie' : 'du'][$art] ?? []) + ['betreff' => '', 'text' => '', 'mail_zusatz' => ''];
    }

    /** Placeholder values that come from the organisation and the date. */
    public static function organisationWerte(Organisation $o): array
    {
        return [
            'organisation' => $o->name,
            'waehrung' => $o->waehrung ?: 'CHF',
            'datum' => now()->format('d.m.Y'),
        ];
    }

    /** Placeholder values that come from the contact, in the contact's language unless one is given. */
    public static function kontaktWerte(?Kontakt $k, ?string $sprache = null): array
    {
        $sprache = self::sprache($sprache ?? $k?->sprache);
        $gruss = fn (string $form, string $fall, array $werte = []) => __("brief.{$form}.{$fall}", $werte, $sprache);
        if (! $k) {
            return ['anrede' => $gruss('anrede', 'leer'), 'anrede_du' => $gruss('anrede_du', 'leer'), 'vorname' => '', 'nachname' => '', 'name' => ''];
        }
        $werte = ['vorname' => (string) $k->vorname, 'nachname' => (string) $k->nachname, 'name' => trim("{$k->vorname} {$k->nachname}")];
        if ($k->istOrganisation()) {
            $anrede = $gruss('anrede', 'organisation');
            $du = $gruss('anrede_du', 'organisation');
        } else {
            // The organisation's own wording first; a blank text falls back to the neutral greeting.
            $a = Anrede::fuer($k);
            $anrede = $a?->text('sie', $sprache, $werte) ?: $gruss('anrede', 'person', $werte);
            // Without a first name the informal greeting would read oddly, so the formal one stays.
            $du = blank($k->vorname) ? $anrede : ($a?->text('du', $sprache, $werte) ?: $gruss('anrede_du', 'person', $werte));
        }

        return ['anrede' => $anrede, 'anrede_du' => $du, ...$werte, 'name' => $k->anzeigename()];
    }

    /**
     * Placeholder values for a household: the greetings of all people in one line
     * («Liebe Anna, lieber Beat»), first names joined, the shared name.
     *
     * @param  Collection<int, Kontakt>  $kontakte
     */
    public static function haushaltWerte(Collection $kontakte, string $sprache): array
    {
        $einzeln = $kontakte->map(fn (Kontakt $k) => self::kontaktWerte($k, $sprache));
        $und = ' '.__('brief.und', [], $sprache).' ';
        $vornamen = $kontakte->map(fn (Kontakt $k) => (string) $k->vorname)->filter()->values()->all();
        $letzter = array_pop($vornamen);

        return [
            'anrede' => self::gemeinsameAnrede($einzeln->pluck('anrede')->all(), $sprache),
            'anrede_du' => self::gemeinsameAnrede($einzeln->pluck('anrede_du')->all(), $sprache),
            'vorname' => $vornamen ? implode(', ', $vornamen).$und.$letzter : (string) $letzter,
            'nachname' => (string) $kontakte->first()->nachname,
            'name' => Kontakt::gemeinsameAdresszeilen($kontakte)[0],
        ];
    }

    /** Greetings joined by commas; French keeps «Madame, Monsieur» capitalised, German and Italian continue in lower case. */
    private static function gemeinsameAnrede(array $anreden, string $sprache): string
    {
        $komma = str_ends_with(trim($anreden[0]), ',');
        $teile = array_values(array_unique(array_map(fn (string $a) => rtrim(trim($a), ','), $anreden)));
        $text = array_shift($teile);
        foreach ($teile as $teil) {
            $text .= ', '.($sprache === 'fr' ? $teil : mb_lcfirst($teil));
        }

        return $text.($komma ? ',' : '');
    }
}
