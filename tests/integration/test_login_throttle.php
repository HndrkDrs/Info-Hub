<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/core/LogService.php';
require_once __DIR__ . '/../../backend/core/StorageService.php';
require_once __DIR__ . '/../../backend/core/LoginThrottle.php';

function throttleCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

$now = 1_000_000;
$clock = static function() use (&$now): int {
    return $now;
};
$storage = new StorageService('login_throttle.json');
$createThrottle = static fn(): LoginThrottle => new LoginThrottle($storage, 3, 600, 5, 900, $clock);

$checks = [];
$throttle = $createThrottle();

// Fehlversuche je IP
$checks['Erster Fehlversuch: noch 2'] = $throttle->registerFailure('203.0.113.7') === 2;
$checks['Zweiter Fehlversuch: noch 1'] = $throttle->registerFailure('203.0.113.7') === 1;
$checks['Noch nicht gesperrt'] = $throttle->lockedSeconds('203.0.113.7') === 0;
$checks['Dritter Fehlversuch sperrt'] = $throttle->registerFailure('203.0.113.7') === 0;
$checks['Sperre dauert 600s'] = $throttle->lockedSeconds('203.0.113.7') === 600;
$checks['Sperre gilt auch fuer neue Instanz (neue Session)'] = $createThrottle()->lockedSeconds('203.0.113.7') === 600;
$checks['Andere IP ist nicht betroffen'] = $throttle->lockedSeconds('198.51.100.1') === 0;

$now += 601;
$checks['Sperre laeuft ab'] = $throttle->lockedSeconds('203.0.113.7') === 0;
$checks['Nach Ablauf wieder volle Versuche'] = $throttle->registerFailure('203.0.113.7') === 2;

$now += 601;
$throttle->registerFailure('198.51.100.1');
$now += 601;
$checks['Alte Fehlversuche verfallen nach dem Zeitfenster'] = $throttle->registerFailure('198.51.100.1') === 2;

$throttle->clearFailures('198.51.100.1');
$checks['clearFailures setzt zurueck'] = $throttle->registerFailure('198.51.100.1') === 2;

// Code-Anforderungen je Adresse
$allowed = 0;
for ($i = 0; $i < 6; $i++) {
    if ($throttle->allowCodeRequest('Admin@Example.com ')) {
        $allowed++;
    }
}
$checks['Hoechstens 5 Codes pro Fenster'] = $allowed === 5;
$checks['Adresse wird normalisiert'] = $throttle->allowCodeRequest('admin@example.com') === false;
$checks['Andere Adresse unabhaengig'] = $throttle->allowCodeRequest('other@example.com') === true;
$now += 901;
$checks['Code-Limit verfaellt nach dem Fenster'] = $throttle->allowCodeRequest('admin@example.com') === true;

// Datenschutz
$raw = (string) file_get_contents($storage->getFilePath());
$checks['Datei enthaelt keine Klartext-IPs oder Adressen'] = strpos($raw, '203.0.113.7') === false
    && strpos($raw, '198.51.100.1') === false
    && stripos($raw, 'example.com') === false;

echo "=== LOGIN THROTTLE TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!throttleCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
