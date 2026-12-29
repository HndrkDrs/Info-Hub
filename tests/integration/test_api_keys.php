<?php

declare(strict_types=1);

/**
 * API-Schluessel: Erzeugen, Pruefen, Widerrufen und die Admin-Actions dazu.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';
require_once dirname(__DIR__) . '/api_endpoint_test_helper.php';

$storage = new StorageService('api_keys.json');
$keys = new ApiKeyService($storage);
$file = static fn(): string => (string) @file_get_contents($storage->getFilePath());
$checks = [];

// Service
$created = $keys->create('  Claude  ', 'admin@example.com');
$token = $created['token'] ?? '';
$checks['create liefert den Schlüssel im Klartext'] = $created['success'] === true && preg_match('/^ih_[A-Za-z0-9_-]{43}$/', $token) === 1;
$checks['Name ist getrimmt, Ersteller vermerkt'] = $created['key']['name'] === 'Claude' && $created['key']['createdBy'] === 'admin@example.com';
$checks['Datei enthält weder Schlüssel noch dessen Kern'] = $file() !== '' && !str_contains($file(), $token) && !str_contains($file(), substr($token, 3, 20));
$listed = $keys->list();
$checks['list verrät weder Schlüssel noch Hash'] = count($listed) === 1 && !array_key_exists('hash', $listed[0]) && !str_contains(json_encode($listed), $token);
$checks['list zeigt die letzten 4 Zeichen'] = $listed[0]['hint'] === substr($token, -4);
$checks['Neuer Schlüssel ist unbenutzt'] = $listed[0]['lastUsed'] === null;

$checks['authenticate findet den Schlüssel'] = ($keys->authenticate($token)['name'] ?? '') === 'Claude';
$checks['authenticate vermerkt die Nutzung'] = $keys->list()[0]['lastUsed'] !== null;
foreach (['leer' => '', 'nur Präfix' => 'ih_', 'falsch' => 'ih_' . str_repeat('a', 43), 'gekürzt' => substr($token, 0, -1), 'Hash statt Schlüssel' => hash('sha256', $token)] as $label => $wrong) {
    $checks["authenticate lehnt ab: $label"] = $keys->authenticate($wrong) === null;
}

$checks['Leerer Name abgelehnt'] = $keys->create('  ', 'admin@example.com')['success'] === false;
$checks['Zu langer Name abgelehnt'] = $keys->create(str_repeat('x', 61), 'admin@example.com')['success'] === false;
$checks['Doppelter Name abgelehnt'] = $keys->create('claude', 'admin@example.com')['success'] === false;

$second = $keys->create('Zweiter', 'ADMIN2@example.com');
$checks['revoke entfernt nur diesen Schlüssel'] = $keys->revoke($created['key']['id'])['success'] === true
    && $keys->authenticate($token) === null && $keys->authenticate($second['token']) !== null;
$checks['revoke unbekannt: Fehler'] = $keys->revoke('weg')['success'] === false;
$checks['revokeCreatedBy ignoriert Groß-/Kleinschreibung'] = $keys->revokeCreatedBy('admin2@example.com') === 1 && $keys->list() === [];

// Endpunkte
seedAuthenticatedApiSession('admin@example.com');
(new StorageService('auth.json'))->write(['emails' => ['admin@example.com', 'zwei@example.com'], 'invites' => []]);
$post = static fn(string $action, array $data = []): array => runApiRequest([], ['action' => $action, 'csrf_token' => 'test_csrf_token_123'] + $data, [], 'POST');

$checks['get_api_keys: leer'] = runApiRequest(['action' => 'get_api_keys'])['json'] === ['success' => true, 'keys' => []];
foreach (['create_api_key', 'revoke_api_key'] as $action) {
    $checks["$action per GET: 405"] = runApiRequest(['action' => $action])['status'] === 405;
    $checks["$action ohne CSRF-Token: 403"] = runApiRequest([], ['action' => $action], [], 'POST')['status'] === 403;
}
$made = $post('create_api_key', ['name' => 'Editor-KI']);
$checks['create_api_key: Schlüssel einmalig, Ersteller aus der Session'] = $made['status'] === 200 && str_starts_with($made['json']['token'], 'ih_')
    && $made['json']['key']['createdBy'] === 'admin@example.com' && count($made['json']['keys']) === 1;
$checks['get_api_keys enthält den Schlüssel nicht'] = !str_contains(runApiRequest(['action' => 'get_api_keys'])['output'], $made['json']['token']);
$checks['create_api_key ohne Name: 400'] = $post('create_api_key')['status'] === 400;
$checks['revoke_api_key'] = $post('revoke_api_key', ['id' => $made['json']['key']['id']])['json']['keys'] === [];

// Ein entfernter Admin darf ueber seinen Schluessel keinen Zugriff behalten
$_SESSION['auth_email'] = 'zwei@example.com';
$orphan = $post('create_api_key', ['name' => 'Von zwei'])['json']['token'];
$_SESSION['auth_email'] = 'admin@example.com';
$own = $post('create_api_key', ['name' => 'Von admin'])['json']['token'];
$removed = $post('remove_admin_email', ['email' => 'zwei@example.com']);
$checks['Admin entfernen sperrt dessen Schlüssel'] = $removed['status'] === 200 && $removed['json']['revokedKeys'] === 1
    && $keys->authenticate($orphan) === null && $keys->authenticate($own) !== null;
$post('remove_admin_email', ['email' => 'admin@example.com']); // letzter Admin: wird abgelehnt
$checks['Abgelehntes Entfernen sperrt nichts'] = $keys->authenticate($own) !== null;

// Schluessel gehoeren wie auth.json nicht in Backups
$snapshot = (new BackupService())->createSnapshot('test');
$checks['Backup enthält keine Schlüssel'] = is_array($snapshot) && glob(RuntimePaths::backend() . '/archive/packages/*/data/api_keys.json') === [];

$allPass = true;
foreach ($checks as $name => $passed) {
    echo ($passed ? '  ✅ ' : '  ❌ ') . $name . "\n";
    $allPass = $allPass && $passed;
}
echo "\n" . ($allPass ? 'ALL CHECKS PASSED' : 'SOME CHECKS FAILED') . "\n";
exit($allPass ? 0 : 1);
