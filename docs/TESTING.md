# Manuelle Testcheckliste - Info-Hub

> Vor einem Release im Browser durchgehen. Automatisierte Tests: [tests/README.md](../tests/README.md) (`php tests/run.php`).

Die Kernabläufe sind zusätzlich als E2E-Szenarien in `tests/e2e/` hinterlegt (`php tests/run.php --suite=e2e`).

## Login und Sitzung

- [ ] Login-Seite zeigt bei `DEBUG_MODE` oder ohne HTTPS einen Warnhinweis, der sich schließen lässt
- [ ] Unbekannte Adresse bekommt dieselbe Antwort wie eine bekannte („Falls die Email korrekt ist, wurde ein Code versendet“)
- [ ] Richtiger Code führt zu `backend/v2/editor.php`
- [ ] Falscher Code zeigt die verbleibenden Versuche; nach 3 Fehlversuchen 10 Minuten Sperre, auch mit neuem Code oder neuer Session
- [ ] `/backend/editor.php` leitet auf den V2-Editor weiter
- [ ] Session-Zeit in der Kopfleiste zählt herunter; Aktivität setzt sie zurück; nach Ablauf Weiterleitung zum Login
- [ ] Abmelden beendet die Session

## Kacheln

- [ ] „+“ zwischen Kacheln öffnet die Typ-Auswahl; jeder Typ lässt sich einfügen
- [ ] Doppelklick und ✏️ öffnen das Formular; Speichern übernimmt die Änderung im Canvas
- [ ] Speichern mit leerem Pflichtfeld zeigt den konkreten Grund (z.B. „Titel ist erforderlich“)
- [ ] Größe, Stil und Farbe in der Toolbar wirken sofort
- [ ] Drag & Drop ändert die Reihenfolge dauerhaft (nach Neuladen prüfen)
- [ ] Rechtsklick: Ausblenden, Zeitsteuerung, Duplizieren, Löschen funktionieren
- [ ] Tastenkürzel N, Enter, Strg+D, Entf, Esc wirken auf die ausgewählte Kachel, nicht in Eingabefeldern oder offenen Formularen
- [ ] Löschen einer Kachel mit Inhalt fragt nach (Löschen vorausgewählt, Ausblenden möglich, Esc bricht ab); unveränderte neue Kachel wird direkt gelöscht
- [ ] Ausgeblendete Kachel fehlt in der veröffentlichten Seite; zeitgesteuerte erscheint/verschwindet zum eingestellten Zeitpunkt
- [ ] Abschnitt mit Hintergrundbild und Trenner werden im Editor und auf der Seite gleich dargestellt

## Uploads

- [ ] Bild (JPG/PNG/GIF/WebP bis 5 MB) und Download (PDF/DOCX/XLSX/PPTX/ZIP bis 50 MB) lassen sich hochladen
- [ ] Zu große Datei oder falscher Typ ergibt eine verständliche Fehlermeldung
- [ ] Medienauswahl zeigt vorhandene Dateien, Löschen entfernt sie

## Einstellungen

- [ ] Titel, Footer, Header-Bild (inkl. Ausschnitt) und Farben werden gespeichert und im Canvas angezeigt
- [ ] Schmales Layout mit Farbe, Verlauf und Bild als Hintergrund
- [ ] Impressum/Datenschutz als Link und als eigener Text; `/impressum` und `/datenschutz` funktionieren
- [ ] Admin einladen, Einladung annehmen, Admin entfernen; der letzte Admin lässt sich nicht entfernen

## Vorschau, Veröffentlichen, Backups

- [ ] Vorschau zeigt den aktuellen Stand
- [ ] Veröffentlichen erzeugt `index.html` und legt ein Backup an
- [ ] „Letzte Veröffentlichung zurücknehmen“ stellt den vorherigen Stand her
- [ ] Backup-Verwaltung: Ansehen, Export (ZIP), Restore in allen drei Modi, Löschen
- [ ] Restore ändert die Admin-Liste nicht

## Veröffentlichte Seite

- [ ] Lightbox, Iframe-Modal, Akkordeon, Countdown und Kontakt-Anzeige funktionieren; Schließen per ×, ESC und Klick daneben
- [ ] `?embedded=true`, `?style=clean`, `?style=minimalbox` und Kombinationen
- [ ] Darstellung auf Handy, Tablet und Desktop
- [ ] Aktuelle Versionen von Chrome, Firefox, Safari, Edge

## Server

- [ ] `backend/data/`, `backend/logs/`, `backend/archive/`, `*.json` sowie `backend/core/` und `backend/tiles/` sind per URL nicht abrufbar
- [ ] `DEBUG_MODE = false` in `backend/config.php`, HTTPS aktiv
- [ ] `setup.php` ist gelöscht
- [ ] Schreibrechte stimmen (Editor zeigt sonst einen Warnhinweis)
