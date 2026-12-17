# Roadmap - Info-Hub

> Geplante Features und Entwicklungs-Ideen

Aktueller Ist-Funktionsumfang und Editor-Paritaet stehen in [docs/dev/feature-matrix.md](dev/feature-matrix.md).
Diese Roadmap bleibt bewusst zukunftsorientiert und dokumentiert nicht den kompletten aktuellen Detailstand.

## 🎯 Aktuelle Version: v1.0 MVP

Basis-Funktionalität abgeschlossen:
- ✅ 6 Tile-Typen (Infobox, Download, Bild, Link, Iframe, Countdown)
- ✅ Contact-Tile mit Crawler-Schutz (XOR-Verschleierung)
- ✅ Visibility-Toggle & Zeitsteuerung für Tiles
- ✅ Email-Code-Authentifizierung
- ✅ CSRF-Schutz & Session-Management
- ✅ Visueller Editor mit Live-Preview
- ✅ Embedding-Optionen (URL-Parameter)
- ✅ Security-Warnungen (Debug-Mode, HTTPS)
- ✅ Responsive Design mit CSS Grid

---

## ✅ Implementierte Features

### v1.1 - Visibility & Countdown

#### ✅ Visibility-Toggle für Tiles

Ein Button zum schnellen Ein-/Ausblenden von Tiles ohne Löschung.

**Features:**
- Manuell versteckte Tiles werden **NICHT** exportiert (Badge "⛔ Nicht im Export" im Editor)
- Zeitgesteuerte Sichtbarkeit mit `showFrom` / `showUntil` (wird exportiert, clientseitig gesteuert)
- Security-Warnung im Editor für zeitgesteuerte Inhalte

#### ✅ Countdown-Tile

Zählt Tage/Stunden bis zu einem Datum herunter.

**Features:**
- 4 Anzeigemodi: Dynamisch, nur Tage, nur Stunden, Timer (DD:HH:MM:SS)
- Ablauftext konfigurierbar
- Option: nach Ablauf automatisch ausblenden

---

### v1.2 - Scheduled Visibility & Contact-Tile

#### ✅ Scheduled Visibility

Tiles können zeitgesteuert ein-/ausgeblendet werden.

**Implementation:**
```json
{
  "visibilitySchedule": {
    "showFrom": "2026-01-20T00:00:00",
    "showUntil": "2026-02-28T23:59:59"
  }
}
```

**Use-Case: Countdown + Anmeldung**
1. **Countdown-Tile**: Zeigt "Anmeldung startet in X Tagen" → `showUntil: "2026-01-20"`
2. **Iframe-Tile**: Anmeldeformular → `showFrom: "2026-01-20"`

→ Countdown zählt runter, wird am Stichtag unsichtbar, Formular erscheint automatisch.

#### ✅ Contact-Tile

Kontaktdaten mit Crawler-Schutz anzeigen.

**Felder:**
- `name` - Name der Person
- `role` - Funktion/Rolle
- `image` - Profilbild (optional, rund mit Akzent-Rahmen)
- `email` - Email (XOR+Base64 verschleiert)
- `phone` - Telefon (XOR+Base64 verschleiert)
- `showEmailButton` - "Email anzeigen" Button
- `showPhoneButton` - "Telefon anzeigen" Button

**Anti-Spam:** Kontaktdaten erst bei Klick clientseitig entschlüsselt. Ohne JavaScript keine lesbaren Daten im HTML.

---

## 💡 Weitere Ideen

> Die folgenden Ideen sind Vorschläge für zukünftige Entwicklung.
> Priorisierung und Umsetzung nach Bedarf.

### Tile-Typen

- [ ] **Video-Tile** - YouTube/Vimeo Einbettung mit Preview-Bild
- [ ] **Event-Tile** - Termine mit Datum, Uhrzeit, Ort (Schema.org kompatibel)
- [ ] **Gallery-Tile** - Mehrere Bilder mit Slideshow
- [ ] **Accordion-Tile** - FAQ-Style aufklappbare Bereiche
- [ ] **Quote-Tile** - Bibelverse/Zitate mit stilisierter Darstellung
- [ ] **Map-Tile** - Standort-Karte (OpenStreetMap oder Google Maps)
- [ ] **Weather-Tile** - Wetter-Widget für Outdoor-Events
- [ ] **RSS-Tile** - Automatisch aktualisierte News-Feeds

### Editor-Features

- [ ] **Drag & Drop Sortierung** - Tiles per Drag verschieben
- [ ] **Bulk-Actions** - Mehrere Tiles gleichzeitig bearbeiten
- [ ] **Undo/Redo** - Änderungen rückgängig machen
- [ ] **Keyboard Shortcuts** - Schnellere Bedienung
- [ ] **Tile-Templates** - Vorgefertigte Tile-Kombinationen
- [ ] **Copy/Paste zwischen Instanzen** - Tiles zwischen Info-Hubs kopieren

### Struktur & Layout

- [ ] **Multipage-Modus (simulierte Unterseiten)** - Look & Feel einer mehrseitigen Website, technisch weiterhin eine einzige generierte HTML-Datei
  - Neue Seite wird im Editor angelegt wie ein Abschnitt (Section-Tile); innerhalb der Seite lassen sich alle Tiles wie gewohnt verschachteln, auch Seiten in Seiten
  - Darstellung als Fullscreen-Modal unterhalb der Kopfleiste, ergänzt um eine einfache Menüführung (Navigation/Zurück)
  - Eigene URL pro Unterseite per Hash (z. B. `#/anmeldung`), damit Browser-Zurück, Teilen und Lesezeichen funktionieren
  - Verlinkung: eigene Kachel „Seiten-Link“ mit Auswahl der Unterseite; zusätzlich Unterseiten als Ziel in Bild- und Link-Tiles wählbar
  - Passt zum Konzept „eine Datei, ein Renderer“; offen: Umgang mit Zeitsteuerung/Visibility ganzer Seiten und SEO der Unterseiten
