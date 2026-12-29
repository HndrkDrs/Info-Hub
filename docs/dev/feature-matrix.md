# Feature-Matrix

> Ist-Stand des Funktionsumfangs. Zukunft und Ideen stehen in der [Roadmap](../ROADMAP.md).

Info-Hub ist ein kachelbasiertes, dateibasiertes CMS. Bearbeitet wird ausschließlich im V2-Editor (`backend/v2/editor.php`); `backend/editor.php` leitet nur dorthin weiter.

Bewusst nicht Ziel: freies Page-Builder-Layout ohne Raster, Rollen mit fein granularen Rechten, Datenbank.

Legende: **Ja** vorhanden, **Teilweise** mit Lücken, **Nein** fehlt.

## System

| Bereich | Feature | Status | Referenz |
|---|---|---|---|
| Betrieb | Dateibasiert ohne Datenbank | Ja | `backend/data/*.json` |
| Betrieb | Statische HTML-Generierung | Ja | `GeneratorService`, `generate` |
| Betrieb | Paket-Backups, Restore, Export, Quick-Restore | Ja | `BackupService`, `backend/backup.php` |
| Sicherheit | Login per Email-Code, Multi-Admin mit Einladung | Ja | `AuthService` |
| Sicherheit | Sessionübergreifendes Rate-Limiting | Ja | `LoginThrottle` |
| Sicherheit | CSRF + POST-Pflicht für schreibende Actions | Ja | `backend/api/endpoints.php` |
| Sicherheit | Session-Timeout mit Warnung und Verlängerung | Ja | `canvas.js`, `extend_session` |
| Sicherheit | Warnungen (Debug-Modus, HTTPS) | Teilweise | im Editor nur als kompaktes Badge |
| Medien | Upload von Bildern, Downloads, Header- und Hintergrundbildern | Ja | `UploadService` |
| Ausgabe | Vorschau und Veröffentlichen | Ja | `preview`, `generate` |
| Ausgabe | Unterseiten mit Menü, Pfad und eigener Adresse `#/slug` | Ja | `PageService`, `SiteLayout` |
| Ausgabe | Eigene HTML-Datei, Titelbild oder SEO-Angaben je Unterseite | Nein | alles liegt in einer `index.html` |
| Ausgabe | Impressum/Datenschutz als Link oder Modal, `/impressum`, `/datenschutz` | Ja | `legal`-Settings |
| Ausgabe | Einbetten per `?embedded=true`, `?style=clean,minimalbox` | Ja | `GeneratorService` |
| KI | MCP-Schnittstelle: Kacheln und Unterseiten bearbeiten, Bilder hochladen, veröffentlichen | Ja | `backend/mcp.php`, `McpTools` |
| KI | Vorschau als Bild je Seite, Computer oder Handy | Optional, braucht Browser oder Cloudflare | `preview_page`, `ScreenshotService` |
| KI | API-Schlüssel anlegen und widerrufen | Ja | `ApiKeyService`, Settings-Dialog |

## Editor

| Feature | Status | Hinweise |
|---|---|---|
| Kacheln anzeigen | Ja | serverseitig gerendert, gleiche Ausgabe wie die Seite |
| Kachel einfügen | Ja | „+“ zwischen Kacheln, Typ-Popup |
| Kachel bearbeiten | Ja | Formular aus `fieldMeta` |
| Duplizieren, Löschen | Ja | Rechtsklickmenü, Formular, Tastatur; Löschen mit Inhalt fragt nach (Abbrechen, Löschen, Ausblenden) |
| Tastenkürzel | Ja | N, Enter, Strg+D, Entf/Rücktaste, Esc |
| Reihenfolge ändern | Ja | Drag & Drop |
| Unterseiten verwalten | Ja | Seiten-Leiste und Seitenbaum: anlegen, bearbeiten, löschen, per Drag & Drop oder ▲▼ sortieren |
| Kacheln auf andere Seiten verschieben | Ja | Rechtsklickmenü oder auf einen Seitenlink ziehen; Abschnitte samt Inhalt |
| Größe, Stil, Farbe | Ja | Toolbar an der Kachel |
| Sichtbarkeit und Zeitsteuerung | Ja | Rechtsklickmenü, Status direkt im Canvas |
| Abschnitte mit eigenem Hintergrund | Ja | `section`-Kachel |
| Settings, Header, Footer, Rechtliches | Ja | Settings-Dialog, nicht inline |
| Admin-Verwaltung | Ja | im Settings-Dialog |
| Medienauswahl | Ja | `media-picker.js` |
| Undo/Redo | Nein | Quick-Restore deckt nur die letzte Veröffentlichung ab |
| Inline-Bearbeitung | Nein | Bearbeitung über das Formular |

## Kachel-Typen

| Typ | CSS | JS | Bemerkung |
|---|:-:|:-:|---|
| Infobox | ✓ | – | Text, umschaltbare Ausrichtung |
| Download | ✓ | – | Datei-Download |
| Image | ✓ | ✓ | Lightbox, Link oder Unterseite |
| Link | ✓ | – | interner oder externer Link |
| PageLink | ✓ | – | führt auf eine Unterseite oder zur Startseite |
| Iframe | ✓ | ✓ | inline oder Modal |
| Countdown | ✓ | ✓ | mehrere Anzeigemodi, Ablauftext, Ausblenden nach Ablauf |
| Contact | ✓ | ✓ | Email/Telefon verschleiert, Anzeige auf Klick |
| Quote | ✓ | – | Zitat/Bibelvers |
| Accordion | ✓ | ✓ | volle Zeile, Einzel-/Mehrfachöffnung |
| Separator | ✓ | – | Abstand/Linie |
| Section | ✓ | – | Abschnittsbeginn mit Hintergrund und Sichtbarkeit |

## Pflege

Kommt ein Feature hinzu oder fällt weg, wird zuerst dieses Dokument aktualisiert. Ändern sich dadurch Architektur oder API, zusätzlich [architecture.md](architecture.md) bzw. [api.md](api.md).
