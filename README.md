# npo-crm

Ein Open-Source-CRM für kleine Vereine und Stiftungen in der Schweiz, in Deutschland und Österreich. Der Name ist ein Arbeitstitel.

**Stand:** in Planung, noch kein lauffähiger Code.

## Worum es geht

In vielen kleinen Vereinen führt eine ehrenamtliche Kassierin die Mitglieder und Spenden in Excel. Zwei Arbeiten kosten jedes Jahr besonders viel Zeit:

- **Im Januar:** Spendenbescheinigungen für das Vorjahr erstellen, meist per Serienbrief.
- **Das ganze Jahr:** veraltete Adressen und E-Mails nachführen.

npo-crm soll diesen Jahresablauf übernehmen:

1. Im Dezember bekommen alle Mitglieder einen persönlichen Link und prüfen ihre Daten selbst, ohne Login. Änderungen gelten erst, wenn die Kassierin sie übernimmt.
2. Spenden und Beiträge kommen per Kontoauszug (camt.053/054) ins System. Mit QR-Einzahlungsscheinen ordnet es die Zahlungen automatisch zu.
3. Im Januar erzeugt das System die Spendenbescheinigungen als PDF und verschickt sie per Mail.

## Leitplanken

- **Einfach selbst hostbar:** soll auf normalem Webhosting laufen, ohne Docker und ohne Shell-Zugang.
- **Schweiz zuerst:** CHF und Schweizer Spendenbescheinigung. Deutschland (Zuwendungsbestätigung, SEPA) und Österreich folgen später.
- **Datenschutz:** nach revDSG und DSGVO, mit Audit-Log für Änderungen an Personendaten.
- **Barrierefrei:** WCAG 2.2 AA.

## Bewusst nicht in der ersten Version

Pipeline und Deals, Kampagnen, Newsletter, Ehrenamt-Einsätze, direkte Bankanbindung, SEPA, Bescheinigungen für Deutschland und Österreich, Mitglieder-Login.

## Mehr dazu

Das ganze Konzept mit Datenmodell und offenen Fragen steht in [docs/designs/npo-crm-fundament.md](docs/designs/npo-crm-fundament.md).

## Lizenz

[AGPL-3.0](LICENSE)
