# Stack-Vergleich

Stand: 2026-12-08. Entschieden: Laravel mit Inertia, React, shadcn/ui, Radix UI und Tailwind. Filament und Carbon verworfen.

## Ausgangslage

Die harte Leitplanke aus dem Design: npo-crm muss auf normalem Webhosting laufen. Das heisst PHP mit MySQL oder MariaDB, Dateien per FTP oder SFTP hochladen, ein Cron-Job, kein Shell-Zugang, kein Docker, kein Redis und keine dauerhaft laufenden Prozesse.

Daraus folgen die Kriterien:

1. **Betrieb ohne Shell:** Installation, Updates und Datenbank-Migrationen müssen aus dem Browser heraus laufen.
2. **Hintergrundarbeit mit einem Cron:** Mailversand, Zahlungsanbieter-Import und PDF-Erzeugung laufen über eine Warteschlange in der Datenbank, die ein Cron-Aufruf abarbeitet.
3. **Barrierefreiheit:** Die Oberfläche muss WCAG 2.2 AA erreichen.
4. **Bibliotheken für die Schweizer Fachlogik:** QR-Rechnung, camt.053/054 und PDF mit eigenen Schriften, mit Lizenzen, die zu AGPL-3.0 passen.
5. **Einstieg für Mitwirkende:** verbreitet, gut dokumentiert, langfristig gepflegt.

## Varianten

| | Laravel + Filament | Laravel + eigene Oberfläche (Blade/Livewire) | Laravel + Inertia | Symfony + EasyAdmin | Django + HTMX |
|---|---|---|---|---|---|
| Läuft auf Shared Hosting | ja | ja | ja, Frontend wird vorab gebaut | ja | nein, bei Schweizer Hostern meist nur auf VPS |
| Befehle aus dem Browser | `Artisan::call` aus einer Route | wie links | wie links | in der eigenen Doku nicht empfohlen | nicht anwendbar |
| Warteschlange mit einem Cron | Datenbank-Queue plus `schedule:run` | wie links | wie links | Scheduler braucht einen dauerhaften Worker | nicht anwendbar |
| Barrierefreiheit | keine Garantie, aktive Korrekturen | volle Kontrolle, mehr Aufwand | volle Kontrolle, mehr Aufwand | keine Garantie | volle Kontrolle |
| Aufwand für Verwaltungsmasken | tief | hoch | hoch | tief | mittel |

## Bibliotheken

- **QR-Rechnung:** sprain/php-swiss-qr-bill (MIT)
- **camt.053/054:** genkgo/camt (MIT), wird nur noch zurückhaltend gepflegt
- **PDF:** dompdf (LGPL) bettet TTF-Schriften ein und passt zur AGPL. mPDF steht unter GPL-2.0-only und ist mit AGPL-3.0 nicht vereinbar. TCPDF wird zugunsten von tc-lib-pdf nicht mehr weiterentwickelt.

Für Django wäre WeasyPrint die naheliegende PDF-Bibliothek. Sie braucht Systembibliotheken (Pango), die auf Shared Hosting fehlen.

## Schweizer Hosting

- **cyon:** kein Python. Mail-Limit 100 pro Stunde.
- **Infomaniak:** Python nur auf VPS. Cron auf Shared Hosting nur als URL-Aufruf, mindestens alle 15 Minuten. Über `mail()` höchstens 50 Mails pro Tag, mehr nur über SMTP.
- **METANET:** Python nur auf VPS.
- **Hostpoint:** Python erst ab dem Flex Server, auf FreeBSD.

Folgen für das Design: Der Versand muss über SMTP laufen und in kleinen Paketen pro Cron-Aufruf. Der Cron muss auch als URL-Aufruf funktionieren, nicht nur als Kommandozeile.

## Oberfläche: Tailwind, Filament, shadcn/ui, Radix UI

- **Tailwind CSS** passt zu jeder PHP-Variante. Filament baut selbst darauf auf, eigene Farben, Schriften und Abstände lassen sich als Design-Tokens hinterlegen.
- **shadcn/ui und Radix UI** sind React-Bibliotheken. Mit Filament (Livewire und Alpine) lassen sie sich nicht sinnvoll kombinieren, nur mit Laravel und Inertia. Radix löst Tastaturbedienung, Fokus und ARIA sorgfältig, genau dort liegt das Risiko bei Filament.
- **Shared Hosting:** Eine React-Oberfläche wird vor dem Release gebaut und als fertige Dateien ausgeliefert, auf dem Server braucht es kein Node.
- **Preis:** Mit Inertia und shadcn muss jede Liste, jeder Filter und jedes Formular selbst gebaut werden. Filament liefert sie fertig.

**Entscheid (2026-12-07):** Die Oberfläche wird mit Laravel, Inertia und React gebaut. Filament ist verworfen: Ein Prototyp mit derselben Kontaktliste in beiden Varianten hat gezeigt, dass Bedienung und Aufbau der Filament-Masken nicht zum angestrebten Produkt passen. Der höhere Aufwand für eigene Masken ist bewusst in Kauf genommen. Er wird mit wiederverwendbaren Bausteinen (Liste mit Suche, Filter, Sortierung und Seitenwechsel; Formular mit Fehlerübersicht; Bestätigungsdialog) klein gehalten.

