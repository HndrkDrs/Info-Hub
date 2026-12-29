# API-Referenz - Info-Hub

> Dokumentation der aktuellen Backend-Endpoints unter `backend/api/endpoints.php`.

## Übersicht

Alle API-Requests laufen über `backend/api/endpoints.php` und den Parameter `action`.

## Authentifizierung, HTTP-Methode und CSRF

Alle Actions erfordern eine gültige Session.

- Lesende Actions (unten mit `GET` markiert) sind per GET oder POST erlaubt und brauchen kein CSRF-Token.
- Alle anderen Actions verlangen `POST` **und** ein gültiges CSRF-Token. Ein GET-Aufruf wird mit `405` abgelehnt, damit sich z.B. `generate` nicht per Link auslösen lässt.

Mögliche Übergabeformen:

```json
{
  "csrf_token": "abc123...",
  "tile": { "type": "infobox" }
}
```

oder als Header:

```text
X-CSRF-TOKEN: abc123...
```

Typische Fehlercodes:

| HTTP Status | Bedeutung |
|-------------|-----------|
| 401 | Nicht authentifiziert |
| 403 | Ungültiges CSRF-Token |
| 405 | Schreibende Action ohne POST |
| 400 | Ungültige Anfrage / Validierungsfehler |
| 404 | Ressource nicht gefunden |
| 500 | Interner Fehler |

Fehlerantworten haben immer dieselbe Form; `error` ist garantiert ein lesbarer Text, `errors` (Validierung) und `message` (Service-Meldung) kommen optional dazu:

```json
{ "success": false, "error": "Titel ist erforderlich", "errors": ["Titel ist erforderlich"] }
```

Der Editor-Client (`assets/js/v2/api-client.js`) gibt jede JSON-Antwort zurück, auch bei 4xx/5xx; Aufrufer prüfen `success` und zeigen `error` an.

## MCP-Endpunkt

KI-Assistenten nutzen nicht diese Actions, sondern `backend/mcp.php` mit einem API-Schlüssel:

```bash
claude mcp add --transport http info-hub https://deine-domain.de/backend/mcp.php \
  --header "Authorization: Bearer ih_..."
```

Kommt der Header beim Server nicht an, geht ersatzweise `X-API-Key: ih_...`.

| Werkzeug | Wirkung |
|---|---|
| `get_settings`, `list_pages`, `list_tiles`, `get_tile_types`, `list_media` | nur lesen |
| `preview_page` | Seite der Vorschau als Bild (Computer oder Handy) und als Link, der 15 Minuten gilt |
| `save_tile`, `move_tiles`, `update_positions`, `delete_tile` | Kacheln bearbeiten |
| `save_page`, `delete_page` | Unterseiten bearbeiten |
| `upload_image` | Bild als Base64 speichern |
| `publish` | aktuellen Editor-Stand live schalten |

