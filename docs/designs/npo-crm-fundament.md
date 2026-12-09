# Design: Open-Source-CRM für NPO, Fundament mit Jahresablauf

## Problem Statement

Viele Vereine und Stiftungen im DACH-Raum verwalten Mitglieder und Spenden in Excel und Word oder in mehreren Programmen nebeneinander. In kleinen Organisationen liegt die Arbeit meist bei einer ehrenamtlichen Kassierin, in grösseren bei einer Geschäftsstelle. Drei Momente sind besonders mühsam:

1. **Der Januar:** Für jede Spenderin und jeden Spender eine Spendenbescheinigung über das Vorjahr erstellen und verschicken, heute per Serienbrief aus einer Excel-Liste.
2. **Die Beiträge:** Jedes Jahr allen Mitgliedern eine Rechnung schicken, Zahlungen abhaken, säumige Mitglieder mahnen.
3. **Veraltete Daten:** Adressen und E-Mails stimmen nicht mehr. Nachfragen, Rückläufer und Korrekturen landen bei der Kassierin.

Bestehende Lösungen sind entweder Open Source, aber ohne IT-Fachleute kaum zu betreiben, oder proprietär und nur als gemieteter Dienst erhältlich.

## What Makes This Cool

Die Arbeit verschiebt sich von der Kassierin zum System und zu den Mitgliedern selbst. Im Dezember bekommen alle einen persönlichen Link («Stimmt deine Adresse noch?»), ohne Login. Im Januar gehen die Spendenbescheinigungen per Knopfdruck als PDF per Mail raus, mit bereinigten Daten. Ein jährlicher Ablauf, der heute ein Wochenende kostet, wird zu einer Viertelstunde.

## Leitidee: Das Vereinsjahr als Ablauf

Andere Vereinssoftware bietet Module an. Dieses CRM führt durch das Vereinsjahr: Es zeigt, was als Nächstes ansteht, und bereitet es vor. Jeder Schritt nutzt die Daten des vorherigen.

```
 Dez            Jan                  Feb            Mär                Apr
 Selbstpflege → Spenden-       →     Beitragslauf → Jahresrechnung  →  Einladung zur MV mit
 Runde          bescheinigungen      + Mahnungen    (v2)               Jahresbericht, Rechnung
                                                    Budget (v3)        und Anmeldelink (v2)
```

Die Monate sind Vorschläge, jeder Verein legt seinen Kalender selbst fest. Neue Funktionen kommen bevorzugt dazu, wenn sie einen Platz in diesem Ablauf haben. Eine neue Kassierin soll ohne Einarbeitung sehen, was zu tun ist.

## Constraints

- **Selbst hostbar auf normalem Webhosting** (Shared Hosting mit MySQL/MariaDB, Cron und FTP). Harte Leitplanke: kein Redis, kein Docker, kein Shell-Zugang im Betrieb.
- **Geschützte Dateien:** Bescheinigungen, Kontoauszüge und Backups liegen in einem Ordner, der nicht über das Web erreichbar ist. Der Installer prüft das und bricht sonst ab.
- **Release ohne Build-Schritt:** Pakete enthalten alle Abhängigkeiten und fertig gebauten Assets.
- **Grenzen des Webhostings:** PHP-Laufzeit und Speicher pro Anfrage sind begrenzt, Hoster drosseln den Mailversand (oft 100 bis 500 Mails pro Stunde), Speicherplatz ist kontingentiert. Grosse Läufe (PDFs, Mails) laufen deshalb in Häppchen über Cron, nicht in einer einzigen Anfrage. PDFs entstehen ohne Headless-Browser.
- **Schweiz zuerst:** CHF, Schweizer Spendenbescheinigung, Sprache de-CH. Deutschland und Österreich später.
- **Datenschutz:** revDSG (CH) und DSGVO (DE/AT). Audit-Log für Änderungen an Personendaten, Auskunft (Export der Daten einer Person), Löschen bzw. Anonymisieren, Aufbewahrungsfristen für Buchhaltungsdaten.
- **Archivtauglich:** Alle PDFs (Bescheinigungen, Rechnungen, Briefe, Auskünfte) entstehen als PDF/A-3B mit eingebetteten Schriften, damit sie während der Aufbewahrungsfrist lesbar bleiben. Standardschrift ist Liberation Sans, die auch der Schweizer Standard für den QR-Zahlteil zulässt.
- **Barrierefreiheit:** WCAG 2.2 AA für Verwaltungsmasken und die öffentliche Selbstpflege-Seite.
- **Mobil nutzbar:** Die ganze Anwendung funktioniert auf dem Smartphone, ab 320 px Breite und ohne seitliches Scrollen der Seite (WCAG 1.4.10). Mobile first gestaltet: Listen werden auf schmalen Bildschirmen zu Karten, Navigation und Filter klappen ein, Bedienelemente sind mindestens 24 × 24 px gross. Gilt für Verwaltung und Selbstpflege gleichermassen, weil Vorstand und Kasse oft unterwegs arbeiten.
- **Open Source:** Lizenz AGPL-3.0. Wer das CRM verändert und als Dienst anbietet, muss den Quellcode offenlegen.

## Premises

1. Der Kern ist der Jahresablauf: Selbstpflege-Runde, Spendenbescheinigungen und Beitragslauf, gestützt auf den Zahlungsimport. Weitere Funktionen folgen nach der Roadmap, wenn dieser Ablauf funktioniert.
2. Zielgruppe sind Vereine und Stiftungen jeder Grösse: von der ehrenamtlichen Kassierin eines kleinen Vereins bis zur Geschäftsstelle einer Stiftung mit Personal. Der Einstieg muss ohne Fachwissen gelingen, deshalb beginnt v1 beim Jahresablauf. Die Tiefe für grössere Organisationen (FER 21, Controlling, Personal) wächst mit v2 und v3.
3. Schweiz zuerst.
4. Selbst hostbar auf normalem Webhosting ist eine harte Leitplanke.
5. Das Tool muss im Januar deutlich weniger Aufwand machen als der Serienbrief, sonst wechselt niemand.

## Approaches Considered

- **A: Jahresabschluss-App** (nur Person, Haushalt, Spende; schnell zeigbar). Nicht gewählt: Das Datenmodell soll von Anfang an tragen, statt später umgebaut zu werden.
- **B: CRM-Fundament zuerst** (gewählt, siehe unten).
- **C: Excel rein, Excel raus** (kein dauerhafter Datenbestand). Nicht gewählt: kein CRM, späterer Neubau nötig.

## Recommended Approach: B, CRM-Fundament mit Jahresablauf als erster Funktion

