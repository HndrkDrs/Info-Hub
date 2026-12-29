# Hinweise für KI-Agenten - Info-Hub

Info-Hub ist ein dateibasiertes CMS: Redakteure bearbeiten Kacheln im Editor, der Server erzeugt daraus eine statische `index.html`. Es ist produktiv im Einsatz, mehrere Installationen laufen mit echten Daten.

**Stack:** PHP 8.0+, Vanilla JavaScript (ES-Module), CSS. Kein Framework, kein Composer, kein Build-Schritt, keine Datenbank. Code-Kommentare, UI-Texte und Doku sind deutsch.

Lies vor größeren Änderungen [docs/dev/architecture.md](../docs/dev/architecture.md). API: [docs/dev/api.md](../docs/dev/api.md).

## Wo was liegt

| Pfad | Inhalt |
|---|---|
| `backend/bootstrap.php`, `backend/core/AppContainer.php` | gemeinsamer Einstieg, Services pro Request |
| `backend/core/autoload.php` | lädt Klassen nach Dateiname; kein `require_once` für Klassen |
| `backend/api/endpoints.php` | Dispatcher: Auth, POST/CSRF, Action-Auswahl |
| `backend/api/actions/*ApiActions.php` | Actions nach Thema |
| `backend/core/` | Services (Fachlogik) |
| `backend/tiles/XyzTile.php` (+ `.css`/`.js`) | ein Kachel-Typ pro Klasse |
| `backend/v2/editor.php`, `assets/js/v2/` | Editor |
| `assets/css/shared/` | Styles der Seite, auch im Editor-Canvas |
| `assets/js/public/`, `assets/css/public/` | Scripts/Styles der veröffentlichten Seite, werden in `index.html` eingebettet |
| `backend/data/`, `media/`, `archive/`, `logs/` | Laufzeitdaten, nicht im Repository |
| `tests/` | Runner, Manifest, Sandbox, Tests |

## Regeln

1. **Fachlogik gehört in Services.** Action-Gruppen lesen Parameter, rufen einen Service auf und antworten über `ApiResponder`. Entry-Points holen Services aus dem `AppContainer`.
2. **Laufzeitpfade nur über `RuntimePaths`** (Daten, Medien, Archiv, Logs, `index.html`), JSON nur über `StorageService`. Sonst greifen die Tests auf echte Daten zu.
3. **Neue API-Action:** in die passende Action-Gruppe. Sie ist automatisch schreibend (POST + CSRF); nur rein lesende Actions kommen in `$readActions` in `endpoints.php`. Antworten über `success()`, `result()` oder `json()`; Fehler haben immer `success: false` und einen lesbaren `error`-Text.
4. **Frontend:** `api-client.js` gibt jede JSON-Antwort zurück, auch bei 4xx/5xx. Aufrufer prüfen `result.success` und zeigen `result.error` an; jeder Aufruf braucht einen Fehlerzweig. Neue Editor-Module in `$v2Modules` (`backend/v2/editor.php`) eintragen, sonst fehlen sie in der Import-Map und werden doppelt geladen.
5. **Kacheln** rendern ihr HTML serverseitig in `render()`. Der Editor zeigt dieselben Fragmente, es gibt keinen zweiten Renderer in JS. Ändern sich Felder der Render-Payloads, `RenderContract` und die Contract-Tests anpassen.
6. **Sicherheit:** Ausgaben mit `htmlspecialchars()` escapen, Uploads nur über `UploadService`, Medienpfade aus Requests über `MediaPathHelper` prüfen.
7. **Zugänge** liegen in `auth.json`, nie in `settings.json`, Backups oder Editor-Antworten.
8. **Bestehende Installationen nicht brechen.** Datenformate rückwärtskompatibel lesen und alte Formate migrieren (Beispiel: `AuthService` übernimmt `settings.json`-`auth` nach `auth.json`). Migrationen nicht entfernen.
9. **Limits und Zeiten** sind Konstanten in `config.php`. Neue Konstanten auch in `config.example.php` mit Kommentar eintragen und im Code einen Default vorsehen, weil ältere `config.php` sie nicht kennen.
10. **Logging** über `LogService::info|warning|error|debug($module, $message, $context)`. Login-Codes nur im `DEBUG_MODE` loggen.

## Neuer Kachel-Typ

`backend/tiles/XyzTile.php` von `TileBase` erben lassen und `getName()`, `getDescription()`, `validate()`, `render()` sowie `getFieldMeta()` implementieren. `TileRegistry` findet die Klasse automatisch, Typ = `xyz`. Icon, Startwerte, Layout-Verhalten und bedingte Formularfelder (`visibleWhen`, `panel`) sind ebenfalls Metadaten der Klasse, siehe `TileBase`. Optional `XyzTile.css`/`.js` daneben. Typ-Listen oder `type === '...'`-Abfragen gehören nicht in Editor-JS oder Services (einzige bestehende Ausnahme: die Abschnitts-Logik für `section`).

## Tests

```bash
php tests/run.php                 # alles
php tests/run.php --suite=unit    # schnell
php tests/run.php --test=<id>     # einzeln
```

- Jeder Test läuft in einer Sandbox (`INFOHUB_RUNTIME_ROOT`); der Runner schlägt fehl, wenn echte Daten verändert werden.
- Neue Integrationstests: `require_once dirname(__DIR__) . '/sandbox.php'; TestSandbox::ensure();` und in `tests/manifest.php` registrieren.
- Ein Test endet mit der Meldung `ALL CHECKS PASSED` und `exit(0)`, bei Fehlern mit `exit(1)`. Exit-Code 0 ohne diese Meldung wertet der Runner als vorzeitigen Abbruch.
- Gebraucht wird ein PHP mit `php.ini` und den Erweiterungen `fileinfo`, `zip`, `gd`, `mbstring`.

## Doku

Nur aktualisieren, was sich wirklich ändert, und kurz halten:

- neues oder entferntes Feature → `docs/dev/feature-matrix.md`
- Architektur oder Erweiterungspunkte → `docs/dev/architecture.md`
- API → `docs/dev/api.md`
- Installation, Konfiguration, Betrieb → `README.md`, `docs/dev/deployment.md`
- Bedienung → `docs/user/guide.md`

`docs/archive/` ist historisch und wird nicht gepflegt.

## Namen

PHP-Klassen und -Dateien `PascalCase` (`TileService.php`), JS-Funktionen `camelCase`, CSS-Klassen `kebab-case`, API-Actions `snake_case` (`save_tile`), Tile-Felder `camelCase`, Session-Keys `snake_case`.
