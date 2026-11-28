<?php

declare(strict_types=1);

require_once __DIR__ . '/../../backend/core/SecurityHelper.php';

function legalTextCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

function sanitizeTimes(string $input, int $passes): string {
    $value = $input;
    for ($i = 0; $i < $passes; $i++) {
        $value = SecurityHelper::sanitizeLegalText($value);
    }
    return $value;
}

$plain = "Musterstraße 1\nJürgen Müller & Söhne\n\nKontakt: info@example.org";
$html = "<p>Verantwortlich: <strong>Jörg Weiß</strong></p>\n<ul><li>Eintrag ä</li></ul>";
$hostile = '<a href="javascript:alert(1)" onclick="x()">Link</a><script>alert(1)</script><img src="x" onerror="y()">';

$once = SecurityHelper::sanitizeLegalText($plain);

$checks = [
    'Umlaute und ß bleiben erhalten' => strpos($once, 'Musterstraße') !== false && strpos($once, 'Jürgen Müller') !== false,
    'Keine Latin-1-Fehlkodierung' => strpos($once, 'Ã') === false,
    'Zeilenumbrüche werden zu <br>' => $once === "Musterstraße 1<br>\nJürgen Müller &amp; Söhne<br><br>\nKontakt: info@example.org",
    'Klartext ist idempotent (3 Durchläufe)' => sanitizeTimes($plain, 3) === $once,
    'HTML-Eingabe ist idempotent (3 Durchläufe)' => sanitizeTimes($html, 3) === SecurityHelper::sanitizeLegalText($html),
    'Erlaubte Tags bleiben erhalten' => strpos(SecurityHelper::sanitizeLegalText($html), '<strong>Jörg Weiß</strong>') !== false,
    'javascript:-Links verlieren href' => strpos(SecurityHelper::sanitizeLegalText($hostile), 'javascript:') === false,
    'Event-Handler werden entfernt' => preg_match('/on(click|error)=/i', SecurityHelper::sanitizeLegalText($hostile)) === 0,
    'Nicht erlaubte Tags werden entfernt' => preg_match('/<(script|img)\b/i', SecurityHelper::sanitizeLegalText($hostile)) === 0,
    'Leere Eingabe bleibt leer' => SecurityHelper::sanitizeLegalText("  \n ") === '',
];

echo "=== LEGAL TEXT SANITIZER UNIT TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!legalTextCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
