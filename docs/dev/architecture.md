# Architektur - Info-Hub

> Für Entwickler: wie das System aufgebaut ist und wo Erweiterungen hingehören.

## Grundidee

Info-Hub ist ein dateibasiertes CMS ohne Datenbank, Framework und Build-Schritt. Redakteure bearbeiten Kacheln (Tiles) im Editor unter `backend/v2/editor.php`; beim Veröffentlichen erzeugt der Server daraus eine statische `index.html`. Besucher bekommen nur diese Datei, PHP läuft für sie nicht.

`backend/editor.php` ist nur noch ein Redirect für alte Links auf den V2-Editor.

## Laufzeitdaten

Alles Veränderliche liegt außerhalb des Codes und wird über `backend/core/RuntimePaths.php` adressiert:

| Pfad | Inhalt |
|---|---|
| `index.html` | veröffentlichte Seite |
| `backend/data/tiles.json` | Kacheln |
| `backend/data/pages.json` | Unterseiten; fehlt, solange es keine gibt |
| `backend/data/settings.json` | Seite, Theme, Rechtstexte |
| `backend/data/auth.json` | Admin-Adressen und offene Einladungen |
| `backend/data/api_keys.json` | API-Schlüssel (nur als Hash) |
| `backend/data/mcp_series.json` | letzte Änderung per KI, entscheidet über ein neues Backup |
| `backend/data/login_throttle.json` | Login-Sperren (gehashte IPs/Adressen) |
| `backend/media/` | Uploads (`images`, `downloads`, `header`, `backgrounds`) |
| `backend/archive/` | Backups |
| `backend/logs/` | `app.log` |

`auth.json` ist bewusst von `settings.json` getrennt: Backups enthalten keine Zugänge, ein Restore kann also keine entfernten Admins zurückbringen. Dasselbe gilt für `api_keys.json`. Installationen, deren Admins noch in `settings.json` stehen, migriert `AuthService` beim ersten Zugriff automatisch.

Tests setzen `INFOHUB_RUNTIME_ROOT`, um alle Pfade in eine Sandbox umzulenken. Das wirkt nur in CLI-Prozessen, nie bei Web-Requests.

## Schichten

```text
Entry-Points     login.php, setup.php, backup.php, v2/editor.php, api/endpoints.php, mcp.php, preview.php
      │          laden bootstrap.php (Config, Autoloader, Session)
      ▼
AppContainer     Composition Root: erzeugt Services lazy, einmal pro Request
      │
      ▼
API              endpoints.php prüft Auth, Methode, CSRF und verteilt an
      │          api/actions/*ApiActions.php (Tiles, Pages, Render, Settings, Upload, Admin, ApiKey, Backup, System)
      ▼
Services         TileService, GeneratorService, SettingsService, AuthService, BackupService, ...
      │
      ▼
StorageService   JSON lesen/schreiben in backend/data/
```

Klassen lädt `backend/core/autoload.php` bei Bedarf: eine Klasse pro Datei, Dateiname gleich Klassenname, in `core/`, `tiles/`, `api/` oder `api/actions/`. Auf Linux zählt dabei die Groß-/Kleinschreibung.

Action-Gruppen sind dünne Wrapper: Parameter lesen, Service aufrufen, Ergebnis über `ApiResponder` ausgeben. Fachlogik gehört in die Services. Fehlerantworten haben immer die Form `{success: false, error, errors?}`, Details in [api.md](api.md).

## Services

| Service | Verantwortung |
|---|---|
| `TileService` | Tile-CRUD, Positionen, Kacheln auf andere Seiten verschieben |
| `PageService` | Unterseiten: Baum, Adressen, Löschen; löst Ziele von Seitenlinks auf |
| `SiteLayout` | Menü, Seitenpfad und Seitenblöcke der Ausgabe; entscheidet, welche Seiten exportiert werden |
| `VisibilitySchedule` | Zeitsteuerung für Kacheln, Abschnitte und Seiten |
| `TileRegistry` | findet Tile-Klassen und instanziiert sie |
| `GeneratorService` | rendert Kacheln, Abschnitte, Vorschau und `index.html` |
| `RenderContract` | Feldnamen der Render-Payloads zwischen Server und Editor |
| `SettingsService` | Settings laden, validieren, speichern |
| `AuthService` | Login per Email-Code, Admins, Einladungen, Session |
| `ApiKeyService` | API-Schlüssel anlegen, prüfen, widerrufen |
| `FileLock` | Sperre für Lesen und Schreiben derselben Datei über mehrere Requests |
| `LoginThrottle` | sessionübergreifende Sperre je IP, Code-Limit je Adresse |
| `BackupService` | Paket-Backups, Export, Restore, Publish und Quick-Restore |
| `UploadService` | Upload-Validierung, Medien auflisten und löschen |
| `ConfigService` | schreibt Werte zurück in `config.php` (z.B. Absender-Adresse) |
| `StorageService` | JSON-Datei-I/O |
| `LogService` | Logging mit Rotation bei 5 MB |
| `SecurityHelper` | Sicherheitswarnungen, Rechtstext-Sanitizing, Rechteprüfung |
| `StyleValues` | gemeinsame Regeln für Farben, Prozentwerte und Bildhintergründe mit Overlay (Abschnitt, schmales Layout, Iframe-Modal) |
| `MediaPathHelper` | prüft und findet Pfade unter `/backend/media/` |

