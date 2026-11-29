<?php

class MediaPathHelper {

    /**
     * Findet Medienpfade in beliebigem Text (HTML, JSON-Werte). Treffer immer noch
     * mit normalizeBackendMediaPath() prüfen.
     */
    public const SEARCH_PATTERN = '#/backend/media/[A-Za-z0-9/_\-.]+#';

    /**
     * Normalisiert und validiert Projektpfade unter /backend/media.
     */
    public static function normalizeBackendMediaPath(mixed $value): ?string {
        if (!is_string($value)) {
            return null;
        }

        $value = trim(str_replace('\\', '/', $value));
        if ($value === '') {
            return null;
        }

        // Gültig ist nur ein Wert, der vollständig aus einem einzigen Medienpfad besteht
        if (preg_match(self::SEARCH_PATTERN, $value, $match) !== 1 || $match[0] !== $value) {
            return null;
        }

        return str_contains($value, '..') ? null : $value;
    }
}
