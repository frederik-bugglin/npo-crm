# Design: Open-Source-CRM für NPO, Fundament mit Jahresablauf

## Problem Statement

Kleine Vereine und Stiftungen im DACH-Raum verwalten Mitglieder und Spenden in Excel und Word. Die Arbeit liegt meist bei einer ehrenamtlichen Kassierin. Zwei Momente sind besonders mühsam:

1. **Der Januar:** Für jede Spenderin und jeden Spender eine Spendenbescheinigung über das Vorjahr erstellen und verschicken, heute per Serienbrief aus einer Excel-Liste.
2. **Veraltete Daten:** Adressen und E-Mails stimmen nicht mehr. Nachfragen, Rückläufer und Korrekturen landen bei der Kassierin.

Bestehende Lösungen sind entweder Open Source, aber für kleine Vereine zu komplex (CiviCRM), oder proprietär und kostenpflichtig (Webling, ClubDesk, Fairgate in der Schweiz; easyVerein, Campai in Deutschland).

## What Makes This Cool

Die Arbeit verschiebt sich von der Kassierin zum System und zu den Mitgliedern selbst. Im Dezember bekommen alle einen persönlichen Link («Stimmt deine Adresse noch?»), ohne Login. Im Januar gehen die Spendenbescheinigungen per Knopfdruck als PDF per Mail raus, mit bereinigten Daten. Ein jährlicher Ablauf, der heute ein Wochenende kostet, wird zu einer Viertelstunde.

## Constraints

- **Einfach selbst hostbar**, idealerweise auf normalem Webhosting (MySQL/MariaDB, Cron). Keine Pflicht für Redis, Docker oder Shell-Zugang im Betrieb. Diese Leitplanke engt die Stack-Wahl ein (siehe Open Questions).
- **Schweiz zuerst:** CHF, Schweizer Spendenbescheinigung, Sprache de-CH. Deutschland und Österreich später.
- **Datenschutz:** revDSG (CH) und DSGVO (DE/AT). Audit-Log für Änderungen an Personendaten, Export der eigenen Daten möglich.
- **Barrierefreiheit:** WCAG 2.2 AA für Verwaltungsmasken und die öffentliche Selbstpflege-Seite.
- **Open Source:** Lizenz voraussichtlich AGPL-3.0 (noch offen).

## Premises

1. Der Kern ist der Jahresablauf (Selbstpflege-Link, dann Spendenbescheinigung). Weitere CRM-Funktionen wie Pipeline, Aktivitäten oder Segmente kommen erst, wenn dieser Ablauf funktioniert.
2. Zielnutzerin ist die ehrenamtliche Kassierin eines kleinen Vereins oder einer kleinen Stiftung, heute mit Excel und Word. Grosse NPO mit Fundraising-Abteilung sind nicht die erste Zielgruppe.
3. Schweiz zuerst.
4. Selbst hostbar auf normalem Webhosting ist eine harte Leitplanke.
5. Das Tool muss im Januar deutlich weniger Aufwand machen als der Serienbrief, sonst wechselt niemand.

## Approaches Considered

- **A: Jahresabschluss-App** (nur Person, Haushalt, Spende; schnell zeigbar). Nicht gewählt: Das Datenmodell soll von Anfang an tragen, statt später umgebaut zu werden.
- **B: CRM-Fundament zuerst** (gewählt, siehe unten).
- **C: Excel rein, Excel raus** (kein dauerhafter Datenbestand). Nicht gewählt: kein CRM, späterer Neubau nötig.

## Recommended Approach: B, CRM-Fundament mit Jahresablauf als erster Funktion

Der Tech-Stack ist bewusst noch offen. Das Datenmodell für die Kernobjekte wird vollständig und sauber angelegt, die Oberfläche bleibt aber auf den Jahresablauf begrenzt. Fundament heisst hier: tragfähige Daten, Rechte und Nachvollziehbarkeit, nicht möglichst viele Funktionen.

### Datenmodell (v1)

