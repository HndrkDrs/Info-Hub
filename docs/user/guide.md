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
3. Bei Bild, Download, Iframe, Link, Seitenlink und Kontakt öffnet sich direkt das Formular. Die anderen Typen werden mit Beispieltext eingefügt und danach bearbeitet.

### Kachel bearbeiten

- **Klick** wählt eine Kachel aus. Darüber erscheint eine Leiste mit **✏️ Bearbeiten**, **Größe** (Klein, Mittel, Groß, Voll), **Stil** (Card mit Rahmen und Schatten, Flat ohne) und **Farbe** (Standard, Weiß, Akzent 1–3).
- **Doppelklick** öffnet direkt das Formular.
- **Rechtsklick**, langes Drücken auf dem Handy oder **⋯** in der Leiste öffnet weitere Aktionen: Sichtbarkeit umschalten, Zeitsteuerung, **Verschieben nach …** (sobald es Unterseiten gibt), **📋 Duplizieren**, **🗑️ Löschen**.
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

## Unterseiten

Eine Website kann beliebig viele Unterseiten haben, auch Unterseiten von Unterseiten. Der Editor zeigt immer genau eine Seite. Welche, steht in der Leiste unter der Kopfleiste, z.B. **Start › Freizeit › Anmeldung**.

### Seite anlegen

1. Oben rechts auf **+ Seite** klicken und einen Titel eingeben.
2. Bei **Übergeordnete Seite** wählen, wo die Seite eingeordnet wird.
3. **Taucht im Menü auf** ist angehakt. Ohne Haken erreichen Besucher die Seite nur über einen Link.
4. Auf Wunsch **Seitenlink auf „…“ einfügen** anhaken. Dann bekommt die gerade geöffnete Seite gleich eine Kachel, die zur neuen Seite führt.

### Zwischen Seiten wechseln

- **Seiten ▾** öffnet den Seitenbaum, ein Klick auf eine Seite öffnet sie.
- Ein Klick auf das Menü im Editor öffnet ebenfalls die Seite.
- Bei einer Seitenlink-Kachel führt das Rechtsklickmenü mit **Zielseite öffnen** weiter.

### Seiten ordnen und bearbeiten

Im Seitenbaum:

- **Ziehen** ändert Reihenfolge und Ebene. Zwischen zwei Seiten ablegen sortiert ein, mitten auf einer Seite ablegen macht daraus eine Unterseite.
- **▲ ▼** ändern die Reihenfolge ohne Ziehen, z.B. auf dem Handy. Die Ebene ändert dort das Feld **Übergeordnete Seite**.
- **✏️** öffnet die Einstellungen der Seite: Titel, Name im Menü, Adresse, Sichtbarkeit und Zeitsteuerung.

Jede Seite hat eine eigene Adresse, z.B. `https://deine-domain.de/#/anmeldung`. Sie bleibt beim Umbenennen und Verschieben gleich. Wenn du sie von Hand änderst, führen bereits geteilte Links zur Startseite.

Hinweise im Seitenbaum: **Nicht im Export** heißt, dass die Seite selbst oder eine Seite darüber ausgeblendet ist. **Nicht im Menü** steht an Seiten ohne Menü-Haken, zu denen eine Kachel führt. **Nicht verlinkt** heißt, dass die Seite weder im Menü steht noch über eine Kachel erreichbar ist.

### Kacheln auf eine andere Seite verschieben

- Rechtsklick auf die Kachel, **Verschieben nach …**, Seite wählen. Die Kachel landet am Ende der Zielseite.
- Oder die Kachel auf die Mitte einer Seitenlink-Kachel ziehen.
- Ein **Abschnitt** nimmt alle Kacheln bis zum nächsten Abschnitt mit. So lässt sich eine lange Seite schnell aufteilen.

### Seite löschen

Hat die Seite Inhalt, fragt ein Dialog nach: Kacheln und Unterseiten zur übergeordneten Seite **verschieben** (vorausgewählt) oder **alles löschen**.

### Menü

Es gibt ein Menü für die ganze Website. Ob es unter oder über dem Titelbild steht, legst du in den Einstellungen unter **Menü** fest. Das Titelbild selbst erscheint nur auf der Startseite.

## Kachel-Typen