## Tile-System

`TileRegistry` lädt jede Datei `backend/tiles/*Tile.php`, deren Klasse von `TileBase` erbt. Der Typ-Schlüssel ist der Klassenname ohne `Tile` in Kleinbuchstaben (`InfoboxTile` → `infobox`). Eine Registrierung von Hand gibt es nicht.

Alles, was Editor und Generator über einen Typ wissen, kommt aus seiner Klasse; der Editor-Code enthält keine Typ-Listen. Eine Tile-Klasse liefert:

| Methode | Zweck |
|---|---|
| `getName()`, `getDescription()`, `getIcon()` | Anzeige in der Typ-Auswahl |
| `getFieldMeta()` | Formularfelder inkl. Gruppen und bedingter Felder (`visibleWhen`, `panel`), Details im Kommentar in `TileBase` |
| `validate(array $data)` | Liste von Fehlermeldungen, leer = gültig |
| `render(array $data)` | HTML-Fragment der Kachel |
| `getDefaultData()` | Startwerte neuer Kacheln; bleibt ein Pflichtfeld leer, öffnet der Editor zuerst das Formular |
| `isFullWidth()`, `hasColorOption()` | Layout-Kachel ohne Größe/Stil; ob die Toolbar eine Farbauswahl zeigt |
| `getWrapperClasses(array $data)` | zusätzliche CSS-Klassen am Wrapper |
| `prepareData(array $data, PageService $pages)` | ergänzt vor dem Rendern Daten anderer Seiten, z.B. Adresse und Titel eines Linkziels; `null` = Kachel nicht veröffentlichen |
| `getCSS()`, `getJS()`, `getInitFunction()`, `getPageMarkup()` | Styling, Verhalten und einmaliges Seiten-Markup (z.B. Lightbox) |

`TileBase::getEditorDefinition()` fasst das für den Editor zusammen (`V2_CONFIG.tileTypes`, `get_tile_types`). Liegen `XyzTile.css` oder `XyzTile.js` neben der Klasse, bindet `TileBase` sie automatisch in die generierte Seite und den Editor ein.

### Neuen Tile-Typ hinzufügen

1. `backend/tiles/XyzTile.php` anlegen, von `TileBase` erben, die abstrakten Methoden und `getFieldMeta()` implementieren. Als Vorlage eignet sich `InfoboxTile.php`.
2. Optional `getIcon()`, `getDefaultData()` und weitere Metadaten-Methoden überschreiben.
3. Optional `XyzTile.css` und `XyzTile.js` daneben legen.

Weitere Dateien müssen nicht angepasst werden; `tests/integration/test_tile_definitions.php` prüft die Metadaten aller Typen.

Sonderfall Abschnitt: Eine `section`-Kachel beginnt einen neuen Abschnitt mit eigenem Hintergrund und eigener Sichtbarkeit; `GeneratorService::renderCanvasSections()` gruppiert die Kacheln entsprechend. Diese Abschnitts-Logik steckt noch direkt in `GeneratorService` und `canvas.js`.

## Unterseiten

Für Besucher wirkt die Website mehrseitig, technisch bleibt es eine einzige `index.html`: Jede Seite ist darin ein Block, `assets/js/public/pages.js` zeigt den zur Adresse `#/slug` passenden an.

- Eine Seite ist ein eigenes Objekt in `pages.json` (Titel, Menüname, `slug`, `parentId`, `position`, `inMenu`, Sichtbarkeit, Zeitsteuerung), keine Kachel.
- Die **Startseite** steht nicht in der Datei. Sie hat die Seitenangabe `null`; als Ziel eines Links heißt sie `PageService::HOME_TARGET` (`start`).
- Kacheln tragen optional `pageId`. Fehlt das Feld, liegt die Kachel auf der Startseite, deshalb brauchen ältere Installationen keine Migration. `position` zählt nur innerhalb einer Seite.
- Adressen sind flach und auf der ganzen Website eindeutig. Umbenennen oder Verschieben einer Seite ändert sie nicht, geteilte Links bleiben gültig.
- Ausgeblendete Seiten werden samt allem darunter nicht exportiert. Zeitgesteuerte Seiten werden exportiert und erst im Browser ein- oder ausgeblendet.
- Ohne Unterseiten entfallen Menü, Seitenblöcke und `pages.js`; das Markup ist dann dasselbe wie vor dem Feature (`multipage-render` vergleicht mit einer gespeicherten Referenz).
- Ohne JavaScript erscheinen alle Seiten untereinander.