Das Datenmodell für die Kernobjekte wird vollständig und sauber angelegt, die Oberfläche bleibt aber auf den Jahresablauf begrenzt. Fundament heisst hier: tragfähige Daten, Rechte und Nachvollziehbarkeit, nicht möglichst viele Funktionen.

### Datenmodell (v1)

- **Organisation (Mandant):** der Verein selbst. Jede Tabelle trägt von Anfang an eine `organisation_id`. Die Oberfläche bleibt in v1 auf eine Organisation pro Installation beschränkt, Mehrmandantenbetrieb ist damit später möglich.
- **Kontakt:** Person oder Organisation (z.B. Firma, Stiftung als Spenderin). Name, Anrede, Anrede in Briefen (du oder Sie, sonst wie die Organisation), Adresse, E-Mail, Telefon, Sprache, Kommunikationswunsch (z.B. «keine Post»), Kennzeichen für ungültige E-Mail oder Adresse (z.B. nach Rückläufer). Doppelte Kontakte lassen sich zusammenführen, inklusive Spenden, Mitgliedschaften und IBAN.
- **Haushalt:** fasst Personen für Post und Bescheinigung zusammen («Familie Müller-Brunner»).
- **Beziehung:** Kontakt zu Kontakt (z.B. Ansprechperson einer Firma).
- **Mitgliedschaft:** Kontakt, Typ (z.B. Einzel, Familie, Gönner), Beitrag, Beginn, Ende. Pro Typ ist festgelegt, ob der Beitrag in die Spendenbescheinigung zählt.
- **Spende:** Kontakt, Betrag (CHF), Datum, Zahlungsart, Zweck/Fonds, optionaler Vermerk, Herkunft (manuell, CSV, Bankbuchung oder Zahlungsanbieter mit Transaktions-ID), Dankesbrief (vorgeschlagen, verschickt, nicht nötig).
- **Bankverbindung:** IBAN zu einem Kontakt, entsteht beim ersten manuellen Zuordnen einer Zahlung und dient danach der automatischen Zuordnung.
- **Kontoimport und Bankbuchung:** hochgeladene camt-Datei sowie jede Buchung daraus mit eindeutiger Bankreferenz, Gutschrift oder Belastung, Betrag, Valuta, Gegenpartei (Name, Adresse, IBAN), Referenz, Mitteilung und Zuordnungsstatus (automatisch, vorgeschlagen, bestätigt, ignoriert). Belastungen werden in v1 gespeichert, aber nicht verbucht. Ausnahme: Rückbuchungen und Rückerstattungen landen in der Prüfliste (siehe Zahlungsimport). Die Buchhaltung in v2 übernimmt alle Belastungen, ohne neu zu importieren.
- **Einzahlungsschein:** QR-Einzahlungsschein für einen Kontakt und Zweck, mit strukturierter Referenz.
- **Beitragsrechnung:** Mitgliedschaft, Jahr, Betrag, Einzahlungsschein, Zahlungsstatus (offen, teilweise bezahlt, bezahlt, erlassen), getrennt davon Mahnstufe mit Datum, zugeordnete Zahlungen. Entsteht im Beitragslauf oder einzeln, z.B. bei Eintritt während des Jahres.
- **Guthaben:** Vorauszahlung eines Kontakts, wird beim nächsten Beitragslauf verrechnet.
- **Organisationsdaten und Vorlagen:** Name, Adresse, Absender, Konto (IBAN oder QR-IBAN), Angaben zur Steuerbefreiung, Unterschrift, Texte für Bescheinigung, Beitragsrechnung, Mahnung, Dankesbrief und Selbstpflege-Mail, je auf Deutsch, Französisch und Italienisch in einer du- und einer Sie-Fassung (tu/vous, tu/Lei) samt Zusatz in der E-Mail. Briefe gehen in der Korrespondenzsprache des Kontakts raus, auch die festen Teile (Anrede, Zuwendungsliste, Hinweis der Bescheinigung, Zahlteil); andere Sprachen erhalten Deutsch. Die Selbstpflege-Seite für Mitglieder erscheint ebenfalls in deren Sprache und Anrede, samt Fehlermeldungen; ohne bekanntes Mitglied (Code-Eingabe, unbekannter Link) folgt sie der Sprache des Browsers. Die Organisation legt fest, welche Fassung gilt, einzelne Kontakte können abweichen. Dazu das Erscheinungsbild (siehe «Eigenes Erscheinungsbild»).
- **Spendenbescheinigung:** Jahr, Empfänger (Kontakt oder Haushalt), Summe, PDF, Versandstatus. Nach der Ausgabe unveränderlich. Korrekturen erzeugen eine neue Version, die die alte ersetzt.
- **Selbstpflege-Anfrage:** Kontakt, Token, Ablaufdatum, eingereichte Änderungen, Status (offen, eingereicht, übernommen, abgelehnt).
- **Versandauftrag:** jeder Lauf (Bescheinigungen, Beitragsrechnungen, Mahnungen, Selbstpflege, Dank) mit Empfängern, Kanal (Mail oder Post), Status pro Empfänger (wartend, verschickt, fehlgeschlagen) und Zeitpunkt. Dient als Warteschlange für den Versand über Cron und als Protokoll.
- **Jahreskalender:** pro Organisation die Schritte des Jahresablaufs mit Monat und Status pro Jahr.
- **Benutzer und Rollen:** Administration; Kasse (Zahlungen, Beiträge, Mahnungen, Spenden, Bescheinigungen); Lesen. Ein zeitlich begrenzter Zugang für die Revision folgt in v2.
- **Audit-Log:** wer hat wann was an Personendaten, Spenden, Beitragsrechnungen und Bescheinigungen geändert oder gelöscht, inklusive Selbstpflege, Zuordnungsentscheiden und Zusammenführungen.

Spenden, Beiträge und Bankbuchungen tragen von Anfang an Betrag, Datum, Zweck und Herkunft so, dass die Buchhaltung in v2 daraus Buchungssätze erzeugen kann, ohne bestehende Daten umzubauen.

### Jahresablauf

