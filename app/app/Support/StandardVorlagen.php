<?php

namespace App\Support;

use App\Models\Kontakt;
use App\Models\Organisation;

/**
 * Built-in texts for every document type. Organisations may override them per language;
 * mandatory content (amounts, legal notes, payment part) is added by the document itself
 * and cannot be removed through the text.
 */
final class StandardVorlagen
{
    public const PLATZHALTER_ALLGEMEIN = [
        'anrede' => 'Briefanrede, z.B. «Sehr geehrte Frau Muster»',
        'anrede_du' => 'Briefanrede per du, z.B. «Liebe Anna»',
        'vorname' => 'Vorname',
        'nachname' => 'Nachname',
        'name' => 'Vor- und Nachname oder Name der Organisation',
        'organisation' => 'Name eures Vereins',
        'datum' => 'Datum des Dokuments',
    ];

    public const ARTEN = [
        'beitragsrechnung' => [
            'titel' => 'Beitragsrechnung',
            'mail' => true,
            'beschreibung' => 'Jährliche Rechnung für den Mitgliederbeitrag, mit QR-Einzahlungsschein.',
            'platzhalter' => ['betrag' => 'Beitrag in CHF', 'jahr' => 'Beitragsjahr', 'faellig' => 'Zahlbar bis', 'mitgliedschaft' => 'Art der Mitgliedschaft'],
        ],
        'mahnung' => [
            'titel' => 'Zahlungserinnerung',
            'mail' => true,
            'beschreibung' => 'Freundliche Erinnerung für offene Beiträge, mit QR-Einzahlungsschein.',
            'platzhalter' => ['betrag' => 'Offener Betrag in CHF', 'jahr' => 'Beitragsjahr', 'faellig' => 'Neues Zahlungsziel', 'stufe' => 'Mahnstufe (1, 2, …)'],
        ],
        'spendenbescheinigung' => [
            'titel' => 'Spendenbescheinigung',
            'mail' => true,
            'beschreibung' => 'Jahresbescheinigung für die Steuererklärung. Die Liste der Zuwendungen und der Pflichthinweis werden immer angefügt.',
            'platzhalter' => ['betrag' => 'Total der Zuwendungen', 'jahr' => 'Bescheinigungsjahr', 'zuwendungen' => 'Liste der Zuwendungen als eigener Absatz (ohne diesen Platzhalter steht sie nach dem Text)'],
        ],
        'dankesbrief' => [
            'titel' => 'Dankesbrief',
            'mail' => true,
            'beschreibung' => 'Dank für alle noch nicht verdankten Spenden einer Person in einem Brief.',
            'platzhalter' => ['spenden_text' => '«deine Spende von CHF 50.00 vom 01.04.2026» oder bei mehreren «deine 3 Spenden von insgesamt CHF 320.00»', 'betrag' => 'Total der verdankten Spenden in CHF', 'spendendatum' => 'Datum der letzten Spende', 'anzahl' => 'Anzahl Spenden', 'zuwendungen' => 'Liste der Spenden als eigener Absatz, nur bei mehreren Spenden (ohne diesen Platzhalter steht sie nach dem Text)'],
        ],
        'selbstpflege' => [
            'titel' => 'Adressen prüfen lassen',
            'mail' => true,
            'beschreibung' => 'Brief oder E-Mail mit persönlichem Link, über den Mitglieder ihre Angaben selbst prüfen.',
            'platzhalter' => ['link' => 'Persönlicher Link', 'code' => 'Kurzcode für den Brief', 'frist' => 'Antwort bis'],
        ],
        'brief' => [
            'titel' => 'Allgemeiner Brief',
            'beschreibung' => 'Grundlage für einzelne Briefe und den Einzahlungsschein ohne Rechnung.',
            'platzhalter' => [],
        ],
    ];