- **Organisation (Mandant):** der Verein selbst. Jede Tabelle trägt von Anfang an eine `organisation_id`. Die Oberfläche bleibt in v1 auf eine Organisation pro Installation beschränkt, Mehrmandantenbetrieb ist damit später möglich.
- **Kontakt:** Person oder Organisation (z.B. Firma, Stiftung als Spenderin). Name, Anrede, Adresse, E-Mail, Telefon, Sprache, Kommunikationswunsch (z.B. «keine Post»).
- **Haushalt:** fasst Personen für Post und Bescheinigung zusammen («Familie Müller-Brunner»).
- **Beziehung:** Kontakt zu Kontakt (z.B. Ansprechperson einer Firma).
- **Mitgliedschaft:** Kontakt, Typ (z.B. Einzel, Familie, Gönner), Beitrag, Beginn, Ende.
- **Spende:** Kontakt, Betrag (CHF), Datum, Zahlungsart, Zweck/Fonds, optionaler Vermerk, Herkunft (manuell, CSV oder Bankbuchung).
- **Bankverbindung:** IBAN zu einem Kontakt, entsteht beim ersten manuellen Zuordnen einer Zahlung und dient danach der automatischen Zuordnung.
- **Kontoimport und Buchung:** hochgeladene camt-Datei sowie jede Gutschrift daraus mit eindeutiger Bankreferenz, Betrag, Valuta, Auftraggeber (Name, Adresse, IBAN), Referenz, Mitteilung und Zuordnungsstatus (automatisch, vorgeschlagen, bestätigt, ignoriert).
- **Einzahlungsschein:** QR-Einzahlungsschein für einen Kontakt und Zweck, mit strukturierter Referenz.
- **Spendenbescheinigung:** Jahr, Empfänger (Kontakt oder Haushalt), Summe, PDF, Versandstatus. Nach der Ausgabe unveränderlich. Korrekturen erzeugen eine neue Version, die die alte ersetzt.
- **Selbstpflege-Anfrage:** Kontakt, Token, Ablaufdatum, eingereichte Änderungen, Status (offen, eingereicht, übernommen, abgelehnt).
- **Benutzer und Rollen:** Administration, Kasse (Spenden und Bescheinigungen), Lesen.
- **Audit-Log:** wer hat wann was an Personendaten geändert, inklusive Selbstpflege.

### Jahresablauf

1. **Selbstpflege-Runde starten:** Die Kassierin wählt die Empfänger (z.B. alle Spender des Jahres) und verschickt persönliche Links per Mail.
2. **Mitglied prüft Daten:** Öffentliche Seite, getrennt von der Verwaltungsoberfläche, ohne Login, nur über den Token. Zeigt die eigenen Daten und erlaubt Korrekturen.
3. **Änderungen sind Vorschläge:** Eingereichte Änderungen landen in einer Freigabeliste und überschreiben nichts direkt. Die Kassierin übernimmt sie gesammelt oder einzeln.
4. **Bescheinigungs-Lauf:** Für ein Jahr alle Summen berechnen, Vorschau mit Auffälligkeiten (fehlende Adresse, fehlende E-Mail, Haushalt unklar), dann PDFs erzeugen und per Mail verschicken. Wer keine E-Mail hat, landet in einem Sammel-PDF für den Postversand.

### Zahlungsimport mit automatischer Zuordnung (laufend übers Jahr)

Spenden und Beiträge kommen vom Postkonto ins CRM, ohne dass die Kassierin sie abtippt. Der Import bildet die Grundlage für den Bescheinigungs-Lauf.

1. **QR-Einzahlungsscheine erzeugen:** pro Kontakt und Zweck (Spende, Mitgliederbeitrag) als PDF, zum Beilegen oder Mailen. Die Referenz enthält Kontakt und Zweck (SCOR-Referenz nach ISO 11649 auf dem normalen Postkonto oder QR-Referenz mit QR-IBAN, siehe Open Questions).
2. **Kontoauszug hochladen:** camt.053 oder camt.054 (ISO 20022) aus PostFinance E-Finance. Dasselbe Format liefern Banken in DE und AT. Bereits importierte Buchungen werden anhand der Bankreferenz erkannt und übersprungen.
3. **Automatisch zuordnen, in dieser Reihenfolge:**
   - **Referenz:** Gutschriften mit eigener Referenz werden ohne Rückfrage dem Kontakt und Zweck zugeordnet.
   - **IBAN:** Ist die IBAN der Auftraggeberin bekannt, wird automatisch zugeordnet. Der Zweck ergibt sich aus dem Betrag (entspricht dem Mitgliederbeitrag) oder ist standardmässig Spende.
   - **Name und Adresse:** Das System schlägt passende Kontakte vor, ordnet aber nicht selbst zu.
4. **Prüfliste:** Alles ohne sichere Zuordnung landet in einer Liste mit Vorschlägen. Die Kassierin bestätigt, wählt einen anderen Kontakt, legt einen neuen Kontakt an oder markiert die Buchung als «keine Spende» (z.B. Rückerstattung). Beim Bestätigen merkt sich das System die IBAN.
5. **Sammelgutschriften** (z.B. TWINT, Spendenplattformen) werden erkannt, soweit möglich, und als Prüffall markiert, nicht aufgeteilt.

