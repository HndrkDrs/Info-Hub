<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

/**
 * Prueft die Request-Guards in endpoints.php (Auth, HTTP-Methode, CSRF).
 *
 * Als schreibende Action wird bewusst nur extend_session genutzt: Selbst wenn ein Guard
 * versagt, veraendert der Test damit keine Daten oder die veroeffentlichte Seite.
 */

// config.php vor dem Session-Start laden: sie setzt Session-INI-Werte, die bei aktiver Session warnen.
require_once __DIR__ . '/../../backend/config.php';
require_once dirname(__DIR__) . '/api_endpoint_test_helper.php';

function guardCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

$checks = [];

// Nicht eingeloggt
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$_SESSION = [];
$unauth = runApiRequest(['action' => 'get_tile_types']);
$checks['Ohne Login: 401'] = $unauth['status'] === 401;

seedAuthenticatedApiSession('admin@example.com');
$token = $_SESSION['csrf_token'];

$getWrite = runApiRequest(['action' => 'extend_session']);
$checks['Schreibende Action per GET: 405'] = $getWrite['status'] === 405;

$postNoToken = runApiRequest([], ['action' => 'extend_session'], [], 'POST');
$checks['POST ohne CSRF-Token: 403'] = $postNoToken['status'] === 403;

$postWrongToken = runApiRequest([], ['action' => 'extend_session', 'csrf_token' => 'falsch'], [], 'POST');
$checks['POST mit falschem Token: 403'] = $postWrongToken['status'] === 403;

$postArrayToken = runApiRequest([], ['action' => 'extend_session', 'csrf_token' => ['x']], [], 'POST');
$checks['POST mit Array als Token: 403 statt TypeError'] = $postArrayToken['status'] === 403;

$postHeaderToken = runApiRequest([], ['action' => 'extend_session'], [], 'POST', ['HTTP_X_CSRF_TOKEN' => $token]);
$checks['POST mit Token im Header: 200'] = $postHeaderToken['status'] === 200 && !empty($postHeaderToken['json']['success']);

$postValid = runApiRequest([], ['action' => 'extend_session', 'csrf_token' => $token], [], 'POST');
$checks['POST mit gueltigem Token: 200'] = $postValid['status'] === 200 && !empty($postValid['json']['success']);

$readGet = runApiRequest(['action' => 'get_tile_types']);
$checks['Lesende Action per GET: 200'] = $readGet['status'] === 200 && !empty($readGet['json']['success']);

$readPost = runApiRequest([], ['action' => 'get_tile_types'], [], 'POST');
$checks['Lesende Action per POST ohne Token: 200'] = $readPost['status'] === 200;

$unknown = runApiRequest(['action' => 'does_not_exist']);
$checks['Unbekannte Action: 400'] = $unknown['status'] === 400;

// Session-Cookie-Haertung im Bootstrap (frischer Prozess, damit noch keine Session laeuft)
function bootstrapCookieParams(string $preamble = ''): array {
    $bootstrapPath = var_export(dirname(__DIR__, 2) . '/backend/bootstrap.php', true);
    $script = $preamble . '$bootstrapStartSession = false; require ' . $bootstrapPath . '; echo json_encode(session_get_cookie_params());';
    $output = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script));
    $params = json_decode(is_string($output) ? $output : '', true);
    return is_array($params) ? $params : [];
}

$cookieParams = bootstrapCookieParams();
$checks['Session-Cookie: mindestens SameSite=Lax'] = in_array($cookieParams['samesite'] ?? '', ['Lax', 'Strict'], true);
$checks['Session-Cookie: HttpOnly'] = ($cookieParams['httponly'] ?? false) === true;

$strictParams = bootstrapCookieParams("ini_set('session.cookie_samesite', 'Strict');");
$checks['Session-Cookie: explizites Strict wird nicht abgeschwaecht'] = ($strictParams['samesite'] ?? '') === 'Strict';

echo "=== API REQUEST GUARDS TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!guardCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