    private const TEXTE = [
        'beitragsrechnung' => [
            'betreff' => 'Mitgliederbeitrag {jahr}',
            'text' => "{anrede_du}\n\nHerzlichen Dank, dass du {organisation} als {mitgliedschaft} unterstützt. Für das Jahr {jahr} beträgt dein Beitrag CHF {betrag}.\n\nBitte überweise ihn bis {faellig} mit dem Einzahlungsschein unten. Hast du bereits bezahlt, ist dieses Schreiben erledigt.\n\nFreundliche Grüsse",
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.',
        ],
        'mahnung' => [
            'betreff' => 'Erinnerung: Mitgliederbeitrag {jahr}',
            'text' => "{anrede_du}\n\nVielleicht ist es untergegangen: Dein Mitgliederbeitrag {jahr} von CHF {betrag} ist noch offen. Bitte überweise ihn bis {faellig} mit dem Einzahlungsschein unten.\n\nHat sich deine Zahlung mit diesem Schreiben gekreuzt, betrachte es als erledigt. Bei Fragen melde dich gern.\n\nFreundliche Grüsse",
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.',
        ],
        'spendenbescheinigung' => [
            'betreff' => 'Spendenbescheinigung {jahr}',
            'text' => "{anrede_du}\n\nHerzlichen Dank für deine Unterstützung im Jahr {jahr}. Wir bestätigen dir gern die folgenden Zuwendungen von insgesamt CHF {betrag} für deine Steuererklärung.\n\n{zuwendungen}\n\nFreundliche Grüsse",
            'mail_zusatz' => 'Die Bescheinigung mit allen Zuwendungen findest du als PDF im Anhang. Bewahre sie für deine Steuererklärung auf.',
        ],
        'dankesbrief' => [
            'betreff' => 'Herzlichen Dank für deine Unterstützung',
            'text' => "{anrede_du}\n\nHerzlichen Dank für {spenden_text}. Deine Unterstützung hilft uns sehr.\n\n{zuwendungen}\n\nFreundliche Grüsse",
            'mail_zusatz' => '',
        ],
        'selbstpflege' => [
            'betreff' => 'Stimmen deine Angaben noch?',
            'text' => "{anrede_du}\n\nDamit Rechnungen und Bescheinigungen richtig ankommen, bitten wir dich, deine Adresse und E-Mail kurz zu prüfen. Das dauert eine Minute:\n\n{link}\n\nOhne Internet? Ruf uns an oder schreib uns, dann übernehmen wir das. Bitte bis {frist}.\n\nFreundliche Grüsse",
            'mail_zusatz' => '',
        ],
        'brief' => [
            'betreff' => 'Einzahlungsschein',
            'text' => "{anrede_du}\n\nUnten findest du einen Einzahlungsschein für deine Zahlung an {organisation}. Herzlichen Dank.\n\nFreundliche Grüsse",
        ],
    ];

    /** @return array{betreff: string, text: string} */
    public static function text(string $art, string $sprache = 'de'): array
    {
        // v1 ships German defaults only; other languages start from the German text.
        return (self::TEXTE[$art] ?? []) + ['betreff' => '', 'text' => '', 'mail_zusatz' => ''];
    }

    /** Placeholder values that come from the organisation and the date. */
    public static function organisationWerte(Organisation $o): array
    {
        return [
            'organisation' => $o->name,
            'datum' => now()->format('d.m.Y'),
        ];
    }

    /** Placeholder values that come from the contact. */
    public static function kontaktWerte(?Kontakt $k): array
    {
        if (! $k) {
            return ['anrede' => 'Guten Tag', 'anrede_du' => 'Hallo', 'vorname' => '', 'nachname' => '', 'name' => ''];
        }
        if ($k->istOrganisation()) {
            $anrede = 'Sehr geehrte Damen und Herren';
            $du = 'Guten Tag';
        } else {
            $anrede = match ($k->anrede) {
                'frau' => "Sehr geehrte Frau {$k->nachname}",
                'herr' => "Sehr geehrter Herr {$k->nachname}",
                default => trim("Guten Tag {$k->vorname} {$k->nachname}"),
            };
            // Without a first name "Liebe" alone would read oddly, so the formal greeting stays.
            $du = blank($k->vorname) ? $anrede : match ($k->anrede) {
                'frau' => "Liebe {$k->vorname}",
                'herr' => "Lieber {$k->vorname}",
                default => "Hallo {$k->vorname}",
            };
        }

        return ['anrede' => $anrede, 'anrede_du' => $du, 'vorname' => (string) $k->vorname, 'nachname' => (string) $k->nachname, 'name' => $k->anzeigename()];
    }
}