Parameter und erlaubte Werte liefert der Server selbst über `tools/list` und `get_tile_types`. Aufbau und Regeln: [Architektur](architecture.md#mcp-schnittstelle).

Bilder brauchen einen [eingerichteten Browser](deployment.md#vorschau-bilder-für-ki-assistenten). Die Links zeigen auf `backend/preview.php?token=...`.

## Tile- und Editor-Actions

### GET `?action=get_tiles`

Liefert alle Tiles sortiert nach Position.

### GET `?action=get_tile&id=...`

Liefert genau eine Tile.

### POST `?action=save_tile`

Speichert eine neue oder bestehende Tile. Erwartet `tile` als JSON-Objekt oder JSON-String. Das optionale Feld `pageId` legt die Seite fest; fehlt es, behält eine bestehende Tile ihre Seite und eine neue landet auf der Startseite. Eine unbekannte `pageId` wird abgelehnt.

### POST `?action=delete_tile`

Löscht eine Tile per `id`.

### POST `?action=update_positions`

Aktualisiert mehrere Positionen per `positions`-Array.

### GET `?action=get_tile_types`

Liefert alle Tile-Typen mit ihrer Editor-Beschreibung (`TileBase::getEditorDefinition()`: Name, Icon, `fieldMeta`, Startwerte, Layout). `types` und `typesWithMeta` sind identisch; `types` bleibt aus Kompatibilitätsgründen erhalten.

### GET `?action=render_all_tiles_html`

Liefert servergerenderte HTML-Fragmente aller Tiles für den V2-Canvas.
Die Antwort enthält zusätzlich `contractVersion` gemäß `RenderContract::RENDERED_TILE_VERSION`.

### GET `?action=render_canvas_layout`

Liefert die Abschnittsstruktur (`sections`) einer Seite für den V2-Canvas, dazu `pageId`, `navHtml` (Menü) und `pageHeadHtml` (Pfad und Seitentitel).
Der optionale Parameter `page` wählt die Unterseite, ohne ihn kommt die Startseite. Gibt es die Seite nicht, antwortet der Endpunkt mit `404` und `pageMissing: true`.
Die Antwort enthält zusätzlich `contractVersion` gemäß `RenderContract::CANVAS_SECTION_VERSION`.

### GET `?action=get_canvas_css`

Liefert Shared- und Tile-CSS als `text/css`.

### GET `?action=get_canvas_js`

Liefert tile-spezifisches JavaScript als `application/javascript`.

## Seiten-Actions

Die Startseite steht nicht in den Listen; ihre `pageId` bzw. `parentId` ist `null`.

### GET `?action=get_pages`

Liefert alle Unterseiten unter `pages`.

### POST `?action=save_page`

Legt eine Seite an oder ändert sie. Erwartet `page` als JSON-Objekt oder JSON-String, `title` ist Pflicht. Ohne `slug` entsteht die Adresse aus dem Titel. Antwort: `page` und `pages`.

### POST `?action=update_page_tree`

Ändert Ebene und Reihenfolge mehrerer Seiten per `pages: [{id, parentId, position}]`. Der ganze Baum wird vor dem Schreiben geprüft; entstünde ein Kreis, ändert sich nichts. Antwort: `pages`.

### POST `?action=delete_page`

Löscht eine Seite per `id`. Hat sie Kacheln oder Unterseiten, ist `mode` Pflicht:

- `move`: Kacheln und direkte Unterseiten wandern zur übergeordneten Seite.
- `delete`: Kacheln und alle Unterseiten werden mitgelöscht.

Antwort: `pages`, `movedTiles`, `deletedTiles`, `deletedPages`.

### POST `?action=move_tiles`

Verschiebt Tiles (`ids`) ans Ende der Seite `pageId`; leer bedeutet Startseite. Antwort: `tiles` mit allen Tiles.

## Settings- und Admin-Actions

### GET `?action=get_settings`

Liefert die globalen Settings für den Editor (ohne Zugangsdaten) plus die Absender-Adresse unter `system.mailFromAddress`.

### POST `?action=save_settings`

Speichert Site- und Theme-Settings. `site.menuPosition` ist `below` (Menü unter dem Titelbild, Standard) oder `above`.

### GET `?action=get_admins`

Liefert Admin-Emails und offene Einladungen.

### POST `?action=invite_admin`

Erstellt und versendet eine Admin-Einladung.

### POST `?action=remove_admin_email`

Entfernt eine Admin-Email. Self-Delete invalidiert die Session sofort. API-Schlüssel dieser Person werden mit gesperrt, ihre Zahl steht in `revokedKeys`.

### POST `?action=remove_admin_invite`

Entfernt eine offene Einladung.

### GET `?action=get_api_keys`

Liefert die API-Schlüssel unter `keys` (Name, letzte 4 Zeichen, Ersteller, zuletzt benutzt), nie den Schlüssel selbst oder seinen Hash.

### POST `?action=create_api_key`

Legt einen Schlüssel mit eindeutigem `name` an. Nur diese eine Antwort enthält ihn im Klartext (`token`).

### POST `?action=revoke_api_key`

Widerruft einen Schlüssel per `id`. Er gilt ab dem nächsten Aufruf nicht mehr.

## Upload- und Medien-Actions

### POST `?action=upload_image`

Upload eines Bildes für Tile-Medien.

### POST `?action=upload_download`

Upload einer Download-Datei.

### POST `?action=upload_header`

Upload eines Header-Bilds inklusive Placeholder-/Dimensions-Metadaten.

### POST `?action=upload_background`

Upload eines Hintergrundbilds für den Narrow-/Section-Kontext.

### POST `?action=delete_file`

Löscht eine Medien-Datei per `type` und `filename` oder alternativ per `path`.

### GET `?action=list_files&type=images|downloads|header|backgrounds`

Listet gespeicherte Medien-Dateien eines Typs.

## Backup-Actions

### GET `?action=list_backups`

Liefert alle sichtbaren Paket- und Legacy-Backups.

### GET `?action=view_backup_html&id=...`

Liefert die HTML-Vorschau eines Backups.

### GET `?action=view_backup_asset&id=...&path=...`

Liefert eine Asset-Datei aus einem Backup.

### GET `?action=export_backup&id=...`

Erstellt und streamt ein ZIP-Archiv des Backups.

### POST `?action=restore_backup`

Stellt ein Backup per `mode=editor|site|all` wieder her.

### POST `?action=quick_restore_last_publish`

Nimmt die letzte Veröffentlichung der aktuellen Session zurück.

### POST `?action=delete_backup`

Löscht ein Backup.

## Generator- und Diagnose-Actions

### POST `?action=generate`

Veröffentlicht den aktuellen Stand und erzeugt `index.html` über den Paket-Backup-/Publish-Workflow.

### GET `?action=preview`

Liefert die aktuelle Vorschau direkt als HTML.

### POST `?action=extend_session`

Setzt die Session-Zeit zurück.

### GET `?action=check_permissions`

Liefert eine Diagnose der Schreibrechte für alle Laufzeit-Verzeichnisse (data, logs, archive, media).

## Login-Flow

Der Login läuft nicht über `endpoints.php`, sondern über `backend/login.php`:

1. `POST /backend/login.php` mit `step=email` versendet einen Login-Code.
2. `POST /backend/login.php` mit `step=code` verifiziert den Code.
3. Bei Erfolg erfolgt der Redirect nach `backend/v2/editor.php`.
