<?php

declare(strict_types=1);

require_once __DIR__ . '/../../backend/api/ApiErrorHandler.php';

function errorHandlerCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

$logged = [];
$handler = new ApiErrorHandler(static function(string $message, array $context) use (&$logged): void {
    $logged[] = $message;
});

$previousLevel = error_reporting(E_ALL);
$checks = [];

$threw = false;
try {
    $handler->handle(E_WARNING, 'file_get_contents failed', __FILE__, __LINE__);
} catch (ErrorException $e) {
    $threw = $e->getSeverity() === E_WARNING;
}
$checks['Warnung wird zur ErrorException'] = $threw;

$deprecationHandled = false;
try {
    $deprecationHandled = $handler->handle(E_DEPRECATED, 'old api', __FILE__, __LINE__) === true;
} catch (Throwable $e) {
    $deprecationHandled = false;
}
$checks['Deprecation bricht nicht ab'] = $deprecationHandled;
$checks['Deprecation wird geloggt'] = count($logged) === 1 && strpos($logged[0], 'old api') !== false;

$noticeHandled = false;
try {
    $noticeHandled = $handler->handle(E_NOTICE, 'notice', __FILE__, __LINE__) === true;
} catch (Throwable $e) {
    $noticeHandled = false;
}
$checks['Notice bricht nicht ab'] = $noticeHandled;

// PHP 8 setzt error_reporting() bei @ auf die fatalen Level (4437); das simulieren wir hier.
error_reporting(E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR | E_PARSE);
$suppressedResult = null;
try {
    $suppressedResult = $handler->handle(E_WARNING, 'unlink failed', __FILE__, __LINE__);
} catch (Throwable $e) {
    $suppressedResult = 'threw';
}
error_reporting(E_ALL);
$checks['Mit @ unterdrueckte Warnung wirft nicht'] = $suppressedResult === false;

// Echte @-Unterdrueckung ueber den registrierten Handler
set_error_handler([$handler, 'handle']);
$realSuppressed = true;
try {
    @unlink(__DIR__ . '/does-not-exist-' . bin2hex(random_bytes(4)));
} catch (Throwable $e) {
    $realSuppressed = false;
}
restore_error_handler();
$checks['Echtes @unlink() wirft nicht'] = $realSuppressed;

error_reporting($previousLevel);

echo "=== API ERROR HANDLER UNIT TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!errorHandlerCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
