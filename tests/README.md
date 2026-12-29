# Test Suite

Der Einstieg fuer automatisierte und manuell registrierte Tests ist `tests/run.php`.

Struktur:

- `tests/integration/`: aktuell ausführbare PHP-Regressionen und Contract-Tests
- `tests/e2e/`: manuelle Browser-/End-to-End-Szenarien, die zentral ueber den Runner gelistet werden
- `tests/unit/`: isolierte Unit-Tests fuer reine Fach- und Helper-Logik
- `tests/manifest.php`: zentrale Registrierung aller Runner-Eintraege
- `tests/api_endpoint_test_helper.php`: gemeinsamer Helper fuer API-Tests

Beispiele:

```bash
php tests/run.php --list
php tests/run.php --suite=contracts
php tests/run.php --suite=unit
php tests/run.php --suite=render,api --format=json
php tests/run.php --test=section-render-contract
php tests/run.php --suite=e2e
```

Wrapper:

```powershell
./scripts/test.ps1 --suite=contracts
```

```bash
./scripts/test.sh --suite=contracts
```

Aktuelle Suite-Tags:

- `unit`: isolierte Tests ohne Storage-, Session-, HTTP- oder Browser-Kontext
- `smoke`: schnelle Render-/Editor-Grundchecks
- `contracts`: explizite Contract-Tests zwischen Generator, API und V2-Editor
- `integration`: mehrteilige Service-/Workflow-Tests
- `render`: HTML-/CSS-/Canvas-Renderpfade
- `api`: API-Endpunkte und deren Verträge
- `editor`: Editor-spezifische Regressionen
- `backup`: Backup-/Restore-Workflows
- `frontend`: JS-/CSS-Asset-Struktur
- `browser`: headless Browser-Smoke-Checks fuer echte Asset- und Modul-Ladepfade
- `layout`: Layout-Varianten wie Narrow
- `auth`: Login-/Code-/Session-Vertraege des AuthService
- `upload`: Upload-Validierung sowie Media-List/Delete-Vertraege
- `settings`: SettingsService- und Settings-Endpoint-Vertraege
- `crud`: Tile-CRUD-Endpunkte gegen TileService
- `mcp`: API-Schluessel und MCP-Schnittstelle fuer KI-Assistenten
- `pages`: Unterseiten von Datenmodell und API bis Website und Editor
- `service`: Service-zentrierte Vertraege ohne UI/Browser
- `manual`: nicht automatisierte, aber zentral registrierte Browser-/E2E-Checks
- `e2e`: manuelle End-to-End-Szenarien aus der Browser- und Publish-Perspektive

Die Suite-Gruppierung wird in `tests/manifest.php` gepflegt.

## Sandbox: Tests beruehren keine echten Daten

Jeder Test laeuft gegen einen eigenen, leeren Laufzeitzustand (`index.html`, `backend/{data,media,archive,logs}`) in einem Temp-Verzeichnis, gestartet mit den `*.example.json`-Daten:

- `tests/run.php` legt pro Test eine Sandbox an und entfernt sie danach.
- Integrationstests rufen `TestSandbox::ensure()` auf (`tests/sandbox.php`) und sind damit auch bei direktem Aufruf (`php tests/integration/test_x.php`) isoliert.
- Die Umschaltung erfolgt ueber `INFOHUB_RUNTIME_ROOT` und `backend/core/RuntimePaths.php`; sie greift nur in CLI-Prozessen, nie bei Web-Requests.
- Als Sicherung vergleicht der Runner vor und nach jedem Test den echten Zustand und markiert den Test als fehlgeschlagen, falls sich etwas geaendert hat.

Neue Integrationstests muessen deshalb `TestSandbox::ensure()` aufrufen und Pfade ueber `RuntimePaths` bilden. Die Sandbox laedt auch den Autoloader; Unit-Tests binden `backend/core/autoload.php` selbst ein.

## Wann ein Test als bestanden gilt

Exit-Code 0 **und** die Abschlussmeldung `ALL CHECKS PASSED` (bzw. `ALL TESTS PASSED`). Ein vorzeitiges `exit()`, auch im getesteten Code, zaehlt damit als Fehlschlag.

Der Browser-Smoke-Test `v2-browser-boot-smoke` startet einen eigenen PHP Built-in Server (erbt die Sandbox) und einen Headless-Browser gegen eine lokale Harness-Seite und prueft den V2-Modul-Bootpfad inklusive Cachebuster-URLs. Falls Edge/Chrome nicht an den ueblichen Pfaden liegt, kann der Browser ueber `INFO_HUB_BROWSER_BIN` gesetzt werden.

Die Multipage-Browser-Tests starten ihren Server auf festen Ports. Verschiedene Tests duerfen gleichzeitig laufen, derselbe Test aber nicht zweimal.

Manuelle E2E-Szenarien werden ueber denselben Runner mit `--suite=e2e` ausgegeben. Der Runner fuehrt diese nicht automatisch aus, sondern listet die zu pruefenden Schritte aus `tests/e2e/*.md`.