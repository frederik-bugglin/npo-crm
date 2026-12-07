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

## Einschätzung

Django scheidet unter der Leitplanke praktisch aus. Unter den PHP-Varianten passt **Laravel mit Filament** am besten: Betrieb ohne Shell und Warteschlange mit einem Cron sind gelöst, die Verwaltungsmasken entstehen mit wenig Aufwand. Das Risiko liegt bei der Barrierefreiheit.

Offen vor dem Entscheid:

1. **Barrierefreiheits-Test:** eine typische Filament-Maske (Kontaktliste, Formular, Prüfliste) mit Tastatur, Screenreader und automatischem Test gegen WCAG 2.2 AA prüfen. Fällt der Test schlecht aus, bleibt Laravel mit eigener Oberfläche.
2. **Probeinstallation in einer Shared-Hosting-Umgebung:** Laravel ohne Shell installieren, aktualisieren und migrieren, Cron als URL-Aufruf, Speicher-Symlink ersetzen. Die Umgebung dafür liegt unter `deploy/shared-hosting-sim/`.
3. **Ein echtes Hosting-Konto:** die Probeinstallation einmal bei einem Schweizer Hoster wiederholen.