1. **Selbstpflege-Runde starten:** Die Kassierin wählt die Empfänger (z.B. alle Mitglieder und Spender) und verschickt persönliche Links per Mail. Kontakte ohne E-Mail erhalten einen Brief mit Link und QR-Code. Jede Person hat ihren eigenen Link, auch innerhalb eines Haushalts.
2. **Mitglied prüft Daten:** Öffentliche Seite, getrennt von der Verwaltungsoberfläche, ohne Login, nur über den Token (zufällig, nicht erratbar, mit Ablaufdatum, Anfragen begrenzt). Zeigt nur die Daten, die zur Prüfung nötig sind, und erlaubt Korrekturen.
3. **Änderungen sind Vorschläge:** Eingereichte Änderungen landen in einer Freigabeliste und überschreiben nichts direkt. Die Kassierin übernimmt sie gesammelt oder einzeln. Das schützt auch, wenn eine Mail weitergeleitet wurde.
4. **Bescheinigungs-Lauf:** Für ein Jahr alle Summen berechnen (Spenden und die Beiträge der Mitgliedschaftstypen, die als Spende zählen). Massgebend ist das Valutadatum. Die Vorschau zeigt Auffälligkeiten: fehlende Adresse, fehlende E-Mail, Haushalt unklar, offene Prüfliste und Kontoauszüge, die nicht bis 31.12. reichen. Danach PDFs erzeugen und per Mail verschicken. Wer keine E-Mail hat oder eine ungültige, landet in einem Sammel-PDF für den Postversand. Wird eine bereits bescheinigte Spende später zurückgebucht oder geändert, werden Kontakte mit bereits ausgestellten Bescheinigungen zusammengeführt oder ändert sich ein Haushalt, markiert das System die betroffenen Bescheinigungen. Die Kassierin stellt eine korrigierte Version aus, die alle betroffenen ersetzt.
5. **Beitragslauf:** Für ein Jahr allen Mitgliedern, die am Stichtag aktiv sind, die Beitragsrechnung mit QR-Einzahlungsschein schicken (Mail oder Sammel-PDF für die Post). Bezahlte Beiträge erkennt der Zahlungsimport. Offene Beiträge stehen in einer Liste, Mahnungen gehen in Stufen raus, ebenfalls mit Vorschau. Wer nach dem Lauf eintritt, erhält eine einzelne Beitragsrechnung.
6. **Dankesbrief:** Nach einer zugeordneten Spende schlägt das System einen Dank vor, per Mail oder Brief. Die Bescheinigung im Januar bleibt davon unberührt.

Der Jahresablauf erscheint auf der Startseite als Kalender mit dem nächsten fälligen Schritt.

### Eigenes Erscheinungsbild

Jede Organisation passt sämtliche Belege an ihr Corporate Design an: Spendenbescheinigungen, Beitragsrechnungen, Mahnungen, Dankesbriefe, Selbstpflege-Briefe und QR-Einzahlungsscheine in v1, später auch die Belege aus v2 und v3 (z.B. Einladungen, Jahresrechnung, Reportings).

- **Logo** als Bild- oder Vektordatei, Position und Grösse wählbar.
- **Schriften:** eigene Schriftdateien (TTF/OTF) hochladen, getrennt für Titel und Text. Die Organisation ist für die Lizenz zuständig, die das Einbetten in PDFs erlauben muss.
- **Farben** für Titel, Linien und Hervorhebungen.
- **Briefpapier:** Seitenränder, Fusszeile, Position des Adressfelds für Fensterkuverts (links oder rechts).
- **Texte:** alle Texte frei anpassbar, mit Platzhaltern (z.B. Name, Betrag, Jahr), pro Sprache.
- **Vorschau** mit Beispieldaten, bevor eine Vorlage gilt.

Grenzen: Der Zahlteil der QR-Rechnung ist durch den Schweizer Standard fest vorgegeben (Grösse, Schrift, Aufbau) und bleibt unverändert. Pflichtinhalte, etwa die Mindestangaben einer Spendenbescheinigung, lassen sich gestalten, aber nicht entfernen. Eine fertige Standardvorlage funktioniert ohne jede Anpassung.

### Umzug aus anderer Software

Der CSV-Import bringt vorbereitete Spaltenzuordnungen für Exporte aus Webling, ClubDesk und Excel-Vorlagen mit, inklusive Mitgliedschaften, Haushalten und Spenden der Vorjahre. Vor dem Übernehmen zeigt eine Vorschau Dubletten und fehlende Pflichtfelder.

### Zahlungsimport mit automatischer Zuordnung (laufend übers Jahr)

Spenden und Beiträge kommen vom Postkonto ins CRM, ohne dass die Kassierin sie abtippt. Der Import bildet die Grundlage für Beitragslauf und Bescheinigungs-Lauf.

1. **QR-Einzahlungsscheine erzeugen:** pro Kontakt und Zweck (Spende, Mitgliederbeitrag) als PDF, zum Beilegen oder Mailen. Die Referenz enthält Kontakt und Zweck (SCOR-Referenz nach ISO 11649 auf dem normalen Postkonto oder QR-Referenz mit QR-IBAN, siehe Open Questions).
2. **Kontoauszug hochladen:** camt.053 oder camt.054 (ISO 20022) aus PostFinance E-Finance. Dasselbe Format liefern Banken in DE und AT. Bereits importierte Buchungen werden anhand der Bankreferenz erkannt und übersprungen.
3. **Automatisch zuordnen, in dieser Reihenfolge:**
   - **Referenz:** Gutschriften mit eigener Referenz werden ohne Rückfrage dem Kontakt und Zweck zugeordnet. Eine Beitragsreferenz gilt der zugehörigen Beitragsrechnung.
   - **IBAN:** Ist die IBAN der Auftraggeberin bekannt, wird der Kontakt automatisch zugeordnet. Hat er eine offene Beitragsrechnung, wird die Zahlung dieser zugeordnet. Sonst landet sie mit Vorschlag «Spende» in der Prüfliste, damit Anlassgebühren, Rückerstattungen oder Käufe nicht auf der Bescheinigung landen. Vereine, die nur Spenden erhalten, können «automatisch als Spende» einschalten.
   - **Name und Adresse:** Das System schlägt passende Kontakte vor, ordnet aber nicht selbst zu.
4. **Beträge, die nicht genau passen:**
   - **Teilzahlung:** Die Beitragsrechnung bleibt «teilweise bezahlt» mit Restbetrag.
   - **Überzahlung** oder Beitrag und Spende in einer Überweisung: Der Teil über dem offenen Beitrag wird als Spende vorgeschlagen und landet in der Prüfliste.
   - **Vorauszahlung** für das Folgejahr: Die Kassierin markiert sie in der Prüfliste als Guthaben, der nächste Beitragslauf verrechnet sie.
   - **Rückbuchung** (z.B. Rückerstattung, Retoure): kommt als Belastung oder Retoure in die Prüfliste, die Kassierin ordnet sie der ursprünglichen Gutschrift zu und hebt diese damit auf. Betrifft sie einen Beitrag, geht die Beitragsrechnung zurück auf «offen» oder «teilweise bezahlt» und kann wieder gemahnt werden. Eine automatische Zuordnung von Rückbuchungen gibt es in v1 nicht.
