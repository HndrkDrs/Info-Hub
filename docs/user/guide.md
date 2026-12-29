# Bedienungsanleitung - Info-Hub

> Für Redakteure: Seite bearbeiten und veröffentlichen.

## Anmelden

1. `/backend/login.php` öffnen.
2. Hinterlegte Email-Adresse eingeben.
3. Den 6-stelligen Code aus der Email eingeben. Er ist 15 Minuten gültig.

Nach 3 falschen Codes ist die Anmeldung von deinem Anschluss aus für 10 Minuten gesperrt.

**Einladung erhalten?** Den Link in der Einladungs-Mail innerhalb einer Stunde öffnen und dich dann wie oben mit deiner Adresse anmelden. Danach ist dein Zugang aktiv.

Ein gelber Hinweis auf der Login-Seite oder im Editor bedeutet: Die Installation läuft im Debug-Modus oder ohne HTTPS. Sag dann dem Administrator Bescheid.

## Der Editor

Der Editor zeigt die Seite so, wie Besucher sie sehen werden. Jede Änderung wird sofort gespeichert, ist für Besucher aber erst nach **Veröffentlichen** sichtbar.

### Kachel einfügen

1. Mit der Maus zwischen zwei Kacheln fahren, bis ein **+** erscheint (auf einer leeren Seite: **+ Erste Kachel erstellen**).
2. Auf **+** klicken und den Typ wählen.
3. Bei Bild, Download, Iframe, Link und Kontakt öffnet sich direkt das Formular. Die anderen Typen werden mit Beispieltext eingefügt und danach bearbeitet.

### Kachel bearbeiten

- **Klick** wählt eine Kachel aus. Darüber erscheint eine Leiste mit **✏️ Bearbeiten**, **Größe** (Klein, Mittel, Groß, Voll), **Stil** (Card mit Rahmen und Schatten, Flat ohne) und **Farbe** (Standard, Weiß, Akzent 1–3).
- **Doppelklick** öffnet direkt das Formular.
- **Rechtsklick**, langes Drücken auf dem Handy oder **⋯** in der Leiste öffnet weitere Aktionen: Sichtbarkeit umschalten, Zeitsteuerung, **📋 Duplizieren**, **🗑️ Löschen**.
- **Ziehen** verschiebt eine Kachel an eine andere Stelle.

### Kachel löschen

Hat die Kachel Inhalt, fragt ein Dialog nach: **Abbrechen**, **Löschen** (vorausgewählt) oder **Ausblenden**. Gelöschte Kacheln lassen sich im Editor nicht zurückholen; ausgeblendete bleiben erhalten und werden nur nicht veröffentlicht. Eine frisch eingefügte, unveränderte Kachel wird ohne Rückfrage gelöscht.

### Tastenkürzel

| Taste | Wirkung |
|---|---|
| **N** | Kachel hinter der ausgewählten einfügen (ohne Auswahl am Ende) |
| **Enter** | ausgewählte Kachel bearbeiten |
| **Strg+D** | ausgewählte Kachel duplizieren |
| **Entf** oder **Rücktaste** | ausgewählte Kachel löschen |
| **Esc** | Auswahl aufheben, Dialog oder Formular schließen |

In Eingabefeldern und bei geöffnetem Formular sind die Kürzel abgeschaltet.

### Titel anzeigen

Jede Kachel hat einen Titel. Ob er auf der Seite erscheint, steuert die Option **Titel anzeigen** im Formular.

### Sichtbarkeit und Zeitsteuerung

- **Ausgeblendet**: Die Kachel bleibt im Editor, wird aber nicht veröffentlicht.
- **Zeitsteuerung**: Die Kachel erscheint auf der Seite ab „Einblenden ab“ und verschwindet ab „Ausblenden ab“. Der Status steht direkt an der Kachel im Editor.

