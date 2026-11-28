<?php

declare(strict_types=1);

require_once __DIR__ . '/../backend/core/RuntimePaths.php';

/**
 * Laufzeit-Sandbox fuer Tests.
 *
 * Legt ein temporaeres Verzeichnis mit derselben Struktur wie das Projekt an
 * (index.html, backend/{data,media,archive,logs}) und aktiviert es ueber
 * INFOHUB_RUNTIME_ROOT. Kindprozesse (z.B. php -S) erben die Einstellung.
 */
final class TestSandbox {

    /**
     * Erstellt eine frische Sandbox mit den Beispieldaten und aktiviert sie.
     */
    public static function create(): string {
        $sandbox = str_replace('\\', '/', sys_get_temp_dir()) . '/infohub-test-' . bin2hex(random_bytes(6));
        putenv(RuntimePaths::ENV_ROOT . '=' . $sandbox);

        foreach (RuntimePaths::writableDirectories() as $dir) {
            mkdir($dir, 0777, true);
        }

        $exampleDir = dirname(__DIR__) . '/backend/data';
        copy($exampleDir . '/settings.example.json', RuntimePaths::data() . '/settings.json');
        copy($exampleDir . '/tiles.example.json', RuntimePaths::data() . '/tiles.json');

        return $sandbox;
    }

    /**
     * Deaktiviert und loescht eine Sandbox.
     */
    public static function remove(string $sandbox): void {
        putenv(RuntimePaths::ENV_ROOT);

        if (!is_dir($sandbox)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($sandbox);
    }

    /**
     * Stellt sicher, dass der aktuelle Prozess in einer Sandbox laeuft.
     *
     * Ueber tests/run.php ist bereits eine aktiv; bei direktem Aufruf eines Tests
     * wird eine angelegt und am Prozessende wieder entfernt.
     */
    public static function ensure(): void {
        $active = getenv(RuntimePaths::ENV_ROOT);
        if (is_string($active) && $active !== '') {
            return;
        }

        $sandbox = self::create();
        register_shutdown_function(static function() use ($sandbox): void {
            self::remove($sandbox);
        });
    }
}
