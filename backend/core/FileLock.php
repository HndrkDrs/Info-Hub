<?php
/**
 * FileLock - laesst zusammengehoeriges Lesen und Schreiben von Daten nur nacheinander zu.
 *
 * StorageService schreibt atomar, sperrt aber nicht zwischen read() und write(). Aendern zwei Requests
 * gleichzeitig dieselbe Datei, ginge sonst die erste Aenderung verloren.
 */

final class FileLock {

    /**
     * Fuehrt $work aus, waehrend kein anderer Request dieselbe Sperre haelt. Nicht verschachteln.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function run(string $name, callable $work): mixed {
        $handle = @fopen(RuntimePaths::data() . '/' . $name . '.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException("Sperre nicht verfügbar: $name");
        }

        try {
            return $work();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
