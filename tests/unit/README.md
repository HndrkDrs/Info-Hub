# Unit Tests

Isolierte Tests für reine Fach- und Helper-Logik, ohne Dateisystem, Session, HTTP oder Browser.

Ein Test gehört hierhin, wenn er ohne `StorageService`, Session und HTML-Ende-zu-Ende-Pfade auskommt. Jeder Test wird in `tests/manifest.php` mit der Suite `unit` registriert und läuft mit `php tests/run.php --suite=unit`.
