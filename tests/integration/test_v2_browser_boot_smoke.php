<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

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

function findAvailablePort(int $start, int $end): int {
    for ($port = $start; $port <= $end; $port++) {
        $socket = @stream_socket_server("tcp://127.0.0.1:{$port}", $errno, $error);
        if ($socket !== false) {
            fclose($socket);
            return $port;
        }
    }

    throw new RuntimeException('Kein freier Port für den Browser-Smoke-Test gefunden.');
}

function startPhpServer(string $root, int $port) {
    $nullDevice = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? 'NUL' : '/dev/null';
    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['file', $nullDevice, 'a'],
        2 => ['file', $nullDevice, 'a'],
    ];

    $command = escapeshellarg(PHP_BINARY)
        . ' -S 127.0.0.1:' . $port
        . ' -t ' . escapeshellarg($root);

    // bypass_shell: sonst beendet proc_terminate() unter Windows nur cmd.exe und php -S bleibt verwaist.
    $process = proc_open($command, $descriptorSpec, $pipes, $root, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('PHP Built-in Server konnte nicht gestartet werden.');
    }

    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }

    return $process;
}

function stopPhpServer($process): void {
    if (is_resource($process)) {
        @proc_terminate($process);
    }
}

function waitForServer(string $url): void {
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $context = stream_context_create([
            'http' => [
                'timeout' => 1,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if (is_string($body) && $body !== '') {
            return;
        }
        usleep(100000);
    }

    throw new RuntimeException('Lokaler PHP-Server hat nicht rechtzeitig geantwortet.');
}

function findHeadlessBrowserBinary(): string {
    $candidates = [];
    if ($custom = getenv('INFO_HUB_BROWSER_BIN')) {
        $candidates[] = $custom;
    }

    $candidates = array_merge($candidates, [
        'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
        'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
    ]);

    foreach ($candidates as $candidate) {
        if ($candidate !== '' && is_file($candidate)) {
            return $candidate;
        }
    }

    throw new RuntimeException('Kein headless Browser gefunden. Setze INFO_HUB_BROWSER_BIN auf Edge oder Chrome.');
}

function dumpDomWithBrowser(string $browserBinary, string $url, int $timeoutSeconds = 60): string {
    // Eigenes Profil: sonst kann sich der Headless-Browser an eine laufende Browser-Instanz haengen.
    $profileDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'infohub-browser-' . bin2hex(random_bytes(4));
    $outputFile = tempnam(sys_get_temp_dir(), 'infohub-dom-');

    $command = escapeshellarg($browserBinary)
        . ' --headless --disable-gpu --no-first-run --no-default-browser-check'
        // Edge startet sich unter Windows sonst ueber eine Kompatibilitaetsschicht neu und verliert stdout.
        . ' --edge-skip-compat-layer-relaunch'
        . ' --user-data-dir=' . escapeshellarg($profileDir)
        . ' --virtual-time-budget=4000 --dump-dom '
        . escapeshellarg($url);

    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['file', $outputFile, 'w'],
        2 => ['file', $outputFile . '.err', 'w'],
    ], $pipes, null, null, ['bypass_shell' => true]);

    if (!is_resource($process)) {
        throw new RuntimeException('Headless-Browser konnte nicht gestartet werden.');
    }
    fclose($pipes[0]);

    $deadline = microtime(true) + $timeoutSeconds;
    while (proc_get_status($process)['running'] && microtime(true) < $deadline) {
        usleep(200000);
    }
    $timedOut = proc_get_status($process)['running'];
    if ($timedOut) {
        proc_terminate($process);
    }
    proc_close($process);

    $output = (string) @file_get_contents($outputFile);
    @unlink($outputFile);
    @unlink($outputFile . '.err');
    removeDirectory($profileDir);

    if ($timedOut) {
        throw new RuntimeException("Headless-Browser hat nach {$timeoutSeconds}s nicht geantwortet.");
    }
    if (trim($output) === '') {
        throw new RuntimeException('Headless-Browser lieferte keinen DOM-Output zurück.');
    }

    $doctypePos = stripos($output, '<!DOCTYPE html');
    $htmlPos = stripos($output, '<html');
    $startPos = $doctypePos !== false ? $doctypePos : $htmlPos;
    if ($startPos !== false && $startPos > 0) {
        $output = substr($output, $startPos);
    }

    return $output;
}

function removeDirectory(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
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