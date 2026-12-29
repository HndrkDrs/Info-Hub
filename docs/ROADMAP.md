# Roadmap - Info-Hub

> Ideen für die Weiterentwicklung, ohne feste Reihenfolge. Was bereits existiert, steht in der [Feature-Matrix](dev/feature-matrix.md).

## Kachel-Typen

- [ ] **Video**: YouTube/Vimeo mit Vorschaubild
- [ ] **Termin**: Datum, Uhrzeit, Ort (Schema.org-kompatibel)
- [ ] **Galerie**: mehrere Bilder mit Slideshow
- [ ] **Karte**: Standort über OpenStreetMap oder Google Maps
- [ ] **Wetter**: für Outdoor-Veranstaltungen
- [ ] **RSS**: automatisch aktualisierte News

## Editor

- [ ] Undo/Redo über die letzte Veröffentlichung hinaus
- [ ] Mehrere Kacheln gleichzeitig bearbeiten
- [ ] Vorlagen aus mehreren Kacheln
- [ ] Kacheln zwischen Installationen kopieren

## Struktur und Layout

- [x] **Multipage-Modus (simulierte Unterseiten)**: umgesetzt, siehe [Architektur](dev/architecture.md#unterseiten)
- [ ] Unterseiten ausbauen: eigenes Titelbild, SEO-Angaben oder echte HTML-Dateien je Seite, mehrere Menüs
- [ ] **Feineres Positionierungssystem**: Ablösung des festen 4-Spalten-Rasters (heute 4 → 2 → 1 Spalten, Größen small/medium/large/full)
  - Feineres Raster (z.B. 12 Spalten) oder Flexbox-basiert
  - Kacheln einzeln mittig setzen können, ohne leere Platzhalter-Kacheln links und rechts
  - Eine mittig gesetzte Kachel bleibt auch auf schmaleren Bildschirmen mittig und allein in ihrer Zeile, statt umzubrechen
  - Bestehende Größen müssen automatisch ins neue Raster übersetzt werden, damit vorhandene Installationen unverändert aussehen

## Design

- [ ] Dark Mode
- [ ] Farbpaletten als Vorlagen
- [ ] Eigenes CSS
- [ ] Header-Varianten
- [ ] Schriftauswahl (z.B. Google Fonts, lokal eingebunden)

## Technik

- [ ] Audit-Log: wer hat wann was geändert
- [x] API-Keys für externe Integrationen, bisher nur für die MCP-Schnittstelle
- [ ] Webhooks bei Änderungen
- [ ] Bilder beim Upload automatisch verkleinern
- [ ] PWA, Sitemap, OpenGraph-Vorschaubilder

## Integration

- [ ] ChurchTools, z.B. Termine importieren
- [ ] Newsletter-Anbindung
- [ ] Einfache, DSGVO-konforme Statistiken und Download-Zähler
- [x] **MCP-Schnittstelle für KI-Assistenten**: umgesetzt, siehe [Architektur](dev/architecture.md#mcp-schnittstelle)
- [ ] MCP ausbauen: Einstellungen ändern, Bilder per Adresse übernehmen, Schlüssel ohne Recht zum Veröffentlichen

Ideen gern als Issue mit dem Label `enhancement` einreichen.