5. **Prüfliste:** Alles ohne sichere Zuordnung landet in einer Liste mit Vorschlägen. Die Kassierin bestätigt, wählt einen anderen Kontakt, legt einen neuen Kontakt an, teilt in Beitrag und Spende auf oder markiert die Buchung als «keine Spende». Beim Bestätigen merkt sich das System die IBAN.
6. **Zahlungsanbieter** (z.B. RaiseNow, Payrexx, Stripe, PayPal, Datatrans; TWINT läuft meist über einen dieser Anbieter): Das CRM holt die einzelnen Online-Spenden samt Spenderdaten per API oder CSV-Export ab, per Cron statt Webhook, damit es auf Shared Hosting funktioniert. Jede Spende wird wie eine Bankbuchung zugeordnet (Kontakt über E-Mail, Name und Adresse, im Zweifel Prüfliste). Bereits importierte Transaktionen werden über ihre ID erkannt. Die Sammelgutschrift des Anbieters auf dem Konto wird den importierten Einzelspenden zugeordnet, Gebühren werden als Differenz ausgewiesen.
7. **Sammelgutschriften ohne Anbieterdaten** (z.B. ein Anbieter ohne Anbindung) werden erkannt, soweit möglich, und als Prüffall markiert.

Abgleich und Prüfliste folgen demselben Prinzip wie die Selbstpflege: Das System schlägt vor, ein Mensch entscheidet, und jede Entscheidung steht im Audit-Log.

### Datenschutz in v1

- **Auskunft:** alle Daten einer Person als Export (PDF und CSV).
- **Löschen:** Personendaten löschen oder anonymisieren. Buchhaltungsrelevante Beträge bleiben anonymisiert erhalten, solange die gesetzliche Aufbewahrungsfrist läuft. Danach (10 Jahre nach Ende des Jahres der letzten Buchung) werden anonymisierte Kontakte mit allen Buchungen und Protokolleinträgen endgültig gelöscht, jede Nacht automatisch; die Seite «Aufbewahrung» zeigt, wann. Einträge des Kontoauszugs bleiben ohne Personenbezug Teil des Auszugs.
- **Abgelaufene Selbstpflege-Anfragen:** nicht übernommene Änderungen werden nach einer festen Frist gelöscht.

### Betrieb

- **Installation:** Web-Installer (Datenbank-Zugang, erster Admin, Cron-Hinweis). Geschützt durch einen Code, den nur lesen kann, wer per FTP Zugriff auf den Server hat. Die `.env` entsteht erst am Schluss und wird nie überschrieben.
- **Updates:** neues Paket per FTP hochladen, danach laufen die Datenbank-Migrationen über die Weboberfläche in einzelnen Schritten, vorher automatisch ein Backup der Datenbank.
- **Backup:** Export der Datenbank (Tabellen als JSON-Zeilen) und der Dateien in ein Zip, in Häppchen und fortsetzbar, damit auch wachsende Dateibestände innerhalb der PHP-Limits gesichert werden. Auslösbar über die Weboberfläche, optional regelmässig per Cron, abgelegt ausserhalb des öffentlichen Webordners.
- **Versand:** Mails und PDFs laufen über die Warteschlange (Versandauftrag) in Häppchen per Cron, mit einstellbarem Limit pro Stunde. Der Fortschritt ist sichtbar, fehlgeschlagene Mails lassen sich erneut senden. Rückläufer, die erst später eintreffen, markiert die Kassierin am Kontakt als ungültig. Beim nächsten Lauf geht dieser Kontakt per Post.

### Bewusst nicht in v1

Siehe Roadmap. Diese Abgrenzung schützt davor, ein Werkzeug zu bauen, das nur noch IT-Fachleute betreiben können.

## Roadmap

Jede Version ist für sich nutzbar. Eine spätere Version baut auf den Daten der früheren auf und verändert sie nicht.

| Version | Ziel | Inhalt |
|---|---|---|
| **v1** Jahresablauf | Spendenbescheinigungen, Beiträge und Adresspflege laufen ohne Excel | Selbstpflege-Runde, Zahlungsimport mit QR-Einzahlungsscheinen, Import von Zahlungsanbietern (RaiseNow, TWINT über Anbieter u.a.), Spendenbescheinigungen, Beitragslauf mit Mahnungen, Dankesbrief, Umzug-Import, Kontakte zusammenführen, eigenes Erscheinungsbild für alle Belege, Jahreskalender, Datenschutz-Funktionen |
| **v2** Vereinsjahr komplett | Ein Verein führt sein ganzes Jahr im CRM | Sitzungen und Mitgliederversammlung (Einladung mit Traktanden und Anhängen, Anmeldung über Link, Präsenz und Stimmrecht, Protokoll mit Beschlüssen, Wahlen und Pendenzen), Buchhaltung mit Rechnungsbelegen und Spesenabrechnungen (Scannen, Kontieren), Kassenbuch für Bargeld mit Kassensturz, Jahresrechnung nach Swiss GAAP FER 21, Jahresbericht, Newsletter und Serienbriefe (Mail und Post), Spendenaufrufe, eigenes Spendenformular für die Vereinswebsite (Zahlung über die angebundenen Anbieter), Dokumentenablage, Ein- und Austritte, Funktionen und Gremien, Jubiläen, Zugang für die Revision, Jahresvergleich auf der Startseite, Nextcloud-Anbindung (optional) |
| **v3** Grössere NPO | Stiftungen und NPO mit Personal und Projekten | Budget und Controlling mit Projekten, Stiftungsfundraising (Anträge, Projektbeschriebe, Reporting an Geldgeberinnen), Personalverwaltung, Raum- und Ressourcenverwaltung, Honorare mit Schnittstelle zur Lohnsoftware, Anbindung an DocuSeal zum Signieren von PDFs |

**Später, noch ohne Version:** Deutschland und Österreich (EUR, SEPA, Zuwendungs- und Spendenbestätigung), Mehrmandanten-Oberfläche, Mitglieder-Login.

**Nicht geplant:** Pipeline und Deals, Ehrenamt-Einsätze, direkte Bankanbindung (EBICS), Aufteilen von Sammelgutschriften ohne Anbieterdaten, eigene Lohnbuchhaltung.

### Sitzungen und Mitgliederversammlung (v2)

Für Vorstandssitzungen, Kommissionen und die Mitgliederversammlung, mit demselben Ablauf: vorbereiten, einladen, durchführen, protokollieren.

