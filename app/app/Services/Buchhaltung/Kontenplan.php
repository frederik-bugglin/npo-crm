<?php

namespace App\Services\Buchhaltung;

/**
 * Default chart of accounts for associations and foundations, after the Swiss SME chart (Kontenrahmen KMU).
 * Every organisation gets its own copy and may adapt it; the roles connect accounts to automatic bookings.
 */
final class Kontenplan
{
    /** @return list<array{0: string, 1: string, 2: string, 3: ?string}> number, name, kind, role */
    public static function standard(): array
    {
        return [
            ['1000', 'Kasse', 'aktiv', 'kasse'],
            ['1020', 'Bank', 'aktiv', 'bank'],
            ['1090', 'Zahlungsanbieter (Online-Spenden)', 'aktiv', 'anbieter'],
            ['1099', 'Ungeklärte Zahlungen', 'aktiv', 'ungeklaert'],
            ['1100', 'Offene Mitgliederbeiträge', 'aktiv', 'debitoren'],
            ['1300', 'Aktive Rechnungsabgrenzung', 'aktiv', null],
            ['1500', 'Mobiliar und Einrichtungen', 'aktiv', null],
            ['2000', 'Verbindlichkeiten', 'passiv', 'verbindlichkeiten'],
            ['2030', 'Vorauszahlungen von Mitgliedern', 'passiv', 'guthaben'],
            ['2300', 'Passive Rechnungsabgrenzung', 'passiv', null],
            ['2600', 'Zweckgebundene Fonds', 'passiv', null],
            ['2800', 'Organisationskapital', 'passiv', 'kapital'],
            ['3000', 'Mitgliederbeiträge', 'ertrag', 'beitraege'],
            ['3100', 'Spenden', 'ertrag', 'spenden'],
            ['3400', 'Beiträge der öffentlichen Hand', 'ertrag', null],
            ['3600', 'Ertrag aus Anlässen', 'ertrag', null],
            ['3800', 'Übriger Ertrag', 'ertrag', null],
            ['4000', 'Projektaufwand', 'aufwand', null],
            ['5000', 'Personalaufwand', 'aufwand', null],
            ['6000', 'Raumaufwand', 'aufwand', null],
            ['6500', 'Verwaltungsaufwand', 'aufwand', null],
            ['6510', 'Porto und Versand', 'aufwand', null],
            ['6570', 'Informatik', 'aufwand', null],
            ['6600', 'Aufwand für Anlässe', 'aufwand', null],
            ['6800', 'Bank- und Zahlungsgebühren', 'aufwand', 'gebuehren'],
            ['6890', 'Kassendifferenzen', 'aufwand', 'kassendifferenzen'],
            ['6940', 'Kursdifferenzen', 'aufwand', 'kursdifferenzen'],
        ];
    }
}
