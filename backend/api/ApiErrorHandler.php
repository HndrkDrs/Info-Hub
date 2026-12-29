<?php

/**
 * Wandelt PHP-Warnungen der API in Exceptions um (fail fast mit sauberer JSON-Antwort).
 *
 * - Mit @ unterdrueckte Fehler werden respektiert.
 * - Notices und Deprecations werden nur geloggt und brechen den Request nicht ab.
 * - Ob Fehler angezeigt werden, regelt weiterhin display_errors aus config.php.
 */
class ApiErrorHandler {

    private const LOG_ONLY_SEVERITIES = [E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED];

    /** @var callable(string, array): void */
    private $logNotice;

    public function __construct(?callable $logNotice = null) {
        $this->logNotice = $logNotice ?? static function(string $message, array $context): void {
            LogService::warning('API', $message, $context);
        };
    }

    public function register(): void {
        error_reporting(E_ALL);
        set_error_handler([$this, 'handle']);
    }

    public function handle(int $severity, string $message, string $file = '', int $line = 0): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        if (in_array($severity, self::LOG_ONLY_SEVERITIES, true)) {
            ($this->logNotice)('PHP notice: ' . $message, ['file' => $file, 'line' => $line]);
            return true;
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    }
}