- **Traktandenliste:** Traktanden werden vor der Sitzung erfasst und fliessen unverändert in Einladung und Protokoll. Vorlagen für wiederkehrende Sitzungen (z.B. die ordentliche Mitgliederversammlung mit Jahresbericht, Jahresrechnung, Revisionsbericht, Décharge, Budget, Wahlen).
- **Einladung:** Über den Versand aus v1, per E-Mail oder Post, mit Anhängen wie Jahresrechnung, Jahresbericht, Budget oder Anträgen. Bei der Post werden die Anhänge mitgedruckt. Die Einladefrist aus den Statuten wird geprüft. Mitglieder melden sich über einen persönlichen Link an oder ab, ohne Konto.
- **Präsenz und Stimmrecht:** Präsenzliste aus den Anmeldungen, an der Versammlung ergänzt. Stimmberechtigt sind Mitglieder mit aktiver Mitgliedschaft am Sitzungstag, ergänzt um Regeln aus den Statuten (z.B. nur Aktivmitglieder). Das System zeigt Anwesende, Entschuldigte, Stimmberechtigte und ob das Quorum erreicht ist.
- **Protokoll:** Pro Traktandum Diskussion, Beschluss und Abstimmungsresultat (Ja, Nein, Enthaltungen). Wahlen mit gewählter Person, Funktion und Amtsdauer; Gewählte erscheinen danach unter «Funktionen und Gremien». Das Protokoll wird als PDF im Erscheinungsbild des Vereins erstellt, freigegeben und in der Dokumentenablage abgelegt.
- **Beschlüsse und Pendenzen:** Alle Beschlüsse sind über Sitzungen hinweg durchsuchbar. Pendenzen aus dem Protokoll haben eine verantwortliche Person und einen Termin und erscheinen bis zur Erledigung in der nächsten Sitzung.

### Buchhaltung (v2)

Doppelte Buchhaltung als einziges Buchungsmodell, mit einer einfachen Ansicht für Organisationen ohne Buchhaltungskenntnisse (Einnahmen, Ausgaben, Vermögen). Wer nur die einfache Ansicht nutzt, merkt von Soll und Haben nichts. So gibt es später keine Umstellung von einfacher auf doppelte Buchhaltung. Bankbuchungen (Gutschriften und Belastungen), Spenden und Beiträge aus v1 werden zu Buchungssätzen. Die Revision erhält einen zeitlich begrenzten Lesezugang auf Buchungen und Belege.

**Entscheide (2026-12-08):**

- **Konten:** Ein Standard-Kontenplan für Vereine und Stiftungen nach dem Schweizer KMU-Kontenrahmen, mit Konten für Mitgliederbeiträge, Spenden, Zahlungsanbieter, ungeklärte Zahlungen und zweckgebundene Fonds. Die Organisation kann Konten ergänzen, umbenennen und deaktivieren; bebuchte Konten werden nicht gelöscht.
- **Geschäftsjahr:** pro Organisation einstellbar (Beginnmonat), Standard ist das Kalenderjahr. Spendenbescheinigungen bleiben im Kalenderjahr.
- **Zeitpunkt der Beitragsbuchung:** beim Zahlungseingang. Wer offene Beiträge periodengerecht ausweisen will (z.B. für FER 21), schaltet «Offene Beiträge als Debitoren führen» ein; dann bucht schon die Rechnungsstellung.
- **Automatik:** Bestätigte Spenden, bezahlte Beiträge, Guthaben, Online-Spenden samt Gebühren und Rückbuchungen erzeugen ihre Buchungen selbst, jede genau einmal. Bankbuchungen ohne Zuordnung stehen auf einem Konto für ungeklärte Zahlungen, bis sie geklärt sind.
- **Unveränderlich:** Gebuchtes wird nicht bearbeitet, sondern storniert und neu gebucht. Ein abgeschlossenes Geschäftsjahr nimmt keine Buchungen mehr an; der Abschluss trägt die Salden ins neue Jahr vor.
- **Mehrwertsteuer:** nicht in der ersten Etappe. Buchungen lassen Platz für einen MWST-Code; Sätze und Abrechnung folgen, wenn eine Organisation sie braucht.

- **Automatische Buchungen:** Jede Zahlung im CRM hat höchstens eine gültige Buchung. Ändert sie sich, bucht die App ein Storno und neu; unveränderte bleiben stehen, deshalb lässt sich das Nachführen beliebig oft wiederholen (Knopf und jede Nacht). Eine Gutschrift im Kontoauszug bucht Bank gegen das, was sie bezahlt (Spenden, Beiträge, Guthaben, Auszahlung eines Zahlungsanbieters); der Rest und Belastungen stehen auf «Ungeklärte Zahlungen», bis sie zugeordnet sind. Von Hand erfasste Spenden ohne Bargeld buchen dasselbe Konto als Gegenstück, sodass die passende Gutschrift es ausgleicht. Online-Spenden buchen den Zahlungsanbieter und die Gebühr, die Auszahlung gleicht den Anbieter aus. Abgeschlossene Jahre und Daten vor dem ersten Jahr bleiben unberührt. Buchungstexte enthalten keine Namen; die Person steht beim Ursprung, auf den jede Buchung verweist. Ein Zweck, der wie eine Kostenstelle heisst, bucht auf diese.
- **Jahresrechnung und Abschluss:** Bilanz und Erfolgsrechnung zeigen alle Beträge positiv und das Vorjahr daneben; das Jahresergebnis steht in der Bilanz auf der Kapitalseite, damit sie aufgeht. Zweckgebundene Fonds (Kostenstellen der Art Fonds) zeigen Anfang, Zugang, Verwendung und Ende. Export als PDF/A sowie Journal und Saldenliste als CSV. Mit Debitoren bucht die Beitragsrechnung «Offene Mitgliederbeiträge» an Mitgliederbeiträge, Zahlungen gleichen die Debitoren aus, ein Erlass lässt nur das Bezahlte als Ertrag stehen; Umschalten führt die offenen Jahre nach. Der Abschluss geht Jahr für Jahr, erst nach Ende des Jahres, sperrt es für Buchungen und eröffnet das Folgejahr mit den Beständen der Aktiven und Passiven, das Ergebnis geht ins Organisationskapital. Solange das Folgejahr offen ist, lässt er sich aufheben.
- **Kostenstellen:** Projekte, Bereiche, Anlässe und zweckgebundene Fonds, jeweils mit optionaler Laufzeit. Sie hängen an der Einnahmen- oder Ausgabenzeile einer Buchung, nie an Bank oder Kasse. Freiwillig, ausser ein Konto verlangt sie (pro Konto einstellbar). Pro Kostenstelle und Jahr zeigt die App Einnahmen, Ausgaben und Ergebnis. Fonds sind die Grundlage der Fondsrechnung nach FER 21.

- **Revisionszugang:** Die Administration erstellt für die Revisionsstelle einen Zugang mit Enddatum (höchstens ein Jahr) und gibt einen persönlichen Link weiter; damit setzt die Revisorin einmalig ihr Passwort. Der Zugang zeigt nur die Buchhaltung (Journal, Konten, Kostenstellen, Jahresrechnung, Exporte), ändern lässt sich nichts; Kontakte, Spenden und Einstellungen bleiben verborgen. Am Tag nach dem Enddatum oder beim vorzeitigen Beenden ist er sofort zu. Erstellen und Beenden stehen im Protokoll.