| Typ | Wofür |
|---|---|
| Infobox | Texte und Ankündigungen |
| Download | Dateien zum Herunterladen (PDF, Word, Excel, PowerPoint, ZIP, max. 50 MB) |
| Bild | Foto mit Lightbox, Link oder Verweis auf eine Unterseite (JPG, PNG, GIF, WebP, max. 5 MB) |
| Link | Verweis auf eine andere Website |
| Seitenlink | führt auf eine Unterseite oder zurück zur Startseite; ohne eigenen Titel übernimmt er den Titel der Zielseite |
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
- **Menü**: Position über oder unter dem Titelbild
- **Farben**: Hintergrund und drei Akzentfarben. Die Textfarbe auf farbigen Kacheln passt sich automatisch an.
- **Layout**: optional schmales Layout mit eigenem Hintergrund (Farbe, Verlauf oder Bild)
- **System-Mail** und **Admin-Benutzer**: Absender-Adresse, andere Admins einladen oder entfernen
- **KI-Zugriff**: Schlüssel für KI-Assistenten, siehe [unten](#mit-einem-ki-assistenten-arbeiten)

### Impressum und Datenschutz

Beide Einträge lassen sich getrennt einstellen:

- **Ausblenden**: kein Eintrag im Footer
- **Externer Link**: verweist z.B. auf die Hauptwebsite
- **Eigener Text**: öffnet sich als Fenster direkt auf der Seite. Erlaubt sind Absätze, Zeilenumbrüche, fett/kursiv, Listen und Links.

Die Einträge sind zusätzlich unter `/impressum` und `/datenschutz` erreichbar. Beim ersten Eintrag schaltet sich die Anzeige im Footer automatisch ein.

## Vorschau und Veröffentlichen

- **👁️ Vorschau** öffnet die Website mit dem aktuellen Stand in einem neuen Fenster, bei einer Unterseite direkt diese Seite.
- **🚀 Veröffentlichen** erzeugt die öffentliche Website mit allen Unterseiten. Vorher wird automatisch ein Backup angelegt.

Im Menü **Seite** in der Kopfleiste findest du:

- **Letzte Veröffentlichung zurücknehmen**: stellt den Stand vor dem letzten Veröffentlichen wieder her
- **Backup-Verwaltung**: ältere Stände ansehen, exportieren oder wiederherstellen. Nach dem Wiederherstellen des Editor-Stands öffnet sich direkt der Editor.

## Mit einem KI-Assistenten arbeiten

Ein Assistent wie Claude kann Kacheln und Unterseiten für dich anlegen und ändern.

### Einrichten

1. **⚙️ Einstellungen**, Bereich **KI-Zugriff**: Namen eingeben, z.B. „Claude“, und **Schlüssel anlegen**.
2. Den Schlüssel sofort kopieren. Er wird nur dieses eine Mal angezeigt.
3. In Claude unter **Einstellungen → Connectors** einen eigenen Connector hinzufügen. Die **Adresse für den Assistenten** aus demselben Bereich eintragen, als Anmeldung **API key** wählen und den Schlüssel einfügen, gesendet als **Authorization: Bearer**.

Behandle den Schlüssel wie ein Passwort: Wer ihn kennt, kann die Website bearbeiten und veröffentlichen. Lege für jeden Assistenten einen eigenen an und widerrufe ihn, wenn du ihn nicht mehr brauchst.

### Was dabei passiert

- Änderungen erscheinen zuerst nur im Editor und in der Vorschau. Einen offenen Editor musst du neu laden.
- Live gehen sie erst, wenn du veröffentlichst oder den Assistenten ausdrücklich darum bittest.
- Der Assistent kann sich die Vorschau jeder Seite ansehen, am Computer und auf dem Handy. Ist das auf eurem Server nicht [eingerichtet](../dev/deployment.md#vorschau-bilder-für-ki-assistenten), gibt er dir stattdessen einen Link. Der gilt 15 Minuten und funktioniert ohne Login, also nicht öffentlich teilen.
- Vor den Änderungen entsteht ein Backup. In der Backup-Verwaltung heißt es **Vor KI-Änderung** mit dem Namen des Schlüssels.
- Einstellungen, Admins und Backups kann der Assistent nicht ändern, Dateien nicht löschen.

## Sitzung

Nach einer Stunde ohne Aktivität wirst du abgemeldet. Jede Aktivität im Editor (Klicken, Tippen, Scrollen) verlängert die Sitzung. Die verbleibende Zeit steht in der Kopfleiste; fünf Minuten vor Ablauf erscheint ein Hinweis.

## Tipps

- Bilder vor dem Hochladen verkleinern; große Fotos machen die Seite langsam.
- Vor dem Veröffentlichen kurz die Vorschau prüfen.
- Bei technischen Problemen an den Administrator wenden.
