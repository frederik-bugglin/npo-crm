# npo-crm

Ein Open-Source-CRM für Vereine und Stiftungen in der Schweiz, in Deutschland und Österreich. Der Name ist ein Arbeitstitel.

**Stand:** in Entwicklung (Version 0.4.0). Die Funktionen für v1 sind umgesetzt und auf einer nachgebauten Webhosting-Umgebung getestet. Releases zum Ausprobieren auf der Release-Seite, noch nicht produktiv im Einsatz.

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
- **v2 Vereinsjahr komplett:** Sitzungen und Mitgliederversammlung (Einladung mit Anhängen, Präsenz und Stimmrecht, Protokoll mit Beschlüssen, Wahlen und Pendenzen), Buchhaltung mit Rechnungsbelegen und Spesen (Scannen, Kontieren), Kassenbuch für Bargeld, Jahresrechnung nach Swiss GAAP FER 21, Jahresbericht, Newsletter und Serienbriefe, Spendenaufrufe, Dokumente, optionale Nextcloud-Anbindung (Dokumente, Anmeldung, Kalender, Kontakte).
- **v3 Grössere Organisationen:** Budget und Controlling, Stiftungsfundraising mit Reporting, Personal, Räume und Ressourcen.

## Leitplanken

- **Einfach selbst hostbar:** soll auf normalem Webhosting laufen, ohne Docker und ohne Shell-Zugang.
- **Schweiz zuerst:** CHF und Schweizer Spendenbescheinigung. Deutschland (Zuwendungsbestätigung, SEPA) und Österreich folgen später.
- **Datenschutz:** nach revDSG und DSGVO, mit Audit-Log für Änderungen an Personendaten.
- **Barrierefrei:** WCAG 2.2 AA.
- **Mobil:** funktioniert vollständig auf dem Smartphone, nicht nur am Computer.

## Installation

npo-crm läuft auf normalem Webhosting mit PHP, ohne Shell-Zugang.

**Voraussetzungen:** PHP 8.4 oder neuer mit den üblichen Erweiterungen (u.a. gd, zip, mbstring, pdo_mysql), eine leere MySQL- oder MariaDB-Datenbank. Der Installer prüft alles und sagt, was fehlt.

1. Das Paket `npo-crm-<version>.zip` von der Release-Seite herunterladen und entpacken.
2. Den Ordner `npo-crm` per FTP hochladen. Den Webordner (Document Root) im Kundenbereich des Hosters auf `npo-crm/public` stellen. Geht das nicht, leitet die mitgelieferte `.htaccess` alles dorthin weiter.
3. Die Adresse im Browser öffnen. Der Installer verlangt einen Code aus der Datei `storage/app/installationscode.txt` (per FTP lesbar), damit niemand sonst die Installation übernehmen kann.
4. Datenbank, Organisation und ersten Zugang eintragen. Zum Schluss zeigt der Installer, wie der Cron eingerichtet wird: als Befehl oder als Webadresse, je nach Hoster.

**Update:** Das neue Paket per FTP über die bestehenden Dateien laden (`.env` und `storage/` bleiben). Beim nächsten Aufruf führt npo-crm die Administration durch das Update: zuerst eine Sicherung der Datenbank, dann die Anpassungen Schritt für Schritt.

**Sicherungen:** Unter «Sicherungen» entsteht ein Zip mit Datenbank und hochgeladenen Dateien, standardmässig auch jeden Sonntag automatisch. Herunterladen und an einem zweiten Ort aufbewahren. Das Einspielen einer Sicherung über die Weboberfläche folgt in einer späteren Version, das Format (Tabellen als JSON-Zeilen) ist dafür ausgelegt.

**Paket selbst bauen:** `scripts/release.sh` (braucht Composer, Node und zip).

## Mehr dazu

Das ganze Konzept mit Roadmap, Datenmodell und offenen Fragen steht in [docs/designs/npo-crm-fundament.md](docs/designs/npo-crm-fundament.md).

## Lizenz

[AGPL-3.0](LICENSE)

Mitgelieferte Daten: Das Verzeichnis der Postleitzahlen und Ortschaften (`app/resources/data/ortschaften-ch-li.csv`) stammt aus dem amtlichen Ortschaftenverzeichnis, ©swisstopo, [Nutzungsbedingungen](https://www.swisstopo.admin.ch/ogd-conditions). Aktualisieren mit `php artisan ortschaften:aktualisieren`.
