<?php
/**
 * Autoloader für alle Backend-Klassen: eine Klasse pro Datei, Dateiname = Klassenname.
 */

spl_autoload_register(static function (string $class): void {
    // Keine Namespaces, keine Pfadbestandteile; Entry-Points wie endpoints.php sind keine Klassen
    if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) !== 1) {
        return;
    }

    foreach (['core', 'tiles', 'api', 'api/actions'] as $directory) {
        $file = dirname(__DIR__) . '/' . $directory . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
