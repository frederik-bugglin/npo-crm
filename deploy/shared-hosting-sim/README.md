# Shared-Hosting-Simulation

Testumgebung, die ein typisches Schweizer Shared-Hosting-Paket nachbildet. Damit lässt sich prüfen, ob das CRM ohne Shell-Zugang installiert, aktualisiert und betrieben werden kann.

| Dienst | Zweck | Port |
|---|---|---|
| web | Apache mit PHP 8.4, Limits wie beim Hoster (128 MB, 30 s, Shell-Funktionen gesperrt), Cron | 8081 |
| db | MariaDB 11.4 | nur intern, Host `db` |
| sftp | Upload-Benutzer `site`, nur SFTP, keine Shell | 2222 |
| mail | fängt alle ausgehenden Mails ab (Weboberfläche) | 8025 |

## Starten

1. `env.example` nach `.env` kopieren, `BIND_IP` auf die LAN-Adresse des Testservers setzen, Passwörter eintragen.
2. `docker compose up -d --build`
3. Im Browser `http://<BIND_IP>:8081` öffnen.

## Wie beim Hoster arbeiten

- **Hochladen:** per SFTP als `site` auf Port 2222, Zielordner `www/`. Webroot ist `www/public` (in `.env` änderbar).
- **Datenbank:** Host `db`, Name, Benutzer und Passwort aus `.env`.
- **Cron:** Einträge in `config/crontab`, danach `docker compose restart web`.
- **Mails:** Mail-Server `mail`, Port 1025, ohne Anmeldung. Gesendete Mails erscheinen unter Port 8025 (Login: Benutzer `mail`, Passwort `MAIL_UI_PASSWORD` aus `.env`).
- **Kein Shell-Zugang:** Für den Test gilt, dass nur SFTP und der Browser benutzt werden.
- **Strengere Hoster nachstellen:** Manche Hoster sperren auch `symlink` (wichtig für Laravels `storage:link`). Dafür `symlink` in `web/php.ini` bei `disable_functions` ergänzen und neu bauen.

## Von unterwegs erreichen (Tailscale)

Läuft der Testserver in einem Tailnet, lassen sich die Ports dort freigeben, ohne sie ins Internet zu öffnen. Auf dem Server (Benutzer muss Tailscale-Operator sein):

```sh
tailscale serve --bg --https=10000 http://<BIND_IP>:8081
tailscale serve --bg --tcp=8025 tcp://<BIND_IP>:8025
tailscale serve --bg --tcp=2222 tcp://<BIND_IP>:2222
```

Die Anwendung ist dann unter `https://<server>.<tailnet>.ts.net:10000` erreichbar. Laravel muss dem Proxy vertrauen (`trustProxies`), sonst erzeugt es Links mit `http`. Abschalten mit `tailscale serve --https=10000 off` (bzw. `--tcp=… off`).

## Entfernen

`docker compose down -v` entfernt Container und alle Daten der Simulation.
