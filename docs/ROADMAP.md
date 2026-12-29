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

- [ ] **Multipage-Modus (simulierte Unterseiten)**: Look & Feel einer mehrseitigen Website, technisch weiterhin eine einzige generierte HTML-Datei
  - Neue Seite wird im Editor angelegt wie ein Abschnitt; innerhalb der Seite lassen sich alle Kacheln wie gewohnt verschachteln, auch Seiten in Seiten
  - Darstellung als Fullscreen-Modal unterhalb der Kopfleiste, ergänzt um eine einfache Menüführung (Navigation/Zurück)
  - Eigene URL pro Unterseite per Hash (z.B. `#/anmeldung`), damit Browser-Zurück, Teilen und Lesezeichen funktionieren
  - Verlinkung: eigene Kachel „Seiten-Link“ mit Auswahl der Unterseite; zusätzlich Unterseiten als Ziel in Bild- und Link-Kacheln wählbar
  - Offen: Bedienung im Editor, Zeitsteuerung/Sichtbarkeit ganzer Seiten, SEO der Unterseiten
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
- [ ] API-Keys für externe Integrationen
- [ ] Webhooks bei Änderungen
- [ ] Bilder beim Upload automatisch verkleinern
- [ ] PWA, Sitemap, OpenGraph-Vorschaubilder

## Integration

- [ ] ChurchTools, z.B. Termine importieren
- [ ] Newsletter-Anbindung
- [ ] Einfache, DSGVO-konforme Statistiken und Download-Zähler
- [ ] **MCP-Schnittstelle für KI-Assistenten**: Eine KI (z.B. Claude) kann auf einer bestehenden Installation Inhalte direkt anlegen, ändern und anpassen
  - Grundlage ist die vorhandene JSON-API (`backend/api/endpoints.php`), die bereits alles abdeckt: Kacheln laden/speichern/löschen, Positionen, Uploads, Settings, Generieren
  - **Hürde:** Die API setzt heute Session-Login (Email-Code) und CSRF-Token voraus, beides ist für eine KI ungeeignet
  - **Baustein 1, API-Schlüssel:** Im Admin-Bereich erzeugen und widerrufen; Zugriff per `Authorization: Bearer` statt Session/CSRF (deckt die Idee „API-Keys“ oben mit ab)
  - **Baustein 2, MCP-Endpunkt:** Zusätzliche PHP-Datei im Backend (Streamable HTTP), die die API-Actions als MCP-Tools anbietet, z.B. `list_tiles`, `save_tile`, `delete_tile`, `update_positions`, `upload_image`, `get_settings`, `publish`; dadurch als Connector in Claude eintragbar, ohne lokalen Zusatzserver
  - **Baustein 3, Kachel-Schemas:** Felder der Kachel-Typen aus den Metadaten der Kachel-Klassen (`TileBase::getFieldMeta()`) als Tool-Beschreibung ausliefern, damit die KI weiß, was jeder Typ braucht
  - **Baustein 4, Absicherung:** Vor jeder KI-Änderung automatisch ein Backup (bestehender BackupService), Änderungen zuerst nur in der Vorschau, Live-Schaltung nur über einen eigenen `publish`-Aufruf; Änderungen im Log mit Schlüsselname vermerken
  - Geschätzter Aufwand: ein bis zwei Abende

Ideen gern als Issue mit dem Label `enhancement` einreichen.