Abgleich und Prüfliste folgen demselben Prinzip wie die Selbstpflege: Das System schlägt vor, ein Mensch entscheidet, und jede Entscheidung steht im Audit-Log.

### Bewusst nicht in v1

Pipeline und Deals, Kampagnen, Newsletter, Ehrenamt-Einsätze, direkte Bankanbindung (EBICS), Aufteilen von Sammelgutschriften, SEPA, Bescheinigungen für DE/AT, Mehrmandanten-Oberfläche, Mitglieder-Login. Diese Liste schützt davor, ein zweites CiviCRM zu bauen.

## Open Questions

- **Tech-Stack.** Kandidaten: Laravel mit Filament (läuft auf normalem Webhosting, fertige Verwaltungsmasken) oder Django mit HTMX (starkes Admin und Lokalisierung, braucht aber VPS oder Docker). Entscheidend ist, wie hart die Leitplanke «normales Webhosting» gilt.
- Produktname.
- Lizenz: AGPL-3.0 oder eine freizügigere Lizenz (MIT)?
- Formale Anforderungen an Spendenbescheinigungen in der Schweiz: Es gibt keine einheitliche Vorlage, die kantonalen Steuerverwaltungen haben eigene Praxis. Mindestinhalte vor der PDF-Vorlage klären.
- Mailversand: über den SMTP-Zugang des Vereins (Standard auf Webhosting) oder optional über einen Dienst?
- Wie lange gilt ein Selbstpflege-Link, und was passiert mit Daten aus abgelaufenen Anfragen?
- Referenzart: SCOR-Referenz auf dem normalen Postkonto (keine zusätzliche Kontoeinrichtung) oder QR-Referenz mit QR-IBAN (bei PostFinance zu beantragen)? Beide unterstützen, oder nur SCOR für v1?
- Aufbau der Referenz: Wie werden Kontakt und Zweck kodiert, ohne Personendaten preiszugeben?
- Welche Felder liefert PostFinance in camt.053 bzw. camt.054 tatsächlich (Auftraggeber-Adresse, Mitteilung)? Mit einer echten, anonymisierten Beispieldatei prüfen.
- Release-Pakete müssen ohne Build-Schritt auf dem Server laufen (Abhängigkeiten und Assets fertig gebaut).

## Success Criteria

- Ein Testverein mit rund 200 Kontakten ist per CSV importiert, inklusive Haushalten.
- Eine Selbstpflege-Runde ist verschickt, Änderungen sind eingegangen und übernommen.
- Ein Jahreskontoauszug wird importiert: Zahlungen mit Referenz werden zu 100 % automatisch zugeordnet, ein zweiter Import derselben Datei erzeugt keine Duplikate.
- Im zweiten Jahr ordnet das System über gelernte IBANs den Grossteil der Zahlungen ohne Referenz automatisch zu.
- Der Bescheinigungs-Lauf für 200 Empfänger dauert für die Kassierin unter 15 Minuten Arbeitszeit.
- Die Installation läuft auf einem normalen Schweizer Webhosting, ohne Shell-Zugang.
- Verwaltungsmasken und Selbstpflege-Seite erfüllen WCAG 2.2 AA.
- Feature-Tests decken CSV-Import, Kontoimport, Zuordnung, Selbstpflege, Freigabe und Bescheinigungs-Lauf ab.

## Distribution Plan

- Quellcode öffentlich auf GitHub.
- Release als fertiges Paket mit allen Abhängigkeiten, damit auf dem Hosting kein Paketmanager und kein Build nötig ist. Installation per Web-Installer (Datenbank-Zugang, erster Admin, Cron-Hinweis).
- CI über GitHub Actions: Tests, danach Release-ZIP bei Tag.
- Später optional ein Docker-Image für Selbsthoster mit VPS.

## Next Steps

1. Tech-Stack entscheiden, dann Grundgerüst mit Testsetup und CI.
2. Datenmodell: Migrationen, Models, Testdaten, `organisation_id` überall.
3. Rollen, Rechte und Audit-Log.
4. Verwaltungsmasken für Kontakte, Haushalte, Mitgliedschaften, Spenden.
5. CSV-Import mit Zuordnung der Spalten und Dublettenprüfung.
6. QR-Einzahlungsscheine mit Referenz.
7. Kontoimport (camt.053/054), Zuordnung in drei Stufen, Prüfliste.
8. Selbstpflege: Runde verschicken, öffentliche Seite, Freigabeliste.
9. Bescheinigungs-Lauf: Vorschau, PDF, Mailversand, Sammel-PDF.
10. Testinstallation auf einem Schweizer Webhosting.