**Etappen:** B1 Kontenplan und Geschäftsjahr mit Eröffnungssalden; B2 Buchungen von Hand (einfache Ansicht: Einnahme, Ausgabe, Umbuchung; doppelte Ansicht mit Soll und Haben), Journal und Kontoblatt, Storno; B2b Kostenstellen; B3 automatische Buchungen aus Spenden, Beiträgen, Online-Spenden und Kontoimport, auch rückwirkend für bestehende Daten; B4 Berichte (Bilanz, Erfolgsrechnung, einfache Jahresrechnung, Export), Debitoren und Jahresabschluss; B5 Revisionszugang. Danach Belege und Spesen, Kassenbuch und FER 21.

### Rechnungsbelege und Spesen (v2)

- **Rechnungsbelege:** Eingehende Rechnungen werden als Foto oder PDF hochgeladen. Bei Schweizer QR-Rechnungen liest das System den QR-Code aus (Rechnungssteller, IBAN, Betrag, Referenz) und füllt den Beleg vor. Die Rechnung ist danach offen, bis der Zahlungsimport die passende Belastung findet.
- **Spesenabrechnungen:** Spesen von Ehrenamtlichen und Angestellten mit Belegen (Foto oder PDF), Freigabe durch eine berechtigte Person, danach Auszahlung und Verbuchung.
- **Kontieren:** Das System schlägt Konto und gegebenenfalls Fonds oder Kostenstelle vor, gelernt aus früheren Belegen desselben Rechnungsstellers. Ein Mensch bestätigt, wie bei der Zahlungszuordnung.
- **Texterkennung (optional):** Belege ohne QR-Code, zum Beispiel Kassenzettel, lassen sich über einen externen Texterkennungsdienst auslesen. Auf normalem Webhosting ist Texterkennung lokal meist nicht möglich. Der Dienst ist standardmässig aus, muss vom Verein bewusst eingeschaltet werden und erhält nur das Belegbild. Ohne Dienst werden solche Belege von Hand erfasst.
- **Aufbewahrung:** Belege werden mit der Buchung verknüpft und gemäss Aufbewahrungsfrist unveränderlich abgelegt.
- **Entscheide (2026-12-09):** Ehrenamtliche reichen Spesen über einen persönlichen Link ohne Login ein, mit Fotos vom Handy und IBAN für die Auszahlung. Eine berechtigte Person gibt Rechnungen und Spesen frei; mit dem Schalter «zwei Personen» (bei ZEWO-zertifiziert automatisch) braucht es eine zweite, und wer erfasst hat, gibt nicht allein frei. Rechnungsbelege sind zugleich die Kreditoren: offene Posten mit Fälligkeit, freigegebene Posten und Spesen gehen als Zahlungsdatei (pain.001) ins E-Banking, der Kontoimport (camt) erkennt die Belastung und schliesst den Posten. Den QR-Code liest der Browser beim Hochladen aus Foto oder PDF, damit es auf jedem Hosting läuft und keine Daten an Dritte gehen.
- **Etappen:** C1 Belegablage; C2 Rechnungen mit QR-Lesen und Kontierungsvorschlag; C3 Freigabe; C4 Zahlungsdatei und Abgleich; C5 Spesen über persönlichen Link.

### Kassenbuch für Bargeld (v2)

Viele Vereine führen eine Handkasse, etwa für Anlässe, Kollekten oder den Getränkeverkauf. Das Kassenbuch macht sie nachvollziehbar und für die Revision prüfbar.

- **Mehrere Kassen:** zum Beispiel Handkasse und Anlasskasse, jede mit verantwortlicher Person. In der Buchhaltung ist jede Kasse ein eigenes Konto.
- **Ein- und Ausgaben:** mit Datum, Betrag, Zweck und Beleg (Foto oder PDF), kontiert wie Rechnungsbelege. Barspenden und bar bezahlte Beiträge aus v1 erscheinen automatisch als Einnahme der gewählten Kasse.
- **Bestand und Geldtransfer:** laufender Bestand, Einzahlung auf die Bank und Bezug ab Bank als Umbuchung, damit die Kasse und das Bankkonto übereinstimmen.
- **Kassensturz:** Zählliste nach Noten und Münzen, Vergleich mit dem Sollbestand, eine Differenz wird mit Begründung verbucht.
- **Abschluss:** pro Monat oder Jahr. Abgeschlossene Perioden lassen sich nicht mehr ändern, Korrekturen laufen über eine neue Buchung.

### Nextcloud-Anbindung (v2, optional)

Viele Vereine betreiben bereits eine Nextcloud. Wer eine hat, verbindet sie mit dem CRM. Alle Teile sind einzeln einschaltbar, ohne Nextcloud funktioniert das CRM unverändert.

- **Dokumente und Belege:** Bescheinigungen, Rechnungen, Belege und die Dokumentenablage werden zusätzlich oder ausschliesslich in einem Nextcloud-Ordner des Vereins abgelegt (WebDAV). Das entlastet auch den Speicherplatz auf dem Webhosting.
- **Anmeldung:** Benutzerinnen melden sich mit ihrem Nextcloud-Konto an (OpenID Connect). Rollen und Rechte bleiben im CRM.
- **Kalender:** Jahreskalender, Mitgliederversammlung und später Raumreservationen erscheinen als Nextcloud-Kalender (CalDAV).
- **Kontakte:** ausgewählte Kontakte (z.B. Vorstand, Gremien) als Adressbuch (CardDAV). Welche Kontakte und Felder synchronisiert werden, legt der Verein fest. Standardmässig wird nichts übertragen, weil Personendaten damit das CRM verlassen.
- **Belege einreichen:** Ehrenamtliche legen Spesenbelege in einen freigegebenen Nextcloud-Ordner. Das CRM holt sie per Cron ab und legt sie als Spesenabrechnung zur Prüfung vor.

### Jahresrechnung nach Swiss GAAP FER 21 (v2)

Bilanz, Betriebsrechnung, Geldflussrechnung, Rechnung über die Veränderung des Kapitals (inklusive Fonds), Anhang und Leistungsbericht. Gedacht für Organisationen, die nach FER 21 abschliessen müssen oder wollen. Organisationen ohne FER-Pflicht nutzen die einfache Jahresrechnung. Die genauen Anforderungen vor der Umsetzung mit einer Fachperson klären.

### ZEWO-Anforderungen (v2)

Organisationen mit ZEWO-Gütesiegel müssen die 21 ZEWO-Standards erfüllen. Die meisten betreffen die Organisation selbst (Gemeinnützigkeit, Integrität, Trennung von Vorstand und Geschäftsleitung, Revision, Anlagen, Netzwerke, Sammlungskalender). Folgende lassen sich im CRM unterstützen:

