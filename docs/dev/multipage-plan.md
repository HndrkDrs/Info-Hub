# Umsetzungsplan: Multipage-Modus

> Status: umgesetzt. Dieser Plan bleibt als Begründung der Entscheidungen erhalten; der aktuelle Stand steht in der [Architektur](architecture.md#unterseiten) und der [API-Referenz](api.md#seiten-actions).

Info-Hub bekommt Unterseiten. Für Besucher wirkt es wie eine mehrseitige Website mit Menü, technisch bleibt es eine einzige generierte `index.html`.

## Festgelegt

| Thema | Entscheidung |
|---|---|
| Seite | Eigenes Objekt mit eigenen Einstellungen, keine Kachel |
| Seitenlink | Kachel, die auf eine beliebige Unterseite verweist. Mehrere Links auf dieselbe Seite sind möglich |
| Editor | Zeigt immer genau eine Seite, Wechsel über Pfad und Seiten-Panel |
| Menü | Genau eines. Pro Seite: „Taucht im Menü auf“ |
| Menüposition | Einmal für die ganze Website: unter dem Titelbild (Standard) oder darüber |
| Baum pflegen | Drag & Drop im Seiten-Panel und Feld „Übergeordnete Seite“ |
| Titelbild | Nur auf der Startseite. Unterseiten zeigen eine schmale Leiste mit Website-Titel und Menü, darunter den Seitentitel |
| Seite löschen | Rückfrage: Inhalt zur übergeordneten Seite verschieben oder mitlöschen |

**Nicht Teil dieses Plans:** mehrere Menüs, Menü in der Fußzeile, eigenes Titelbild pro Seite, SEO pro Unterseite, echte HTML-Dateien pro Seite, das feinere Raster.

## Anforderungen

Jede Anforderung hat einen Nachweis. „Browser“ meint einen automatischen Test im Headless-Browser wie `v2-browser-boot-smoke`.

| ID | Anforderung | Nachweis | Phase |
|---|---|---|---|
| R1 | Ohne angelegte Seiten bleibt die Ausgabe gleich: kein Menü, kein Seiten-Script, gleiches `<body>`-Markup. Neu ist höchstens CSS/JS neuer Kachel-Typen | `multipage-render`: Vergleich mit gespeicherter Referenz | 2 |
| R2 | Kacheln ohne Seitenangabe gehören zur Startseite. Es gibt keine Migration | `page-service`, `multipage-render` | 1 |
| R3 | Seiten lassen sich beliebig tief verschachteln, Kreise werden abgelehnt | `page-service` | 1 |
| R4 | Jede Seite hat eine eindeutige Adresse `#/slug`. Umbenennen oder Verschieben der Seite ändert sie nicht | `page-service` | 1 |
| R5 | Backups enthalten die Seiten. Ein Restore eines Backups ohne Seiten entfernt auch die aktuellen | `backup-service` | 1 |
| R6 | Direktaufruf, Zurück, Vorwärts und Neuladen zeigen die richtige Seite | `multipage-browser` | 2 |
| R7 | Das Menü zeigt nur Seiten mit Menü-Haken. Fehlt die übergeordnete Seite im Menü, rückt der Eintrag eine Ebene hoch | `multipage-render` | 2 |
| R8 | Ausgeblendete Seiten und alles darunter werden nicht exportiert. Zeitgesteuerte Seiten verschwinden samt Unterseiten aus Menü und Seitenlinks | `multipage-render`, `multipage-browser` | 2, 4 |
| R9 | Im Editor wirken Einfügen, Sortieren und Löschen nur auf die geöffnete Seite | `multipage-editor-browser` | 3 |
| R10 | Beim Löschen einer Seite geht ohne ausdrückliche Wahl kein Inhalt verloren | `page-endpoints` | 1, 3 |
| R11 | Seitenlinks ohne gültiges Ziel werden nicht veröffentlicht und im Editor markiert | `multipage-render` | 4 |
| R12 | Kacheln und ganze Abschnitte lassen sich auf andere Seiten verschieben | `page-endpoints`, `multipage-editor-browser` | 5 |
| R13 | Menü und Seitenbaum sind per Tastatur und auf dem Handy bedienbar | `multipage-browser`, manuelle Checkliste | 2, 5 |

## Datenmodell

### Neue Datei `backend/data/pages.json`

```json
[
  {
    "id": "page_1767000000_a1b2c3d4",
    "title": "Anmeldung zur Sommerfreizeit",
    "menuTitle": "Anmeldung",
    "slug": "anmeldung",
    "parentId": null,
    "position": 10,
    "inMenu": true,
    "visible": true,
    "visibilitySchedule": {},
    "created": "2026-12-29T22:00:00+01:00",
    "updated": "2026-12-29T22:00:00+01:00"
  }
]
```

- Die **Startseite** steht nicht in der Datei. Sie ist immer da und hat die Seitenangabe `null`.
- `parentId: null` heißt oberste Ebene. `position` gilt unter Geschwistern und bestimmt auch die Reihenfolge im Menü.
- `slug` ist auf der ganzen Website eindeutig und flach (`#/anmeldung`, nicht `#/sommerfreizeit/anmeldung`). Dadurch überstehen geteilte Links jede Umsortierung.
- Der Slug entsteht einmalig aus dem Titel: `Über uns & Anfahrt` → `ueber-uns-anfahrt`. Ist er vergeben, folgt `-2`. Bleibt nichts übrig (z.B. nur Emojis), wird es `seite`. Von Hand eingetragene Duplikate werden mit Meldung abgelehnt.

### Kacheln

`tiles.json` bekommt ein optionales Feld `pageId`. Fehlt es oder ist es `null`, liegt die Kachel auf der Startseite.

- `position` zählt nur innerhalb der eigenen Seite. Die globale Sortierung bleibt, weil Filtern die Reihenfolge erhält.
- Fehlt `pageId` beim Update einer Kachel, behält der Server den gespeicherten Wert. Sonst würde ein noch offener alter Editor-Tab Kacheln auf die Startseite schieben.
- Eine unbekannte `pageId` lehnt `save_tile` ab. Steht sie trotzdem in der Datei, wird die Kachel nicht veröffentlicht und eine Warnung geloggt.

### Settings

`site.menuPosition`: `below` (Standard) oder `above`.

## API

| Action | Methode | Parameter | Antwort |
|---|---|---|---|
| `get_pages` | GET | – | `pages` |
| `save_page` | POST | `page` | `page`, `pages` |
| `update_page_tree` | POST | `pages: [{id, parentId, position}]` | `pages` |
| `delete_page` | POST | `id`, `mode: move\|delete` | `pages`, `movedTiles`, `deletedTiles`, `deletedPages` |
| `move_tiles` | POST | `ids`, `pageId` | `tiles` |
| `render_canvas_layout` | GET | neu: `page` (optional) | zusätzlich `pageId`, `navHtml` |

- `get_pages` kommt in `$readActions` in `endpoints.php`, alle anderen neuen Actions verlangen POST und CSRF-Token.
- `delete_page` ohne gültigen `mode` wird abgelehnt, sobald die Seite Kacheln oder Unterseiten hat (R10).
- `update_page_tree` prüft den gesamten Baum vor dem Schreiben. Bei einem Kreis ändert sich nichts.
- `render_canvas_layout` mit unbekannter Seite antwortet mit 404, ohne `page` liefert es die Startseite. `RenderContract::CANVAS_SECTION_KEYS` bleibt unverändert.

## Phase 1: Datenmodell, API, Backup

Für Nutzer noch nicht sichtbar.

**Dateien**
- Neu: `backend/core/PageService.php` für Lesen, Speichern, Baum, Slugs und Löschen.
- Neu: `backend/api/actions/PageApiActions.php`, eingetragen in `endpoints.php`.
- `AppContainer` und `ApiContext`: `pageService()`.
- `TileService`: `pageId` prüfen und erhalten, dazu `getTilesForPage()`, `moveTiles()` und `deleteTilesOfPages()`.
- `BackupService`: `pages.json` sichern, beschreiben und wiederherstellen.

**Verhalten**
- `PageService` kennt nur `pages.json`. `TileService` bekommt ihn im Konstruktor, um Seitenangaben zu prüfen. `deletePage()` erhält den `TileService` als Parameter, so entsteht keine Kreisabhängigkeit.
- Löschen mit `move`: Kacheln kommen ans Ende der übergeordneten Seite, direkte Unterseiten rücken eine Ebene hoch.
- Löschen mit `delete`: Seite, alle Unterseiten und deren Kacheln werden entfernt.
- Beide Wege schreiben zuerst `tiles.json`, dann `pages.json`. Bricht es dazwischen ab, bleibt eine leere Seite übrig und keine unsichtbaren Kacheln.
- Restore von Editor-Daten: Enthält das Backup Kacheln, aber keine Seiten, wird `pages.json` geleert. Das gilt für alle Backups aus der Zeit vor diesem Feature.

**Tests:** neu `page-service`, `page-endpoints`; erweitert `backup-service`, `tile-crud-endpoints`, `api-request-guards`.

**Fertig, wenn** R2 bis R5 und der Serverteil von R10 belegt sind.

## Phase 2: Veröffentlichte Seite

**Dateien**
- `GeneratorService`: pro Seite ein Block, dazu Menü und Seitenkopf.
- Neu: `assets/js/public/pages.js`, `assets/css/shared/site-nav.css`. Eingebettet nur, wenn es Seiten gibt.
- `assets/css/shared/narrow.css`, `assets/js/public/page.js`, `SettingsService` (`menuPosition`).

**Aufbau, sobald es mindestens eine Seite gibt**

```html
<header class="site-header">…</header>
<nav class="site-nav">…</nav>            <!-- bei "above" vor dem Header -->
<main>
  <div class="site-page page-sections is-active" data-page-id="">…</div>
  <div class="site-page page-sections" data-page-id="page_…" data-page-slug="anmeldung">
    <nav class="site-page__path">Start › Sommerfreizeit</nav>
    <h1 class="site-page__title" tabindex="-1">Anmeldung</h1>
    …
  </div>
</main>
```

**Menü**
- „Start“ ist immer der erste Eintrag. Unterseiten klappen auf, auf dem Handy liegt alles hinter einem ☰-Knopf.
- Aufklappen geht mit Maus, Tastatur und Touch, `Esc` schließt. Der aktive Eintrag trägt `aria-current="page"`.
- Hat keine Seite den Menü-Haken, fehlt das Menü auf der Startseite. Unterseiten zeigen trotzdem die schmale Leiste mit dem Website-Titel als Link zum Start.
- Bei `?embedded=true` verschwinden Header und Menü. Der Pfad über dem Seitentitel bleibt als Weg zurück.

**Seitenwechsel (`pages.js`)**
- Reagiert nur auf Adressen, die mit `#/` beginnen. Eine unbekannte Adresse führt zur Startseite.
- Setzt Fenstertitel und Fokus auf den Seitentitel. Ein neuer Aufruf beginnt oben, Zurück stellt die Scrollposition wieder her.
- Schließt beim Wechsel offene Lightbox- und Iframe-Fenster.

**Fallstricke im bestehenden Code**

| Stelle | Problem | Lösung |
|---|---|---|
| `scheduled-visibility.js` | Setzt `style.display` und würde inaktive Seiten einblenden | Seiten nutzen eigene Attribute (`data-page-show-from`, `data-page-show-until`), `pages.js` wertet sie aus |
| `narrow.css` | `overflow: hidden` am Hintergrund verhindert ein mitlaufendes Menü | Mit Seiten `overflow: clip` verwenden, `hidden` als Rückfallwert |
| `page.js`, Parallax | Misst in ausgeblendeten Seiten die Höhe 0 | Nach dem Wechsel neu messen, dafür ein `resize`-Ereignis auslösen |
| `page.js`, Ersatzfarben | Lädt Hintergrundbilder aller Abschnitte sofort | Erst beim ersten Anzeigen einer Seite ausführen |
| `BackupService::getPreviewHtml()` | Das `<base>`-Element lenkt `#/…`-Links aus der Vorschau heraus | `pages.js` fängt Klicks ab und setzt `location.hash` selbst |
| `legal-modal.js` | Nutzt ebenfalls die Browser-Historie | Behält den Hash bereits bei. Per Test absichern: Impressum auf einer Unterseite öffnen und schließen |

Ohne JavaScript erscheinen alle Seiten untereinander. Dafür blendet das CSS inaktive Seiten nur unter `html.js` aus.

**Tests:** neu `multipage-render`, `multipage-browser`. Die Referenz für R1 wird vor der ersten Änderung am Generator erzeugt.

**Fertig, wenn** R1, R6, R7 und der Seiten- und Menüteil von R8 belegt sind.

## Phase 3: Seiten im Editor

**Dateien**
- Neu: `assets/js/v2/pages.js`, eingetragen in `$v2Modules` in `backend/v2/editor.php`.
- `state.js`, `canvas.js`, `insert.js`, `api-client.js`, `settings.js`, `editor.php`, `editor-v2.css`.

**Oberfläche**
- Unter der Toolbar steht der Pfad, z.B. `Start › Sommerfreizeit › Anmeldung`, daneben „Seiten ▾“ mit Seitenbaum und „+ Seite“.
- Der Dialog „Seite“ enthält Titel, Menüname, Adresse, „Taucht im Menü auf“, übergeordnete Seite, Sichtbarkeit und Zeitsteuerung. Beim Ändern der Adresse warnt er, dass geteilte Links ungültig werden.
- Der Löschdialog nennt die Zahl der betroffenen Kacheln und Unterseiten. „Verschieben“ ist die vorausgewählte Antwort.
- Der Canvas zeigt Menü und Seitenkopf wie die echte Seite. Ein Klick auf einen Menüeintrag öffnet die Seite im Editor.
- Die geöffnete Seite steht als `editor.php?page=<id>` in der Adresse und bleibt nach dem Neuladen offen. „Vorschau“ öffnet dieselbe Seite.
- In den Einstellungen beim Header kommt die Menüposition dazu.

**Umbau im State**
- `V2State.getTiles()` liefert künftig nur die Kacheln der geöffneten Seite, `getAllTiles()` alle. Einfügen und Drag & Drop rechnen mit der Reihenfolge im Canvas und stimmen dadurch ohne weitere Änderung.
- `getTileById()` sucht weiterhin in allen Kacheln.
- `createDraftTile()` in `insert.js` setzt `pageId` auf die geöffnete Seite.
- `reloadAll()` und `refreshTile()` verwerfen Antworten, deren `pageId` nicht mehr zur geöffneten Seite passt. Sonst überschreibt eine langsame Antwort nach schnellem Wechsel den Canvas.

**Tests:** neu `multipage-editor-browser`; erweitert `v2-render-smoke`, `v2-browser-boot-smoke`, `settings-endpoints`.

**Fertig, wenn** R9 und der Dialogteil von R10 belegt sind. Ab hier ist Multipage nutzbar.

## Phase 4: Seitenlink

**Dateien**
- Neu: `backend/tiles/PageLinkTile.php` und `.css` (Typ `pagelink`, Name „Seitenlink“).
- `TileBase`, `GeneratorService`, `ImageTile`, `edit-modal.js`, `assets/js/v2/pages.js`, `assets/js/public/pages.js`.

**Verhalten**
- Felder: Zielseite (Pflicht), eigener Titel, Beschreibung, Bild, Linktext. Ohne eigenen Titel erscheint der Titel der Zielseite, auch nach deren Umbenennung.
- Neuer Feldtyp `page` im Formular: Auswahlliste mit eingerücktem Seitenbaum.
- `TileBase` bekommt `prepareData(array $data, PageService $pages): ?array`. Standard ist die unveränderte Rückgabe. `PageLinkTile` ergänzt dort Adresse und Titel des Ziels. `null` heißt: nicht veröffentlichen.
- Fehlt das Ziel oder wird es nicht exportiert, zeigt der Editor „Zielseite fehlt“, die Website lässt die Kachel weg.
- Ist das Ziel gerade durch Zeitsteuerung unsichtbar, blendet `pages.js` den Link aus. Dafür nutzt es eine eigene CSS-Klasse und nicht `style.display`.
- Die Bild-Kachel bekommt „Unterseite“ als mögliches Linkziel.
- Nach dem Anlegen einer Seite bietet der Editor an, einen Seitenlink auf der geöffneten Seite einzufügen.
- Das Seiten-Panel markiert Seiten, die weder im Menü stehen noch verlinkt sind.
- Der Löschdialog nennt auch die Seitenlinks, die ihr Ziel verlieren.

Die Link-Kachel bekommt bewusst keine Seitenauswahl, denn das wäre dasselbe wie ein Seitenlink. Die [Roadmap](../ROADMAP.md) sah das noch vor.

**Tests:** erweitert `tile-definitions`, `multipage-render`, `multipage-browser`.

**Fertig, wenn** R11 und der Rest von R8 belegt sind.

## Phase 5: Verschieben und Sortieren

**Dateien:** `context-menu.js`, `drag-drop.js`, `assets/js/v2/pages.js`, `editor-v2.css`.

**Verhalten**
- Kontextmenü einer Kachel: „Verschieben nach …“ mit Seitenbaum. Die Kachel landet am Ende der Zielseite.
- Bei einem Abschnitt wandert der Marker mit allen Kacheln bis zum nächsten Abschnitt. So lässt sich eine lange Seite schnell in Unterseiten aufteilen.
- Eine Kachel lässt sich auf die Mitte eines Seitenlinks ziehen und landet auf dessen Zielseite. Am Rand gilt weiter das normale Einsortieren.
- Im Seiten-Panel sortiert Drag & Drop Reihenfolge und Ebene. Eine Seite kann nicht in sich selbst gezogen werden.
- Für Handy und Tastatur gibt es „Nach oben“ und „Nach unten“, die Ebene ändert das Feld „Übergeordnete Seite“. Das native Drag & Drop funktioniert auf Touch-Geräten nicht zuverlässig.

**Tests:** erweitert `page-endpoints`, `multipage-editor-browser`.

**Fertig, wenn** R12 und R13 belegt sind.

## Phase 6: Dokumentation und Abnahme

- `architecture.md`, `api.md`, `feature-matrix.md`, `deployment.md`, `tests/README.md` und die Benutzerdoku in `docs/user/` anpassen, Idee in der Roadmap abhaken.
- Neue Checkliste `tests/e2e/multipage-flow.md`: Seite anlegen, verschachteln, verlinken, veröffentlichen, auf einem echten Handy durchklicken, wiederherstellen.
- Eine Kopie echter Daten ohne Seiten vor und nach dem Update veröffentlichen und vergleichen.

## Prüfen

Nach jeder Phase:

```bash
php tests/run.php --suite=pages   # neue Suite für alle Multipage-Tests
php tests/run.php                 # vollständiger Lauf
```

Neue Tests werden in `tests/manifest.php` eingetragen und zuerst fehlschlagend geschrieben. Die Editor-Tests brauchen echte Mausklicks, ein `.click()` per Script wählt Kacheln nicht aus.

## Reihenfolge und Auslieferung

Die Phasen bauen aufeinander auf, jede wird ein eigener PR. Phase 1 und 2 können ohne sichtbare Änderung auf `main`. Sinnvoll ausliefern lässt sich das Feature nach Phase 4, weil Seiten ohne Menü-Haken vorher nicht erreichbar sind.

**Rollback:** Eine ältere Version ignoriert `pages.json` und `pageId` und zeigt alle Kacheln auf einer einzigen Seite. Vor dem Zurückgehen sollte man deshalb ein Backup aus der Zeit vor den Unterseiten wiederherstellen. Das gehört in `deployment.md`.
