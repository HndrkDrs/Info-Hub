<?php

declare(strict_types=1);

/**
 * Prueft, dass bootstrap.php eine Zeitzone setzt, auch wenn der Server auf UTC steht.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

/**
 * Laedt bootstrap.php in einem frischen Prozess mit Server-Zeitzone UTC und gibt feste Zeitpunkte aus.
 */
function timesAfterBootstrap(string $preamble = ''): array {
    $bootstrapPath = var_export(dirname(__DIR__, 2) . '/backend/bootstrap.php', true);
    $script = $preamble . '$bootstrapStartSession = false; require ' . $bootstrapPath . ';'
        . ' echo json_encode([date(\'d.m.Y H:i\', 1798495200), date(\'d.m.Y H:i\', 1782856800), strtotime(\'2026-12-29T23:00\')]);';
    $output = shell_exec(escapeshellarg(PHP_BINARY) . ' -d date.timezone=UTC -r ' . escapeshellarg($script));
    $times = json_decode(is_string($output) ? $output : '', true);
    return is_array($times) ? $times : [];
}

// 1798495200 = 28.12.2026 22:00 UTC, 1782856800 = 30.06.2026 22:00 UTC
$berlin = ['28.12.2026 23:00', '01.07.2026 00:00', 1798581600];

$checks = [
    'Ohne TIMEZONE gilt Europe/Berlin, mit Sommerzeit' => timesAfterBootstrap() === $berlin,
    'TIMEZONE aus config.php hat Vorrang' => (timesAfterBootstrap("define('TIMEZONE', 'Europe/London'); ")[0] ?? '') === '28.12.2026 22:00',
    'Ungueltige TIMEZONE faellt auf Europe/Berlin zurueck' => timesAfterBootstrap("define('TIMEZONE', 'Mars/Base'); ") === $berlin,
];

$allPass = true;
foreach ($checks as $name => $passed) {
    echo ($passed ? '  ✅ ' : '  ❌ ') . $name . "\n";
    $allPass = $allPass && $passed;
}

echo "\n" . ($allPass ? 'ALL CHECKS PASSED' : 'SOME CHECKS FAILED') . "\n";
exit($allPass ? 0 : 1);