- **Kosten nach Funktion (Standards 13 und 9):** Jedes Aufwandskonto und jede Kostenstelle erhält eine Funktion: Projekt- und Dienstleistungsaufwand, Mittelbeschaffung oder Administration. Gemischte Kosten (z.B. Personal, Miete) werden mit Umlageschlüsseln verteilt. Daraus entstehen die Betriebsrechnung nach FER 21 und die Kosten nach der Zewo-Methode. Die Übersicht zeigt die Effizienz-Kennzahlen (Anteil Projektaufwand, Anteil Mittelbeschaffung) gegen die ZEWO-Grenzwerte.
- **Reserven (Standard 11):** Kennzahl, wie viele Monate Aufwand das Organisationskapital und das Organisations- plus Fondskapital decken.
- **Zweckgebundene Spenden (Standard 18):** Eine Spende ist ausdrücklich frei oder zweckgebunden, mit dem Fonds, auf den sie geht. Nur zweckgebundene fliessen in die Fondsrechnung; die Verwendung ist pro Fonds nachvollziehbar.
- **Datenschutz der Spenderinnen und Spender (Standard 19):** Wünsche nach weniger Kontakt (keine Spendenaufrufe, nur einmal im Jahr, nur per Mail) werden pro Kontakt erfasst und von Versand und Spendenaufrufen berücksichtigt. Adressen werden nie an Dritte weitergegeben; der Export von Kontaktdaten wird protokolliert.
- **Fundraising-Partner (Standard 20):** Spenderdaten von Zahlungsanbietern und Partnern landen beim Import in der eigenen Datenbank (in v1 umgesetzt).
- **Jahresbericht und Veröffentlichung (Standards 12 und 10):** Fester Schritt im Jahreskalender: Jahresbericht und geprüfte Jahresrechnung spätestens sechs Monate nach Abschluss veröffentlichen. Der Jahresbericht enthält Zweck, Organe, Leistungen und Wirkungsbericht.
- **Anhang nach FER 21 (Standards 5 und 8):** Vergütungen an Vorstand und Geschäftsleitung sowie Geschäfte mit nahestehenden Personen werden erfasst und im Anhang ausgewiesen.
- **Organe (Standards 3 und 4):** In den Gremien warnt die App, wenn der Vorstand weniger als fünf Mitglieder hat, nahestehende Personen gemeinsam darin sitzen oder eine Amtsdauer vier Jahre übersteigt. Sitzungen mit Protokoll belegen ein funktionierendes oberstes Organ.
- **Interne Kontrolle (Standard 7):** Zahlungen aus Belegen und Spesen brauchen die Freigabe von zwei Personen (Kollektivunterschrift).

Die Funktionen sind für alle Organisationen nutzbar; die ZEWO-Kennzahlen und Warnungen erscheinen nur, wenn die Organisation «ZEWO-zertifiziert» eingeschaltet hat. Vor der Umsetzung mit der aktuellen Fassung der Standards und einer Fachperson abgleichen.

### Stiftungsfundraising (v3)

Anträge an Stiftungen und andere Geldgeberinnen mit Projektbeschrieb, Budget, Fristen und Status (geplant, eingereicht, bewilligt, abgelehnt). Bewilligte Beiträge sind an ein Projekt gebunden. Das Reporting an die Geldgeberin entsteht aus Projektbudget, gebuchten Kosten und Bericht. Antrags- und Reportingfristen erscheinen im Jahreskalender.

### Personalverwaltung (v3)

Schlank: Stammdaten, Verträge, Pensum, Ferien. Personaldaten sind besonders schützenswert und nur für eine eigene Rolle sichtbar. Löhne werden nicht im CRM berechnet.

### Honorare und Lohn (v3)

Honorare (z.B. für Trainerinnen oder Referenten) werden im CRM erfasst, freigegeben und verbucht. Spesen kommen bereits mit v2. Schweizer Löhne mit Sozialversicherungen, BVG, Quellensteuer, Lohnausweis und Swissdec-Meldung bleiben in einer spezialisierten Lohnsoftware. Das CRM übergibt die Stammdaten per Export und übernimmt die Lohnbuchungen in die Buchhaltung.

### Raum- und Ressourcenverwaltung (v3)

Reservationen für Räume und Material (z.B. Vereinslokal, Turnhalle, Zelte) mit Kalender und Konfliktprüfung.

### DocuSeal (v3)

Optionale Anbindung an eine bestehende DocuSeal-Installation oder den DocuSeal-Dienst, zum Beispiel für Protokolle, Verträge und Anträge. Nicht eingebaut, weil DocuSeal einen eigenen Server braucht und das CRM auf normalem Webhosting laufen soll.

## Open Questions

- **Tech-Stack.** Stand und Begründung in `docs/decisions/stack-vergleich.md`: entschieden ist Laravel mit Inertia, React, shadcn/ui, Radix UI und Tailwind, bestätigt durch die Probeinstallation ohne Shell.
- Haushalts-Bescheinigungen: Welche Spenden fasst eine Bescheinigung pro Haushalt zusammen, und was gilt bei Änderungen im Haushalt während des Jahres?
- Beitrag bei Eintritt während des Jahres: voller Betrag oder anteilig?
- Produktname.
- Eigenes Erscheinungsbild: Welche PDF-Bibliothek bettet eigene Schriften zuverlässig ein und läuft auf Shared Hosting? Reicht ein Formular mit Einstellungen, oder braucht es einen visuellen Vorlagen-Editor?
- Formale Anforderungen an Spendenbescheinigungen in der Schweiz: Es gibt keine einheitliche Vorlage, die kantonalen Steuerverwaltungen haben eigene Praxis. Mindestinhalte vor der PDF-Vorlage klären, ebenso welche Mitgliedschaftstypen (z.B. Gönner) als Spende bescheinigt werden dürfen.
- Mailversand: über den SMTP-Zugang des Vereins (Standard auf Webhosting) oder optional über einen Dienst?
- Wie lange gilt ein Selbstpflege-Link, und nach welcher Frist werden nicht übernommene Änderungen gelöscht?
- Referenzart: SCOR-Referenz auf dem normalen Postkonto (keine zusätzliche Kontoeinrichtung) oder QR-Referenz mit QR-IBAN (bei PostFinance zu beantragen)? Beide unterstützen, oder nur SCOR für v1?
- Aufbau der Referenz: Wie werden Kontakt und Zweck kodiert, ohne Personendaten preiszugeben?
- Welche Felder liefert PostFinance in camt.053 bzw. camt.054 tatsächlich (Auftraggeber-Adresse, Mitteilung)? Mit einer echten, anonymisierten Beispieldatei prüfen.
- Beitragslauf: Wie viele Mahnstufen? Der Status «erlassen» ist vorgesehen; wer einen Beitrag erlassen darf, ist offen.
- Welche Exportformate liefern Webling und ClubDesk tatsächlich? Mit echten, anonymisierten Exporten prüfen.
- Aufbewahrungsfristen und Umfang der Anonymisierung beim Löschen von Personen, inklusive bereits erzeugter PDFs (Bescheinigungen, Rechnungen), die Namen enthalten.
- Swiss GAAP FER 21: Mindestumfang für v2 mit einer Fachperson (Treuhand, Revision) klären.
- Welche Lohnsoftware wird für die Schnittstelle unterstützt, und in welchem Format?
- Zahlungsanbieter: Welche zuerst (Vorschlag: RaiseNow und Payrexx wegen TWINT und Verbreitung in der Schweiz)? Wie werden API-Schlüssel sicher gespeichert? Liefern alle Anbieter genug Spenderdaten (Adresse) für eine Bescheinigung?
- Nextcloud (v2): Synchronisation in beide Richtungen oder nur vom CRM zur Nextcloud (Kalender, Kontakte)? Welche Nextcloud-Versionen werden unterstützt? Wie werden Zugangsdaten sicher gespeichert (App-Passwort)?
- Belege und Spesen (v2): Welcher Texterkennungsdienst kommt in Frage (Datenstandort, Kosten, Vertrag zur Auftragsbearbeitung)? Wie reichen Ehrenamtliche Spesen ein, zum Beispiel über einen persönlichen Link ohne Login oder per Mail? Sollen offene Rechnungen als Zahlungsdatei (pain.001) für das E-Banking exportiert werden?

