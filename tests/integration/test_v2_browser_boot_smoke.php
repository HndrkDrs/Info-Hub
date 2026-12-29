<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/browser_test_helper.php';

$root = dirname(__DIR__, 2);

echo "=== V2 BROWSER BOOT SMOKE TEST ===\n\n";

$server = null;
$baseUrl = '';

// Fixture: eine Kachel, damit der Canvas etwas rendert (Sandbox startet leer).
file_put_contents(RuntimePaths::data() . '/tiles.json', json_encode([[
    'id' => 'tile_browser_smoke',
    'type' => 'infobox',
    'position' => 10,
    'size' => 'medium',
    'style' => 'card',
    'colorScheme' => 'default',
    'data' => ['title' => 'Browser Smoke', 'showTitle' => true, 'description' => 'Fixture'],
]], JSON_PRETTY_PRINT));

try {
    // Immer ein eigener Server: er erbt die Sandbox (INFOHUB_RUNTIME_ROOT) statt echte Daten zu nutzen.
    $port = findAvailablePort(8011, 8025);
    $server = startPhpServer($root, $port);
    // Shutdown-Funktion statt finally: exit() ueberspringt finally-Bloecke, dann bliebe php -S verwaist
    // und haelt unter Windows die Ausgabe-Pipe des Test-Runners offen.
    register_shutdown_function('stopPhpServer', $server);
    $baseUrl = "http://127.0.0.1:{$port}";
    waitForServer($baseUrl . '/tests/browser/v2_boot_smoke.php');

    $browserBinary = findHeadlessBrowserBinary();
    $targetUrl = $baseUrl . '/tests/browser/v2_boot_smoke.php?ts=' . rawurlencode((string) microtime(true));
    $html = dumpDomWithBrowser($browserBinary, $targetUrl);

    $dom = new DOMDocument('1.0', 'UTF-8');
    @$dom->loadHTML($html);

    $htmlEl = $dom->getElementsByTagName('html')->item(0);
    if (!$htmlEl instanceof DOMElement) {
        throw new RuntimeException('Headless-Browser lieferte kein HTML-Root zurück.');
    }

    $bootStatus = $htmlEl->getAttribute('data-v2-boot-status');
    $bootModules = $htmlEl->getAttribute('data-v2-boot-modules');
    $bootModuleUrls = $htmlEl->getAttribute('data-v2-boot-module-urls');
    $bootError = $htmlEl->getAttribute('data-v2-boot-error');

    $tileGrid = $dom->getElementById('tileGrid');
    $sessionDisplay = $dom->getElementById('sessionTimeDisplay');
    $bootScriptFound = strpos($html, 'boot.js?v=') !== false;
    $contentCheck = $htmlEl->getAttribute('data-v2-content-check');
    $tileScriptCheck = $htmlEl->getAttribute('data-v2-tile-script-check');
    $hiddenPanelDisplay = $htmlEl->getAttribute('data-v2-hidden-panel-display');
    $typePopupCount = (new DOMXPath($dom))->query("//div[@class='v2-type-popup']")->length;

    $checks = [
        'Headless browser binary found' => $browserBinary !== '',
        'Boot status is ready' => $bootStatus === 'ready',
        'Boot module list contains all V2 modules' => containsCsvValues($bootModules, ['state', 'api-client', 'media-picker', 'insert', 'drag-drop', 'edit-modal', 'settings', 'context-menu', 'canvas']),
        'Module URLs include cachebusters' => containsCacheBustedUrls($bootModuleUrls, ['state.js?v=', 'api-client.js?v=', 'media-picker.js?v=', 'insert.js?v=', 'drag-drop.js?v=', 'edit-modal.js?v=', 'settings.js?v=', 'context-menu.js?v=', 'canvas.js?v=']),
        'Boot error is empty' => $bootError === '',
        'Editor initializes exactly once' => $typePopupCount === 1,
        'Delete confirmation recognizes tiles with content' => $contentCheck === 'ok',
        'Tile scripts cope without page markup (Enter, click, Escape)' => $tileScriptCheck === 'ok',
        'Hidden toggle panels are not displayed' => $hiddenPanelDisplay === 'none',
        'HTML still contains module boot script' => $bootScriptFound,
        'Tile grid exists in browser DOM' => $tileGrid instanceof DOMElement,
        'Browser DOM contains rendered tile wrappers' => substr_count($html, 'v2-tile-wrapper') > 0,
        'Session timer was initialized by JS' => $sessionDisplay instanceof DOMElement && trim($sessionDisplay->textContent) !== '--',
    ];

    $allPass = true;
    foreach ($checks as $name => $passed) {
        echo ($passed ? '  ✅ ' : '  ❌ ') . $name . "\n";
        if (!$passed) {
            $allPass = false;
        }
    }

    if (!$allPass) {
        echo "\nBoot status: {$bootStatus}\n";
        echo "Boot modules: {$bootModules}\n";
        echo "Boot error: {$bootError}\n";
        echo "Type popups: {$typePopupCount}\n";
        echo "Content check: {$contentCheck}\n";
        echo "Tile scripts: {$tileScriptCheck}\n";
        echo "Hidden panel display: {$hiddenPanelDisplay}\n";
    }

    echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
    exit($allPass ? 0 : 1);
} catch (Throwable $e) {
    echo '  ❌ ' . $e->getMessage() . "\n";
    exit(1);
}

function containsCsvValues(string $csv, array $expectedValues): bool {
    $values = array_filter(array_map('trim', explode(',', $csv)), static function(string $value): bool {
        return $value !== '';
    });

    foreach ($expectedValues as $expectedValue) {
        if (!in_array($expectedValue, $values, true)) {
            return false;
        }
    }

    return true;
}

function containsCacheBustedUrls(string $joinedUrls, array $needles): bool {
    foreach ($needles as $needle) {
        if (strpos($joinedUrls, $needle) === false) {
            return false;
        }
    }

    return true;
}

function containsAnyCsvValues(string $csv, array $valuesToCheck): bool {
    $values = array_filter(array_map('trim', explode(',', $csv)), static function(string $value): bool {
        return $value !== '';
    });

    foreach ($valuesToCheck as $valueToCheck) {
        if (in_array($valueToCheck, $values, true)) {
            return true;
        }
    }

    return false;
}