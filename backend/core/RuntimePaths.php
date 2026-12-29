<?php
/**
 * RuntimePaths - einzige Quelle fuer die Pfade des Laufzeitzustands.
 *
 * Laufzeitzustand = veroeffentlichte index.html sowie backend/{data,media,archive,logs}.
 * Code (Tiles, Assets, Services) liegt immer im Projekt und ist hiervon nicht betroffen.
 *
 * Standard ist das Projektverzeichnis. Nur in CLI-Prozessen (Tests, php -S) darf die
 * Umgebungsvariable INFOHUB_RUNTIME_ROOT auf ein anderes Verzeichnis mit derselben
 * Struktur zeigen. So kann ein Web-Request den Zustand nie umlenken.
 */

final class RuntimePaths {

    public const ENV_ROOT = 'INFOHUB_RUNTIME_ROOT';

    public static function root(): string {
        $override = in_array(PHP_SAPI, ['cli', 'cli-server'], true) ? getenv(self::ENV_ROOT) : false;
        $root = is_string($override) && $override !== '' ? $override : dirname(__DIR__, 2);

        return rtrim(str_replace('\\', '/', $root), '/');
    }

    public static function backend(): string {
        return self::root() . '/backend';
    }

    public static function data(): string {
        return self::backend() . '/data';
    }

    public static function media(): string {
        return self::backend() . '/media';
    }

    public static function archive(): string {
        return self::backend() . '/archive';
    }

    public static function logs(): string {
        return self::backend() . '/logs';
    }

    public static function indexFile(): string {
        return self::root() . '/index.html';
    }

    /**
     * Alle Verzeichnisse, die zur Laufzeit beschreibbar sein muessen.
     *
     * @return string[]
     */
    public static function writableDirectories(): array {
        return [
            self::data(),
            self::logs(),
            self::archive(),
            self::media() . '/images',
            self::media() . '/downloads',
            self::media() . '/header',
            self::media() . '/backgrounds',
        ];
    }
}
