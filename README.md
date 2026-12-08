# npo-crm

Ein Open-Source-CRM für Vereine und Stiftungen in der Schweiz, in Deutschland und Österreich. Der Name ist ein Arbeitstitel.

**Stand:** in Planung, noch kein lauffähiger Code.

## Worum es geht

Viele Vereine und Stiftungen führen Mitglieder, Spenden und Finanzen in Excel oder in mehreren Programmen nebeneinander. Drei Arbeiten kosten jedes Jahr besonders viel Zeit:

- **Im Januar:** Spendenbescheinigungen für das Vorjahr erstellen, meist per Serienbrief.
- **Die Beiträge:** Rechnungen verschicken, Zahlungen abhaken, säumige Mitglieder mahnen.
- **Das ganze Jahr:** veraltete Adressen und E-Mails nachführen.

npo-crm führt durch das Vereinsjahr und übernimmt diese Arbeiten:

1. Im Dezember bekommen alle Mitglieder einen persönlichen Link und prüfen ihre Daten selbst, ohne Login. Änderungen gelten erst, wenn sie im Verein jemand übernimmt.
2. Spenden und Beiträge kommen per Kontoauszug (camt.053/054) ins System. Mit QR-Einzahlungsscheinen ordnet es die Zahlungen automatisch zu.
3. Im Januar erzeugt das System die Spendenbescheinigungen als PDF und verschickt sie per Mail.
4. Danach gehen die Beitragsrechnungen raus, offene Beiträge werden gemahnt.

## Geplante Versionen

- **v1 Jahresablauf:** Selbstpflege der Mitglieder, Zahlungsimport inklusive Online-Spenden von RaiseNow, TWINT und Co., Spendenbescheinigungen, Beitragslauf mit Mahnungen, Umzug aus Webling, ClubDesk oder Excel. Alle Belege im eigenen Erscheinungsbild (Logo, Schriften, Texte).
- **v2 Vereinsjahr komplett:** Sitzungen und Mitgliederversammlung (Einladung mit Anhängen, Präsenz und Stimmrecht, Protokoll mit Beschlüssen, Wahlen und Pendenzen), Buchhaltung mit Rechnungsbelegen und Spesen (Scannen, Kontieren), Jahresrechnung nach Swiss GAAP FER 21, Jahresbericht, Newsletter und Serienbriefe, Spendenaufrufe, Dokumente, optionale Nextcloud-Anbindung (Dokumente, Anmeldung, Kalender, Kontakte).
- **v3 Grössere Organisationen:** Budget und Controlling, Stiftungsfundraising mit Reporting, Personal, Räume und Ressourcen.

## Leitplanken

- **Einfach selbst hostbar:** soll auf normalem Webhosting laufen, ohne Docker und ohne Shell-Zugang.
- **Schweiz zuerst:** CHF und Schweizer Spendenbescheinigung. Deutschland (Zuwendungsbestätigung, SEPA) und Österreich folgen später.
- **Datenschutz:** nach revDSG und DSGVO, mit Audit-Log für Änderungen an Personendaten.
- **Barrierefrei:** WCAG 2.2 AA.
- **Mobil:** funktioniert vollständig auf dem Smartphone, nicht nur am Computer.

## Mehr dazu

Das ganze Konzept mit Roadmap, Datenmodell und offenen Fragen steht in [docs/designs/npo-crm-fundament.md](docs/designs/npo-crm-fundament.md).

## Lizenz

[AGPL-3.0](LICENSE)