Beim Löschen einer Seite wird zuerst `tiles.json` und dann `pages.json` geschrieben. Bricht es dazwischen ab, bleibt eine leere Seite übrig, aber keine unsichtbare Kachel.

## Rendering

Es gibt genau einen Renderpfad. `GeneratorService` erzeugt das HTML für:

- die veröffentlichte `index.html` und die Vorschau,
- den Editor-Canvas, der dieselben Fragmente über `render_all_tiles_html` und `render_canvas_layout` lädt.

Die Payloads dieser Endpunkte sind in `RenderContract` festgelegt; Contract-Tests vergleichen Endpunkt und Generator direkt.

Die `index.html` ist eine einzige, eigenständige Datei; CSS und JS werden beim Generieren eingebettet:

| Quelle | Inhalt | Auch im Editor-Canvas |
|---|---|---|
| `assets/css/shared/` | Styles der Seite | ja, über `get_canvas_css` |
| `assets/css/shared/site-nav.css`, `assets/js/public/pages.js` | Menü und Seitenwechsel, nur eingebettet, wenn es Unterseiten gibt | nur das CSS |
| `backend/tiles/XyzTile.css`, `.js` | Kachel-Styles und -Verhalten | ja, über `get_canvas_css` / `get_canvas_js` |
| `assets/js/public/contrast.js`, `legal-modal.js` | Textkontrast, Rechtstexte-Modal | ja, über `get_canvas_js` |
| `assets/js/public/page.js`, `pull-to-refresh.js`, `scheduled-visibility.js`, `assets/css/public/` | Einbettungs-Parameter, Parallax, Einblend-Animation, Pull-to-Refresh, Zeitsteuerung | nein |

Die Dateien in `assets/js/public/` sind klassische Scripts ohne Module; sie landen zusammen in einem `<script>`-Block und teilen sich den globalen Scope.

## Editor-Frontend

`backend/v2/editor.php` rendert das Grundgerüst und übergibt die Startdaten als `window.V2_CONFIG`. `assets/js/v2/boot.js` lädt danach die ES-Module. Eine Import-Map in `editor.php` lenkt alle Importe auf versionierte URLs, damit jedes Modul genau einmal und nach einem Update frisch geladen wird; neue Module gehören deshalb in `$v2Modules`.

| Modul | Aufgabe |
|---|---|
| `state.js` | gemeinsamer Zustand (Tiles, Seiten, geöffnete Seite, Auswahl, Tile-Typen); `getTiles()` liefert nur die geöffnete Seite, `getAllTiles()` alle |
| `api-client.js` | Requests inkl. CSRF; gibt jede JSON-Antwort zurück, Aufrufer prüfen `success` |
| `canvas.js` | Canvas, Auswahl, Toolbar, Tastenkürzel, Löschen, Veröffentlichen |
| `insert.js` | „+“-Indikator zwischen Kacheln und Typ-Auswahl |
| `drag-drop.js` | Sortieren per Drag & Drop |
| `edit-modal.js` | Bearbeiten-Formular aus `fieldMeta` |
| `tile-defaults.js` | Startwerte und „hat Inhalt“-Regel |
| `pages.js` | Seiten öffnen, anlegen, bearbeiten, löschen und umsortieren |
| `page-panel.js`, `page-dialog.js` | Seitenbaum mit Drag & Drop, Formular einer Seite |
| `page-tree.js` | reine Abfragen auf dem Seitenbaum (Eltern, Nachfahren, Linkziele) |
| `move-tiles.js` | Kacheln und Abschnitte auf andere Seiten verschieben |
| `dialog.js`, `delete-dialog.js` | gemeinsamer Dialog, Rückfragen vor dem Löschen |
| `context-menu.js` | Rechtsklickmenü: Sichtbarkeit, Zeitsteuerung, Verschieben, Duplizieren, Löschen |
| `settings.js`, `api-keys.js` | Einstellungen, darin die API-Schlüssel |
| `media-picker.js`, `toast.js` | Medienauswahl, Meldungen |

Die Backup-Verwaltung `backend/backup.php` ist eine eigene Seite mit `assets/css/backup.css` und `assets/js/backup.js`.

## Veröffentlichen und Backups

1. `generate` ruft `BackupService::publishCurrentState()` auf.
2. Vorher wird ein Paket-Backup des aktuellen Stands angelegt (Kacheln, Unterseiten, Settings, veröffentlichte Seite und die darin verwendeten Medien).
3. Dann schreibt `GeneratorService::generate()` die neue `index.html`.
4. Die Session merkt sich das Backup, damit „Letzte Veröffentlichung zurücknehmen“ es wiederherstellen kann.

