# Info-Hub

**Schlankes, dateibasiertes CMS für schnelle Informationsseiten**

![PHP](https://img.shields.io/badge/PHP-8.0+-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green)
![No Database](https://img.shields.io/badge/Database-None-blue)

Info-Hub erzeugt aus Kacheln eine statische `index.html`. Bearbeitet wird in einem visuellen Editor; Besucher bekommen nur die fertige HTML-Datei. Keine Datenbank, kein Framework, kein Build-Schritt.

## Funktionen

- **Visueller Editor**: Kacheln einfügen, per Drag & Drop sortieren, Größe, Stil und Farbe direkt am Canvas ändern
- **Unterseiten**: beliebig verschachtelt, mit Menü und eigener Adresse, trotzdem nur eine HTML-Datei
- **Login per Email-Code**: kein Passwort, mehrere Admins per Einladung
- **Statische Ausgabe**: schnell, cachebar, ohne PHP für Besucher
- **Backups**: vor jeder Veröffentlichung automatisch, mit Ein-Klick-Rücknahme und Backup-Verwaltung
- **Sichtbarkeit**: Kacheln manuell ausblenden oder per `showFrom`/`showUntil` zeitgesteuert anzeigen
- **Design**: Hintergrund- und 3 Akzentfarben, Stil `flat` oder `card`, 5 Farbschemata, automatischer Textkontrast, optional schmales Layout mit eigenem Hintergrund
- **Rechtliches**: `/impressum` und `/datenschutz` als Link oder eigener Text im Modal
- **KI-Zugriff**: Assistenten wie Claude bearbeiten Kacheln und Seiten über die MCP-Schnittstelle, mit eigenem Schlüssel und Backup vor den Änderungen
- **Einbettbar**: per URL-Parameter ohne Header/Footer oder mit transparentem Hintergrund

## Kachel-Typen

| Typ | Zweck |
|---|---|
| Infobox | Texte und Ankündigungen |
| Download | Datei-Downloads |
| Bild | Foto mit Lightbox, Link oder Verweis auf eine Unterseite |
| Link | Verweis auf eine andere Website oder Adresse |
| Seitenlink | führt auf eine Unterseite |
| Iframe | eingebettete Formulare und Widgets, inline oder als Modal |
| Countdown | Countdown zu einem Datum |
| Kontakt | Kontaktperson, Email/Telefon vor Crawlern verschleiert |
| Zitat | Zitat oder Bibelvers |
| Akkordeon | auf- und zuklappbare Bereiche |
| Trenner | optischer Abstand oder Linie |
| Abschnitt | beginnt einen Bereich mit eigenem Hintergrund und eigener Sichtbarkeit |

Neue Typen sind eine einzelne PHP-Klasse in `backend/tiles/`, siehe [Architektur](docs/dev/architecture.md#neuen-tile-typ-hinzufügen).

## Anforderungen

- PHP 8.0+ mit `mail()` und den Erweiterungen `fileinfo` und `dom` (Standard); optional `gd` (Bild-Platzhalter), `zip` (Backup-Export), `mbstring`
- Apache mit `mod_rewrite` und erlaubten `.htaccess`-Dateien. Die Zugriffssperren für `backend/data/` und `backend/logs/` stehen nur in `.htaccess`; auf nginx müssen sie von Hand nachgebaut werden, sonst sind Admin-Adressen und Logs öffentlich lesbar.
- Schreibrechte für `backend/data/`, `backend/media/`, `backend/logs/`, `backend/archive/` und das Projektverzeichnis (für `index.html`)

## Installation

1. Dateien auf den Webspace laden (Repository klonen oder [Deploy-ZIP](#deploy-zip-bauen) entpacken).
2. Schreibrechte setzen:

   ```bash
   chmod 777 backend/data/ backend/media/ backend/media/* backend/logs/ backend/archive/
   ```

3. `https://deine-domain.de/backend/setup.php` aufrufen. Das Setup fragt Admin-Adresse, Absender-Adresse und Seitentitel ab, legt `config.php` und die Datendateien an und löscht sich danach selbst.
4. Unter `https://deine-domain.de/backend/login.php` anmelden.

Details, Mail-Konfiguration und Troubleshooting: [Deployment & Wartung](docs/dev/deployment.md).

### Shared Hosting / IONOS

Die `.htaccess`-Dateien sind auf Shared Hosting ausgelegt: Die Root-`.htaccess` arbeitet relativ zum Deploy-Ordner, `backend/.htaccess` verzichtet auf `DirectoryMatch` (führt dort oft zu HTTP 500). Siehe [Deployment](docs/dev/deployment.md#shared-hosting--ionos-hinweise).

### Deploy-ZIP bauen

```bash
./scripts/build-deploy-zip.sh      # oder scripts/build-deploy-zip.ps1
```

Ergebnis: `dist/info-hub-<branch>-<sha>.zip` mit nur den deploy-relevanten Dateien. Der GitHub-Workflow **Build deploy ZIP** legt dasselbe ZIP als Artefakt ab.

## Lokale Entwicklung

```bash
php -S localhost:8000
# http://localhost:8000/backend/setup.php
```

Mit `DEBUG_MODE = true` in `backend/config.php` wird der Login-Code direkt angezeigt, ein Mailserver ist dann nicht nötig. Auf `localhost` löscht sich das Setup nicht.

Tests: `php tests/run.php`, siehe [tests/README.md](tests/README.md).

## Projektstruktur

```text
index.html              generierte Seite (nicht im Repository)
backend/
  setup.php             Ersteinrichtung
  login.php             Login per Email-Code
  v2/editor.php         Editor
  backup.php            Backup-Verwaltung
  config.example.php    Vorlage für config.php
  bootstrap.php         gemeinsamer Einstieg aller Entry-Points
  api/                  endpoints.php + Action-Gruppen in actions/
  core/                 Services
  tiles/                Kachel-Typen (PHP, optional CSS/JS)
  data/ media/ archive/ logs/   Laufzeitdaten
assets/
  css/shared/           Styles der Seite, auch im Editor genutzt
  js/public/, css/public/   Scripts/Styles nur der veröffentlichten Seite
  css/, js/v2/          Editor und Backup-Verwaltung
tests/                  Test-Runner, Unit-, Integrations- und E2E-Szenarien
docs/                   Dokumentation
```

## Sicherheit

| Maßnahme | Umsetzung |
|---|---|
| Login | 6-stelliger Email-Code, 15 Minuten gültig |
| Rate-Limiting | 3 Fehlversuche je IP → 10 Minuten Sperre (sessionübergreifend), max. 5 Code-Mails je Adresse in 15 Minuten |
| Session | 1 Stunde Timeout, neue Session-ID nach Login, Cookie `HttpOnly` + `SameSite` |
| CSRF | schreibende API-Actions nur per POST mit Token |
| Uploads | Prüfung von Endung und MIME-Typ |
| Ausgabe | HTML-Escaping, Rechtstexte über Allowlist-Sanitizer |
| Warnungen | Hinweis bei `DEBUG_MODE`, fehlendem HTTPS oder sichtbaren PHP-Fehlern |

## Dokumentation

- [Bedienungsanleitung](docs/user/guide.md) für Redakteure
- [Deployment & Wartung](docs/dev/deployment.md)
- [Architektur](docs/dev/architecture.md)
- [API-Referenz](docs/dev/api.md)
- [Feature-Matrix](docs/dev/feature-matrix.md) und [Roadmap](docs/ROADMAP.md)
- [Tests](tests/README.md) und [manuelle Testcheckliste](docs/TESTING.md)

Historische Konzepte liegen ungepflegt in [docs/archive/](docs/archive/).

## Mitmachen

Fork, Feature-Branch, Pull Request. Bitte neue Kachel-Typen als eigene Klasse in `backend/tiles/` anlegen und vor dem PR `php tests/run.php` ausführen.

## Lizenz

MIT, siehe [LICENSE](LICENSE).

---

**Made with ❤️ für die Gemeindearbeit**
