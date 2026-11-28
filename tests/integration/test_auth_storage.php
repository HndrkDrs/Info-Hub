<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/core/LogService.php';
require_once __DIR__ . '/../../backend/core/StorageService.php';
require_once __DIR__ . '/../../backend/core/AuthService.php';
require_once __DIR__ . '/../../backend/core/BackupService.php';

/**
 * Admins/Einladungen liegen in auth.json: Migration aus settings.json und
 * Unabhaengigkeit von Backup-Restores.
 */

function authStorageCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

$settingsStorage = new StorageService('settings.json');
$authStorage = new StorageService('auth.json');
$authFile = $authStorage->getFilePath();
$checks = [];

// 1) Migration aus dem Altformat (einzelne Adresse + leere Eintraege)
@unlink($authFile);
$settings = $settingsStorage->read();
$settings['site']['title'] = 'Migrationstest';
$settings['auth'] = ['email' => 'old@example.com', 'emails' => [''], 'invites' => []];
$settingsStorage->write($settings);

$auth = new AuthService($settingsStorage, $authStorage);
$checks['Migration uebernimmt Altadresse'] = $auth->getAdminEmails() === ['old@example.com'];
$checks['Migration legt auth.json an'] = file_exists($authFile) && ($authStorage->read()['emails'] ?? null) === ['old@example.com'];
$migratedSettings = $settingsStorage->read();
$checks['Migration entfernt auth aus settings.json'] = !array_key_exists('auth', $migratedSettings);
$checks['Migration laesst uebrige Settings unveraendert'] = ($migratedSettings['site']['title'] ?? '') === 'Migrationstest';

// 2) Spaeter auftauchender Altbestand wird ignoriert und entfernt
$authStorage->write(['emails' => ['admin@example.com'], 'invites' => []]);
$settings = $settingsStorage->read();
$settings['auth'] = ['emails' => ['intruder@example.com'], 'invites' => []];
$settingsStorage->write($settings);
$checks['Altbestand in settings.json wird ignoriert'] = $auth->getAdminEmails() === ['admin@example.com'];
$checks['Altbestand in settings.json wird entfernt'] = !array_key_exists('auth', $settingsStorage->read());

// 3) Backup-Restore veraendert keine Zugaenge
$backup = new BackupService(new StorageService('tiles.json'), $settingsStorage, new FileSystemService());
$authStorage->write(['emails' => ['admin@example.com', 'removed@example.com'], 'invites' => []]);
$snapshot = $backup->createSnapshot('test');
$checks['Snapshot wurde erstellt'] = is_array($snapshot) && !empty($snapshot['id']);
$snapshotFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RuntimePaths::archive(), FilesystemIterator::SKIP_DOTS));
$containsAuth = false;
foreach ($snapshotFiles as $file) {
    if ($file->getFilename() === 'auth.json') {
        $containsAuth = true;
    }
}
$checks['Snapshot enthaelt keine auth.json'] = !$containsAuth;

$auth->removeAdminEmail('removed@example.com');
$restore = $backup->restoreBackup($snapshot['id'], 'all');
$checks['Restore erfolgreich'] = !empty($restore['success']);
$checks['Restore setzt entfernten Admin nicht zurueck'] = $auth->getAdminEmails() === ['admin@example.com'];

// 4) Backup im Altformat (settings.json mit auth-Block)
$settings = $settingsStorage->read();
$settings['auth'] = ['emails' => ['removed@example.com'], 'invites' => []];
$settingsStorage->write($settings);
$legacySnapshot = $backup->createSnapshot('legacy');
$settingsStorage->write(array_diff_key($settings, ['auth' => true]));
$backup->restoreBackup($legacySnapshot['id'], 'editor');
$checks['Altformat-Backup: Admins bleiben aus auth.json'] = $auth->getAdminEmails() === ['admin@example.com'];
$checks['Altformat-Backup: auth-Block wird danach entfernt'] = !array_key_exists('auth', $settingsStorage->read());

echo "=== AUTH STORAGE TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!authStorageCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