Restore-Modi: `editor` (Kacheln, Unterseiten, Settings, Medien), `site` (veröffentlichte Seite, Medien) oder `all`. `auth.json` bleibt in jedem Modus unberührt. Enthält ein Backup Kacheln, aber keine Unterseiten, werden die aktuellen Unterseiten beim Wiederherstellen entfernt.

## MCP-Schnittstelle

`backend/mcp.php` ist ein [MCP](https://modelcontextprotocol.io)-Server, über den KI-Assistenten Inhalte bearbeiten. Anmeldung per API-Schlüssel, ohne Session.

| Klasse | Aufgabe |
|---|---|
| `McpServer` | Protokoll: Zugang, HTTP-Regeln, JSON-RPC, Versionen. Antwortet immer mit einem JSON-Objekt, nie als Stream |
| `McpTools` | Werkzeuge: Beschreibung, Eingabeprüfung, Aufruf der Services, Backup, Log |
| `TileDataSchema` | leitet JSON Schemas aus `TileBase::getFieldMeta()` ab; neue Kachel-Typen erscheinen ohne weitere Pflege |
| `JsonSchema` | prüft Eingaben gegen diese Schemas |
| `PreviewService` | signierte Adressen für `preview.php` und die Rahmenseite für Bilder |
| `ScreenshotService` | Bild einer Adresse, aus einem Browser auf dem Server oder von Cloudflare |

- **Versionen:** Der Server bedient die Versionen mit Handshake (`2025-06-18`, `2025-11-25`) und die zustandslose ab `2026-07-28` an derselben Adresse. Beim Anheben einer Version hilft `mcp-server`, dessen Erwartungen aus der Spezifikation stammen.
- **Strenge Eingaben:** Ein Wert vom falschen Typ, z.B. eine Liste als Titel, würde sonst erst beim Veröffentlichen auffallen und dort die ganze Website blockieren.
- **Backup:** Vor der ersten Änderung einer Serie entsteht ein Backup, außerdem vor jedem Löschen. Eine Serie endet nach 30 Minuten Pause oder sobald jemand anderes etwas ändert. Ein Backup je Einzeländerung würde bei jeder Kachel alle Medien kopieren.
- **Veröffentlichen** ist ein eigenes Werkzeug. Alles andere ändert nur den Editor-Stand.
- **Gleichzeitigkeit:** Schreibende Werkzeuge und schreibende API-Actions laufen unter derselben Sperre (`FileLock`, `content`).
- **Vorschau-Bilder:** `preview_page` nimmt nicht die Website selbst auf, sondern eine Rahmenseite mit einem iframe. Per Kommandozeile kann Chrome weder schmaler als 500 Pixel werden noch eine gescrollte Seite aufnehmen. Ein Aufruf liefert genau ein Bild, weil claude.ai je Antwort nur rund 150.000 Zeichen annimmt.
- **Nicht angeboten:** Admins, Schlüssel, Einstellungen ändern, Dateien löschen, Backups wiederherstellen.

Neues Werkzeug: Eintrag in `McpTools::describeTools()` ergänzen und in `test_mcp_tools.php` abdecken.

## Sicherheit

- Login per Email-Code, kein Passwort. Codes sind 15 Minuten gültig; nach 3 Fehlversuchen wird die IP für 10 Minuten gesperrt, höchstens 5 Code-Mails je Adresse in 15 Minuten.
- Session-Cookie `HttpOnly`, `SameSite` (Standard `Lax`), `Secure` unter HTTPS, Strict Mode; Session-ID wird nach dem Login erneuert.
- Schreibende API-Actions verlangen POST und ein CSRF-Token.
- `mcp.php` verlangt einen API-Schlüssel im Header und außer auf localhost HTTPS. Gespeichert wird nur der Hash; wird ein Admin entfernt, sind auch dessen Schlüssel gesperrt.
- `preview.php` zeigt den unveröffentlichten Stand ohne Login, aber nur mit einem Token, das 15 Minuten gilt. Es ist mit dem API-Schlüssel signiert, der es angefordert hat, und verfällt mit dessen Widerruf.
- Uploads werden nach Endung und MIME-Typ geprüft.
- `.htaccess`-Dateien sperren `backend/data/`, `backend/logs/`, JSON-Dateien und interne PHP-Verzeichnisse.
- `SecurityHelper` warnt im Login und Editor bei aktivem `DEBUG_MODE`, fehlendem HTTPS oder sichtbaren PHP-Fehlern.

## Weitere Dokumentation

- [API-Referenz](api.md)
- [Deployment & Wartung](deployment.md)
- [Feature-Matrix](feature-matrix.md)
- [Tests](../../tests/README.md)
