<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/core/LogService.php';
require_once __DIR__ . '/../../backend/core/StorageService.php';
require_once __DIR__ . '/../../backend/core/AuthService.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

function authCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

function resetAuthSessionState(): void {
    foreach ([
        'authenticated',
        'auth_time',
        'csrf_token',
        'auth_code',
        'auth_code_expires',
        'auth_attempts',
        'auth_lockout',
        'auth_email',
        'auth_pending_email',
        'debug_code_display',
    ] as $key) {
        unset($_SESSION[$key]);
    }
}

$settingsStorage = new StorageService('settings.json');
$authStorage = new StorageService('auth.json');
$originalAuth = $authStorage->read();
$originalHttpHost = $_SERVER['HTTP_HOST'] ?? null;
$originalServerName = $_SERVER['SERVER_NAME'] ?? null;

$checks = [];

try {
    if (!$authStorage->write(['emails' => ['admin@example.com'], 'invites' => []])) {
        throw new RuntimeException('Konnte Auth-Testdaten nicht schreiben');
    }

    $_SERVER['HTTP_HOST'] = 'localhost:8000';
    $_SERVER['SERVER_NAME'] = 'localhost';
    $_SERVER['REMOTE_ADDR'] = '203.0.113.10';

    resetAuthSessionState();
    $throttle = LoginThrottle::fromConfig(new StorageService('login_throttle.json'));
    $auth = new AuthService($settingsStorage, $authStorage, $throttle);

    $sendUnknown = $auth->sendCode('intruder@example.com');
    $checks['Unauthorized email gets generic success response'] = ($sendUnknown['success'] ?? false) === true;
    $checks['Unauthorized email keeps generic message'] = ($sendUnknown['message'] ?? '') === 'Falls die Email korrekt ist, wurde ein Code versendet';
    $checks['Unauthorized email does not create auth code'] = !isset($_SESSION['auth_code']);

    resetAuthSessionState();
    $noCode = $auth->verifyCode('123456');
    $checks['verifyCode without pending code fails'] = ($noCode['success'] ?? true) === false;
    $checks['verifyCode without pending code explains missing request'] = ($noCode['message'] ?? '') === 'Kein Code angefordert';

    resetAuthSessionState();
    $_SESSION['auth_code'] = '654321';
    $_SESSION['auth_code_expires'] = time() + 300;
    $_SESSION['auth_attempts'] = 0;
    $_SESSION['auth_email'] = 'admin@example.com';

    $wrongAttempt = $auth->verifyCode('000000');
    $checks['Wrong code attempt fails'] = ($wrongAttempt['success'] ?? true) === false;
    $checks['First wrong code leaves 2 attempts'] = ($wrongAttempt['message'] ?? '') === 'Falscher Code. Noch 2 Versuche.';

    $secondAttempt = $auth->verifyCode('111111');
    $checks['Second wrong code leaves 1 attempt (singular)'] = ($secondAttempt['message'] ?? '') === 'Falscher Code. Noch 1 Versuch.';

    $thirdAttempt = $auth->verifyCode('222222');
    $checks['Third wrong code reports lockout'] = strpos((string) ($thirdAttempt['message'] ?? ''), 'Zu viele Versuche') !== false;

    $lockedOut = $auth->verifyCode('654321');
    $checks['Locked-out client stays blocked even with correct code'] = ($lockedOut['success'] ?? true) === false;
    $checks['Locked-out message mentions rate limit'] = strpos((string)($lockedOut['message'] ?? ''), 'Zu viele Versuche') !== false;

    // Der eigentliche Bug: Eine neue Session (neues Cookie) darf die Sperre nicht aufheben.
    resetAuthSessionState();
    $_SESSION['auth_code'] = '777777';
    $_SESSION['auth_code_expires'] = time() + 300;
    $_SESSION['auth_attempts'] = 0;
    $_SESSION['auth_email'] = 'admin@example.com';
    $freshSession = $auth->verifyCode('777777');
    $checks['Lockout survives a fresh session'] = ($freshSession['success'] ?? true) === false
        && strpos((string) ($freshSession['message'] ?? ''), 'Zu viele Versuche') !== false;
    $checks['Lockout also blocks new code requests'] = ($auth->sendCode('admin@example.com')['success'] ?? true) === false;

    $_SERVER['REMOTE_ADDR'] = '198.51.100.20';
    $otherClient = $auth->verifyCode('000000');
    $checks['Other client IP is not locked'] = strpos((string) ($otherClient['message'] ?? ''), 'Falscher Code') === 0;
    $throttle->clearFailures('198.51.100.20');
    $throttle->clearFailures('203.0.113.10');

    // Gleicher Code, wechselnde IPs: Der Code selbst erlaubt nur MAX_LOGIN_ATTEMPTS Versuche.
    resetAuthSessionState();
    $_SESSION['auth_code'] = '888888';
    $_SESSION['auth_code_expires'] = time() + 300;
    $_SESSION['auth_attempts'] = 0;
    $_SESSION['auth_email'] = 'admin@example.com';
    $rotatingIps = ['192.0.2.1', '192.0.2.2', '192.0.2.3'];
    $lastRotating = [];
    foreach ($rotatingIps as $rotatingIp) {
        $_SERVER['REMOTE_ADDR'] = $rotatingIp;
        $lastRotating = $auth->verifyCode('000000');
    }
    $checks['Code is invalidated after max attempts across IPs'] = ($lastRotating['message'] ?? '') === 'Zu viele Fehlversuche für diesen Code. Bitte fordere einen neuen Code an.'
        && !isset($_SESSION['auth_code']);
    foreach ($rotatingIps as $rotatingIp) {
        $throttle->clearFailures($rotatingIp);
    }

    resetAuthSessionState();
    $_SESSION['auth_code'] = '123123';
    $_SESSION['auth_code_expires'] = time() + 300;
    $_SESSION['auth_attempts'] = 0;
    $_SESSION['auth_email'] = 'admin@example.com';

    $success = $auth->verifyCode('123123');
    $checks['Correct code authenticates session'] = ($success['success'] ?? false) === true;
    $checks['Correct code sets authenticated flag'] = ($_SESSION['authenticated'] ?? false) === true;
    $checks['Correct code creates csrf token'] = is_string($_SESSION['csrf_token'] ?? null) && strlen($_SESSION['csrf_token']) === 64;
    $checks['Correct code clears pending auth code'] = !isset($_SESSION['auth_code']) && !isset($_SESSION['auth_code_expires']);

    $_SESSION['authenticated'] = true;
    $_SESSION['auth_time'] = time() - $auth->getSessionTimeout() - 5;
    $checks['Expired session is rejected by isAuthenticated'] = $auth->isAuthenticated() === false;
} finally {
    $authStorage->write($originalAuth);
    resetAuthSessionState();

    if ($originalHttpHost === null) {
        unset($_SERVER['HTTP_HOST']);
    } else {
        $_SERVER['HTTP_HOST'] = $originalHttpHost;
    }

    if ($originalServerName === null) {
        unset($_SERVER['SERVER_NAME']);
    } else {
        $_SERVER['SERVER_NAME'] = $originalServerName;
    }
}

echo "=== AUTH SERVICE CONTRACT TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!authCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);