Zeitgesteuerte Kacheln werden mitveröffentlicht und erst im Browser des Besuchers ein- oder ausgeblendet. Wer den Quelltext der Seite liest, sieht sie also schon vorher. Vertrauliches deshalb ausblenden statt zeitsteuern.

### Abschnitte und Trenner

- **Abschnitt** beginnt einen neuen Bereich der Seite mit eigenem Hintergrund (Farbe oder Bild). Ein Abschnitt lässt sich samt Inhalt ausblenden oder zeitsteuern.
- **Trenner** schafft Abstand oder zieht eine Linie zwischen Kacheln.

## Kachel-Typen

| Typ | Wofür |
|---|---|
| Infobox | Texte und Ankündigungen |
| Download | Dateien zum Herunterladen (PDF, Word, Excel, PowerPoint, ZIP, max. 50 MB) |
| Bild | Foto mit Lightbox oder Link (JPG, PNG, GIF, WebP, max. 5 MB) |
| Link | Verweis auf eine andere Seite |
| Iframe | Formulare oder Widgets (z.B. Google Forms), direkt in der Kachel oder als Popup |
| Countdown | zählt bis zu einem Datum herunter, kann danach verschwinden |
| Kontakt | Ansprechperson; Email und Telefon erscheinen erst auf Klick und sind so vor Spam-Robotern geschützt |
| Zitat | Zitat oder Bibelvers mit Quelle |
| Akkordeon | aufklappbare Bereiche, z.B. für FAQs |
| Trenner, Abschnitt | Gliederung der Seite, siehe oben |

## Einstellungen

**⚙️** in der Kopfleiste, oder ein Klick auf Header bzw. Footer im Editor:

- **Seite**: Titel und Footer-Text
- **Rechtliches**: Impressum und Datenschutz (siehe unten)
- **Header-Bild**: Bild hochladen, entfernen und den sichtbaren Ausschnitt wählen
- **Farben**: Hintergrund und drei Akzentfarben. Die Textfarbe auf farbigen Kacheln passt sich automatisch an.
- **Layout**: optional schmales Layout mit eigenem Hintergrund (Farbe, Verlauf oder Bild)
- **System-Mail** und **Admin-Benutzer**: Absender-Adresse, andere Admins einladen oder entfernen

### Impressum und Datenschutz

Beide Einträge lassen sich getrennt einstellen:

- **Ausblenden**: kein Eintrag im Footer
- **Externer Link**: verweist z.B. auf die Hauptwebsite
- **Eigener Text**: öffnet sich als Fenster direkt auf der Seite. Erlaubt sind Absätze, Zeilenumbrüche, fett/kursiv, Listen und Links.

Die Einträge sind zusätzlich unter `/impressum` und `/datenschutz` erreichbar. Beim ersten Eintrag schaltet sich die Anzeige im Footer automatisch ein.

## Vorschau und Veröffentlichen

- **👁️ Vorschau** öffnet die Seite mit dem aktuellen Stand in einem neuen Fenster.
- **🚀 Veröffentlichen** erzeugt die öffentliche Seite. Vorher wird automatisch ein Backup angelegt.

Im Menü **Seite** in der Kopfleiste findest du:

- **Letzte Veröffentlichung zurücknehmen**: stellt den Stand vor dem letzten Veröffentlichen wieder her
- **Backup-Verwaltung**: ältere Stände ansehen, exportieren oder wiederherstellen. Nach dem Wiederherstellen des Editor-Stands öffnet sich direkt der Editor.

## Sitzung

Nach einer Stunde ohne Aktivität wirst du abgemeldet. Jede Aktivität im Editor (Klicken, Tippen, Scrollen) verlängert die Sitzung. Die verbleibende Zeit steht in der Kopfleiste; fünf Minuten vor Ablauf erscheint ein Hinweis.

## Tipps

- Bilder vor dem Hochladen verkleinern; große Fotos machen die Seite langsam.
- Vor dem Veröffentlichen kurz die Vorschau prüfen.
- Bei technischen Problemen an den Administrator wenden.