## Success Criteria

- Ein Testverein mit rund 200 Kontakten ist per CSV importiert, inklusive Haushalten.
- Ein Export aus Webling oder ClubDesk lässt sich ohne Nacharbeit (z.B. in Excel) ins CRM importieren, inklusive Spenden der Vorjahre.
- Eine Selbstpflege-Runde ist verschickt, per Mail und per Brief, Änderungen sind eingegangen und übernommen.
- Ein Jahreskontoauszug wird importiert: Zahlungen mit Referenz werden zu 100 % automatisch zugeordnet, ein zweiter Import derselben Datei erzeugt keine Duplikate.
- Online-Spenden eines Zahlungsanbieters erscheinen mit Spenderdaten im CRM und auf der Bescheinigung. Die Sammelgutschrift auf dem Konto ist den Einzelspenden zugeordnet, die Gebühren sind ausgewiesen.
- Über gelernte IBANs wird im zweiten Jahr bei mindestens 80 % der Zahlungen ohne Referenz der Kontakt automatisch erkannt (Zielwert, gemessen an echten, anonymisierten Kontoauszügen über zwei Jahre).
- Teilzahlung, Überzahlung, Vorauszahlung und Rückbuchung werden wie beschrieben behandelt. Eine Rückbuchung nach ausgestellter Bescheinigung führt zu einer korrigierten Version.
- Zwei doppelte Kontakte lassen sich zusammenführen, die Bescheinigung zeigt danach die richtige Summe.
- Der Bescheinigungs-Lauf für 200 Empfänger dauert für die Kassierin unter 15 Minuten Arbeitszeit.
- Der Beitragslauf für 200 Mitglieder kostet die Kassierin unter 15 Minuten Arbeitszeit (der Versand selbst läuft danach im Hintergrund), bezahlte Beiträge werden über die Referenz zu 100 % automatisch als bezahlt markiert.
- Nach einer zugeordneten Spende liegt ein Dankesbrief zum Versand bereit.
- Die Startseite zeigt den nächsten fälligen Schritt des Jahresablaufs.
- Eine Organisation hinterlegt Logo, eigene Schriften, Farben und Texte. Alle v1-Belege erscheinen danach in ihrem Erscheinungsbild, der QR-Zahlteil bleibt normkonform.
- Auskunft und Löschen einer Person funktionieren, ohne die Buchhaltung zu verfälschen.
- Installation, Update mit Migration und Backup laufen auf einem normalen Schweizer Webhosting ohne Shell-Zugang. Ein Versand an 200 Empfänger läuft innerhalb der Hoster-Limits durch.
- Verwaltungsmasken und Selbstpflege-Seite erfüllen WCAG 2.2 AA.
- Alle v1-Abläufe (Kontakt suchen und bearbeiten, Prüfliste, Freigaben, Bescheinigungs-Lauf starten) lassen sich auf einem Smartphone mit 390 px Breite vollständig erledigen.
- Feature-Tests decken CSV-Import, Kontoimport, Zuordnung inklusive Sonderfälle, Beitragslauf, Mahnungen, Selbstpflege, Freigabe, Bescheinigungs-Lauf, Dankesbrief, Jahreskalender, Versand-Warteschlange und Datenschutz-Funktionen ab.

## Distribution Plan

- Quellcode öffentlich auf GitHub.
- Release als fertiges Paket mit allen Abhängigkeiten, damit auf dem Hosting kein Paketmanager und kein Build nötig ist.
- CI über GitHub Actions: Tests, danach Release-ZIP bei Tag.
- Später optional ein Docker-Image für Selbsthoster mit VPS.

## Next Steps

1. Tech-Stack entscheiden (inklusive Barrierefreiheits-Test), dann Grundgerüst mit Testsetup und CI.
2. Web-Installer mit Prüfung des geschützten Speicherordners, Updates mit Migrationen über die Weboberfläche, Backup.
3. Datenmodell: Migrationen, Models, Testdaten, `organisation_id` überall.
4. Rollen, Rechte und Audit-Log.
5. Verwaltungsmasken für Kontakte, Haushalte, Mitgliedschaften, Spenden; Kontakte zusammenführen; Organisationsdaten, Vorlagen und eigenes Erscheinungsbild mit Vorschau.
6. CSV-Import mit Zuordnung der Spalten und Dublettenprüfung, Vorlagen für Webling, ClubDesk und Excel.
7. Versand-Warteschlange über Cron (Mail und Sammel-PDF).
8. QR-Einzahlungsscheine mit Referenz.
9. Kontoimport (camt.053/054), Zuordnung in drei Stufen, Sonderfälle, Prüfliste; Import von Zahlungsanbietern mit Zuordnung der Sammelgutschriften.
10. Beitragslauf mit Mahnungen.
11. Selbstpflege: Runde verschicken (Mail und Brief), öffentliche Seite, Freigabeliste.
12. Bescheinigungs-Lauf: Vorschau, PDF, Mailversand, Sammel-PDF; Dankesbrief.
13. Jahreskalender auf der Startseite.
14. Datenschutz: Auskunft, Löschen und Anonymisieren.
15. Testinstallation auf einem Schweizer Webhosting.
