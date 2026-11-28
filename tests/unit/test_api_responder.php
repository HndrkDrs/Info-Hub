<?php

declare(strict_types=1);

require_once __DIR__ . '/../../backend/api/ApiResponder.php';

function responderCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

/**
 * Faengt die Ausgabe einer ApiResponder-Methode ab und dekodiert sie.
 */
function respond(callable $call): array {
    ob_start();
    $call(new ApiResponder());
    return json_decode((string) ob_get_clean(), true) ?? [];
}

$checks = [
    'Validierungsfehler: error aus errors abgeleitet' => respond(static fn(ApiResponder $r) => $r->result(['success' => false, 'errors' => ['A fehlt', 'B ungültig']]))['error'] === 'A fehlt, B ungültig',
    'Validierungsfehler: errors bleibt erhalten' => respond(static fn(ApiResponder $r) => $r->result(['success' => false, 'errors' => ['A fehlt']]))['errors'] === ['A fehlt'],
    'Service-Fehler: error aus message abgeleitet' => respond(static fn(ApiResponder $r) => $r->result(['success' => false, 'message' => 'Email nicht gefunden']))['error'] === 'Email nicht gefunden',
    'Explizites error bleibt unveraendert' => respond(static fn(ApiResponder $r) => $r->json(['success' => false, 'error' => 'Konkret', 'message' => 'Anders'], 400))['error'] === 'Konkret',
    'Fehler ohne Angaben bekommt Fallback' => respond(static fn(ApiResponder $r) => $r->json(['success' => false], 404))['error'] === 'Unbekannter Fehler',
    'Erfolg bekommt kein error' => !array_key_exists('error', respond(static fn(ApiResponder $r) => $r->success(['tile' => []]))),
];

echo "=== API RESPONDER UNIT TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!responderCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