**Entscheid (2026-12-07): shadcn/ui mit Radix UI und Tailwind, nicht IBM Carbon.** Nach dem Vergleich aller drei Varianten im Prototyp überzeugen Bedienung und Aufbau mit shadcn am meisten, und die Gestaltung bleibt frei. Die Erfahrungen mit Carbon fliessen als Messlatte für die eigenen Bausteine ein (Datentabelle, Aktionsmenü, Statusmeldungen). Hintergrund des Vergleichs: Beide laufen mit Inertia und React und sind mit AGPL vereinbar (MIT und Apache-2.0). Carbon bringt fertige, von IBM auf Barrierefreiheit geprüfte Bausteine für Verwaltungsoberflächen mit (Datentabelle mit Suche, Sortierung, Seitenwechsel und Aktionsmenü), ist aber stark auf das IBM-Erscheinungsbild festgelegt und bringt ein eigenes Sass-System statt Tailwind. Bei shadcn gehört der Komponentencode dem Projekt, und die Gestaltung ist frei, dafür sind mehr Bausteine selbst zu bauen. Erste Beobachtungen im Prototyp:

- Carbon setzt Regeln der Barrierefreiheit hart durch: Ein Link in einer Statusmeldung bringt die Seite zum Absturz statt nur zu einer Warnung.
- Carbons Datentabelle hält eigenen Zustand. Bei Sortierung und Seitenwechsel über den Server muss das berücksichtigt werden, sonst stürzt die Seite ab.
- Mehrere eingebaute Texte von Carbon sind englisch (Sortierhinweise, «Options») und müssen einzeln übersetzt werden.
- Das vollständige Carbon-CSS ist rund 1,2 MB gross. Im Produkt würden nur die verwendeten Komponenten geladen.

Für die eigenen Bausteine gilt die Leitplanke «Mobil nutzbar» aus dem Design: Listen werden auf schmalen Bildschirmen zu Karten.

### Barrierefreiheits-Test

Ursprünglich als Vergleich beider Varianten geplant. Nach dem Entscheid gilt er nur noch für die React-Variante und wird zur Abnahme der wiederverwendbaren Bausteine. Zwei Masken mit realistischen Daten:

1. **Kontaktliste** mit Suche, Filter, Sortierung, Seitenwechsel und Aktion pro Zeile
2. **Kontaktformular** mit Pflichtfeldern, Auswahlfeld, Datum und Validierungsfehlern, dazu ein Bestätigungsdialog (Löschen)

Geprüft wird gegen WCAG 2.2 AA:

- **Automatisch:** axe-core gegen jede Maske und jeden Zustand (leer, gefüllt, mit Fehlern, Dialog offen)
- **Von Hand:** nur Tastatur (Reihenfolge, sichtbarer Fokus, kein Fokusverlust nach Aktionen, Dialog hält und gibt den Fokus zurück), VoiceOver (Namen, Rollen, Fehlermeldungen werden angesagt, Tabellenkopf), Zoom 200 % und 320 px Breite, Kontraste, Zielgrösse 24 × 24 px

Jeder Verstoss wird im betroffenen Baustein behoben, damit alle Masken, die ihn verwenden, davon profitieren.

## Einschätzung

Django scheidet unter der Leitplanke praktisch aus. Laravel löst Betrieb ohne Shell und Warteschlange mit einem Cron. Für die Oberfläche ist **Inertia mit React, shadcn/ui und Radix UI** entschieden (siehe oben), Filament ist verworfen.

**Laravel ist bestätigt.** Die Probeinstallation in `deploy/shared-hosting-sim/` (Apache, PHP, MariaDB, keine Shell) hat gezeigt:

- Das Release-Paket läuft mit hochgeladenen Dateien allein, ohne Composer, Node oder Shell auf dem Server. Der Upload per SFTP mit einem Benutzer ohne Shell dauerte für rund 9600 Dateien (85 MB) im lokalen Netz 42 Sekunden.
- Ein Update funktioniert wie beim Hoster: neue Version per SFTP über die alte laden, danach führt die Seite die Verwalterin durch Sicherung und Migration.
- Der Web-Installer richtet Datenbank, Organisation und ersten Zugang ein und schreibt die `.env`. Er muss ausserhalb der Session-Middleware liegen, weil die Tabellen dafür erst dabei entstehen.
- Cron läuft auch als Aufruf einer Webadresse. Versand, Sicherungen und Aufräumarbeiten kommen damit ohne Warteschlangen-Dienst aus.
- Sicherungen und Updates laufen in kleinen Schritten über den Browser und bleiben so unter dem Zeitlimit.
- Ein Speicher-Symlink ist nicht nötig: Hochgeladene Dateien bleiben im privaten Speicher und laufen über die App.
- Eine automatische Prüfung aller Seiten mit axe-core (WCAG 2.2 AA, auch bei 320 und 375 px Breite) ist ohne Befund.

Noch offen:

1. **Barrierefreiheit von Hand:** Tastatur, Screenreader, Zoom auf 200 %
2. **Ein echtes Hosting-Konto:** die Probeinstallation einmal bei einem Schweizer Hoster wiederholen