- [ ] **Feineres Positionierungssystem** - Ablösung des festen 4-Spalten-Rasters (heute 4 → 2 → 1 Spalten, Größen small/medium/large/full)
  - Feineres Raster (z. B. 12 Spalten) oder Flexbox-basiert
  - Kacheln einzeln mittig setzen können, ohne leere Platzhalter-Kacheln links und rechts
  - Eine mittig gesetzte Kachel bleibt auch auf schmaleren Bildschirmen mittig und allein in ihrer Zeile, statt umzubrechen
  - Bestehende Größen (small/medium/large/full) müssen automatisch ins neue Raster übersetzt werden, damit vorhandene Installationen unverändert aussehen

### Design & Theming

- [ ] **Dark Mode** - Dunkles Farbschema
- [ ] **Theme-Presets** - Vorgefertigte Farbpaletten
- [ ] **Custom CSS** - Eigene CSS-Regeln hinzufügen
- [ ] **Header-Varianten** - Verschiedene Header-Layouts
- [ ] **Font-Auswahl** - Google Fonts Integration

### Technik & Sicherheit

- [ ] **Versionierung** - Frühere Versionen wiederherstellen
- [ ] **Import/Export** - Tiles als JSON exportieren/importieren
- [ ] **Multi-User** - Mehrere Redakteure mit verschiedenen Rechten
- [ ] **Audit-Log** - Wer hat wann was geändert
- [ ] **API-Keys** - Für externe Integrationen
- [ ] **Webhook-Support** - Bei Änderungen benachrichtigen

### Performance & SEO

- [ ] **Lazy Loading** - Bilder erst bei Scroll laden
- [ ] **Image Optimization** - Automatische Komprimierung
- [ ] **PWA-Support** - Progressive Web App Features
- [ ] **Sitemap** - Automatische Sitemap-Generierung
- [ ] **OpenGraph** - Social Media Preview-Bilder

### Integration

- [ ] **ChurchTools-Integration** - z.B. Termine automatisch importieren
- [ ] **Newsletter-Anbindung** - Mailchimp, CleverReach
- [ ] **Analytics** - Einfache Statistiken (DSGVO-konform)
- [ ] **Download-Counter** - Zählt PDF-Downloads
- [ ] **MCP-Schnittstelle für KI-Assistenten** - Eine KI (z. B. Claude) kann auf einer bestehenden Installation Inhalte direkt anlegen, ändern und anpassen
  - Grundlage ist die vorhandene JSON-API (`backend/api/endpoints.php`), die bereits alles abdeckt: Tiles laden/speichern/löschen, Positionen, Uploads, Settings, Generieren
  - **Hürde:** Die API setzt heute Session-Login (Email-Code) und CSRF-Token voraus, beides ist für eine KI ungeeignet
  - **Baustein 1 - API-Schlüssel:** Im Admin-Bereich erzeugen und widerrufen; Zugriff per `Authorization: Bearer` statt Session/CSRF (deckt die Idee „API-Keys“ oben mit ab)
  - **Baustein 2 - MCP-Endpunkt:** Zusätzliche PHP-Datei im Backend (Streamable HTTP), die die API-Actions als MCP-Tools anbietet, z. B. `list_tiles`, `save_tile`, `delete_tile`, `update_positions`, `upload_image`, `get_settings`, `publish`; dadurch als Connector in Claude eintragbar, ohne lokalen Zusatzserver
  - **Baustein 3 - Tile-Schemas:** Felder der Tile-Typen aus `backend/tiles/_registry.php` als Tool-Beschreibung ausliefern, damit die KI weiß, was jeder Typ braucht
  - **Baustein 4 - Absicherung:** Vor jeder KI-Änderung automatisch ein Backup (bestehender BackupService), Änderungen zuerst nur in der Vorschau, Live-Schaltung nur über einen eigenen `publish`-Aufruf; Änderungen im Log mit Schlüsselname vermerken
  - Geschätzter Aufwand: ein bis zwei Abende

---

## 🤝 Contributing

Wir freuen uns über Beiträge! 

### So kannst du beitragen:

1. **Fork** das Repository
2. **Branch** erstellen (`git checkout -b feature/mein-feature`)
3. **Commit** deine Änderungen (`git commit -am 'Neues Feature: XYZ'`)
4. **Push** zum Branch (`git push origin feature/mein-feature`)
5. **Pull Request** erstellen

### Richtlinien:

- Halte dich an die bestehende Code-Struktur
- Neue Tile-Typen als separate Datei in `/backend/tiles/`
- Dokumentiere neue Features
- Teste vor dem PR

### Ideen einreichen:

Öffne ein [Issue](../../issues) mit dem Label `enhancement` für neue Feature-Ideen.

---

## 📋 Versionierung

Wir verwenden [Semantic Versioning](https://semver.org/):

- **MAJOR** (1.x.x): Breaking Changes
- **MINOR** (x.1.x): Neue Features (rückwärtskompatibel)
- **PATCH** (x.x.1): Bugfixes

---

*Letzte Aktualisierung: Dezember 2026*
