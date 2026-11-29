<?php
/**
 * StyleValues - gemeinsame Regeln für Farb-, Prozent- und Bildhintergrund-Werte.
 *
 * Abschnitte, schmales Layout und Iframe-Modal haben denselben Bildhintergrund mit Overlay;
 * diese Klasse ist die einzige Stelle, die dessen Werte normalisiert.
 */

require_once __DIR__ . '/MediaPathHelper.php';

final class StyleValues {

    public static function isHexColor(mixed $value): bool {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }

    public static function hexColor(mixed $value, string $fallback): string {
        return self::isHexColor($value) ? $value : $fallback;
    }

    /**
     * Ganzzahl zwischen 0 und 100; fehlende oder ungültige Werte ergeben $fallback.
     */
    public static function percent(mixed $value, int $fallback): int {
        $percent = (int) ($value ?? $fallback);
        return $percent >= 0 && $percent <= 100 ? $percent : $fallback;
    }

    /**
     * Bewegungsanteil für ältere Daten, die statt eines Prozentwerts nur einen Modus speichern.
     */
    public static function legacyMotionPercent(string $legacyMotion): int {
        return match ($legacyMotion) {
            'viewport', 'fixed' => 100,
            'parallax' => 60,
            default => 0,
        };
    }

    /**
     * Normalisiert einen Bildhintergrund mit optionalem Overlay.
     *
     * @param array $data Rohdaten (Tile-Daten oder Theme-Settings)
     * @param array<string, string> $keys Feldnamen in $data für: image, display, motionPercent,
     *        overlayEnabled, overlayColorEnabled, overlayColor, overlayOpacity,
     *        overlayBlurEnabled, overlayBlurStrength
     * @param bool $isImageMode Overlay ist nur bei Bild-Hintergrund aktiv
     * @param int $legacyMotionPercent Bewegungsanteil, falls kein Prozentwert gespeichert ist
     * @return array{image: string, display: string, motionPercent: int, overlayEnabled: bool,
     *         overlayColorEnabled: bool, overlayBlurEnabled: bool, overlayColor: string,
     *         overlayOpacity: int, overlayBlurStrength: int}
     */
    public static function imageBackground(array $data, array $keys, bool $isImageMode, int $legacyMotionPercent): array {
        $overlayEnabled = $isImageMode && !empty($data[$keys['overlayEnabled']]);
        $display = $data[$keys['display']] ?? '';

        return [
            'image' => MediaPathHelper::normalizeBackendMediaPath($data[$keys['image']] ?? null) ?? '',
            'display' => in_array($display, ['cover', 'tile'], true) ? $display : 'cover',
            'motionPercent' => self::percent($data[$keys['motionPercent']] ?? null, $legacyMotionPercent),
            'overlayEnabled' => $overlayEnabled,
            // Fehlt die Angabe (ältere Daten), ist die Overlay-Farbe aktiv
            'overlayColorEnabled' => $overlayEnabled
                && (!array_key_exists($keys['overlayColorEnabled'], $data) || !empty($data[$keys['overlayColorEnabled']])),
            'overlayBlurEnabled' => $overlayEnabled && !empty($data[$keys['overlayBlurEnabled']]),
            'overlayColor' => self::hexColor($data[$keys['overlayColor']] ?? null, '#000000'),
            'overlayOpacity' => self::percent($data[$keys['overlayOpacity']] ?? null, 35),
            'overlayBlurStrength' => self::percent($data[$keys['overlayBlurStrength']] ?? null, 24),
        ];
    }
}
