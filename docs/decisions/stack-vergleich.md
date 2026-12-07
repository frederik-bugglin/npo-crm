# Stack-Vergleich

Stand: 2026-12-07. Entwurf, noch nicht entschieden.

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

Daraus folgt: Filament ist der Favorit, Laravel mit Inertia, React, shadcn/ui und Radix UI der Plan B, falls Filament den Barrierefreiheits-Test nicht besteht.

### Barrierefreiheits-Test

Dieselben zwei Masken in beiden Varianten, mit denselben Daten:

1. **Kontaktliste** mit Suche, Filter, Sortierung, Seitenwechsel und Aktion pro Zeile
2. **Kontaktformular** mit Pflichtfeldern, Auswahlfeld, Datum und Validierungsfehlern, dazu ein Bestätigungsdialog (Löschen)

Geprüft wird gegen WCAG 2.2 AA:

- **Automatisch:** axe-core gegen jede Maske und jeden Zustand (leer, gefüllt, mit Fehlern, Dialog offen)
- **Von Hand:** nur Tastatur (Reihenfolge, sichtbarer Fokus, kein Fokusverlust nach Aktionen, Dialog hält und gibt den Fokus zurück), VoiceOver (Namen, Rollen, Fehlermeldungen werden angesagt, Tabellenkopf), Zoom 200 % und 320 px Breite, Kontraste, Zielgrösse 24 × 24 px

Bewertet wird nach Anzahl und Schwere der Verstösse und danach, wie aufwendig die Korrektur in der jeweiligen Variante ist. Kleine, gut korrigierbare Mängel bei Filament sprechen nicht gegen Filament.

## Einschätzung

Django scheidet unter der Leitplanke praktisch aus. Unter den PHP-Varianten passt **Laravel mit Filament** am besten: Betrieb ohne Shell und Warteschlange mit einem Cron sind gelöst, die Verwaltungsmasken entstehen mit wenig Aufwand. Das Risiko liegt bei der Barrierefreiheit.

Offen vor dem Entscheid:

1. **Barrierefreiheits-Test:** eine typische Filament-Maske (Kontaktliste, Formular, Prüfliste) mit Tastatur, Screenreader und automatischem Test gegen WCAG 2.2 AA prüfen. Fällt der Test schlecht aus, bleibt Laravel mit eigener Oberfläche.
2. **Probeinstallation in einer Shared-Hosting-Umgebung:** Laravel ohne Shell installieren, aktualisieren und migrieren, Cron als URL-Aufruf, Speicher-Symlink ersetzen. Die Umgebung dafür liegt unter `deploy/shared-hosting-sim/`.
3. **Ein echtes Hosting-Konto:** die Probeinstallation einmal bei einem Schweizer Hoster wiederholen.
