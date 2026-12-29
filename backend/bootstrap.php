<?php
/**
 * Shared bootstrap for backend entry points.
 *
 * Expected caller variables before require:
 * - $bootstrapMode: page|api|setup
 * - $bootstrapMissingConfigRedirect: redirect target for page mode
 * - $bootstrapMissingConfigStatus: HTTP status for api mode
 * - $bootstrapMissingConfigMessage: JSON error message for api mode
 * - $bootstrapStartSession: whether to start a PHP session
 */

$bootstrapMode = $bootstrapMode ?? 'page';
$bootstrapStartSession = $bootstrapStartSession ?? true;
$bootstrapBackendRoot = str_replace('\\', '/', __DIR__);
$bootstrapConfigPath = $bootstrapBackendRoot . '/config.php';
$bootstrapConfigLoaded = false;

require_once __DIR__ . '/core/autoload.php';

if (file_exists($bootstrapConfigPath)) {
    require_once $bootstrapConfigPath;
    $bootstrapConfigLoaded = true;
} else {
    switch ($bootstrapMode) {
        case 'setup':
            if (!defined('DEBUG_MODE')) {
                define('DEBUG_MODE', false);
            }
            error_reporting(0);
            ini_set('display_errors', '0');
            break;

        case 'api':
            http_response_code((int) ($bootstrapMissingConfigStatus ?? 503));
            echo json_encode([
                'success' => false,
                'error' => (string) ($bootstrapMissingConfigMessage ?? 'System nicht konfiguriert. Bitte Setup ausführen.'),
            ]);
            exit;

        case 'page':
        default:
            header('Location: ' . (string) ($bootstrapMissingConfigRedirect ?? 'setup.php'));
            exit;
    }
}

// Ohne gesetzte Zeitzone rechnet PHP in UTC. Dann stimmen angezeigte Uhrzeiten nicht, und die Zeitsteuerung
// der Kacheln (Ortszeit ohne Offset) greift beim Veroeffentlichen zur falschen Stunde.
$bootstrapTimezone = defined('TIMEZONE') ? (string) constant('TIMEZONE') : '';
if ($bootstrapTimezone === '' || !@date_default_timezone_set($bootstrapTimezone)) {
    date_default_timezone_set('Europe/Berlin');
}

// Session-Cookie haerten, bevor irgendein Entry-Point oder Service die Session startet.
// Werte aus config.php (z.B. SameSite=Strict) bleiben erhalten; ergaenzt wird nur, was fehlt.
// SameSite=Lax als Minimum verhindert, dass Cross-Site-POSTs die Admin-Session mitsenden.
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    ini_set('session.use_strict_mode', '1');
    $bootstrapCookieParams = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => $bootstrapCookieParams['lifetime'],
        'path' => $bootstrapCookieParams['path'],
        'domain' => $bootstrapCookieParams['domain'],
        'secure' => $bootstrapCookieParams['secure'] || SecurityHelper::isHttps(),
        'httponly' => true,
        'samesite' => ($bootstrapCookieParams['samesite'] ?? '') !== '' ? $bootstrapCookieParams['samesite'] : 'Lax',
    ]);
}

if ($bootstrapStartSession && session_status() === PHP_SESSION_NONE) {
    session_start();
}

$bootstrapContainer = new AppContainer($bootstrapBackendRoot, $bootstrapConfigPath);

$bootstrap = [
    'backendRoot' => $bootstrapBackendRoot,
    'configPath' => $bootstrapConfigPath,
    'configLoaded' => $bootstrapConfigLoaded,
    'container' => $bootstrapContainer,
];

unset(
    $bootstrapBackendRoot,
    $bootstrapConfigLoaded,
    $bootstrapConfigPath,
    $bootstrapContainer,
    $bootstrapCookieParams,
    $bootstrapMode,
    $bootstrapStartSession,
    $bootstrapTimezone
);

return $bootstrap;
