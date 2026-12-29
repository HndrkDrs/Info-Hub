1. Auf einer oeffentlich ueber HTTPS erreichbaren Installation in den Einstellungen unter "KI-Zugriff" einen Schluessel anlegen und kopieren.
2. In Claude einen eigenen Connector mit der angezeigten Adresse, Anmeldung "API key" und "Authorization: Bearer" hinzufuegen. Er muss sich verbinden und die Werkzeuge zeigen.
3. Claude bitten: "Welche Seiten und Kacheln hat meine Website?" Die Antwort mit dem Editor vergleichen.
4. Claude bitten, eine Unterseite mit zwei Kacheln anzulegen. Editor neu laden: Seite und Kacheln sind da, die oeffentliche Website ist unveraendert.
5. In der Backup-Verwaltung pruefen, dass ein Backup "Vor KI-Änderung" mit dem Namen des Schluessels liegt.
6. Claude bitten zu veroeffentlichen und die oeffentliche Website pruefen.
7. Das Backup aus Schritt 5 wiederherstellen und pruefen, dass die Unterseite wieder weg ist.
8. Den Schluessel widerrufen und Claude noch einmal nach den Kacheln fragen: Der Zugriff muss scheitern.
