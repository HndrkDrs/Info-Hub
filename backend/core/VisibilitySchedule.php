<?php

/**
 * Zeitsteuerung von Kacheln und Seiten: ['showFrom' => 'Y-m-dTH:i', 'showUntil' => 'Y-m-dTH:i'], beide optional.
 */
final class VisibilitySchedule {

    public static function isActive(mixed $schedule): bool {
        if (!is_array($schedule)) {
            return true;
        }

        $showFrom = !empty($schedule['showFrom']) ? strtotime($schedule['showFrom']) : false;
        $showUntil = !empty($schedule['showUntil']) ? strtotime($schedule['showUntil']) : false;
        $now = time();

        return ($showFrom === false || $now >= $showFrom) && ($showUntil === false || $now <= $showUntil);
    }
}
