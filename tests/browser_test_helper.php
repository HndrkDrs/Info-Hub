<?php

declare(strict_types=1);

/**
 * Gemeinsamer Helper fuer Browser-Tests: PHP Built-in Server und Headless-Browser.
 *
 * Browser-Tests laufen parallel, deshalb nutzt jeder einen eigenen Portbereich.
 */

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

function dumpDomWithBrowser(string $browserBinary, string $url, int $timeoutSeconds = 60, int $virtualTimeMs = 4000): string {
    // Eigenes Profil: sonst kann sich der Headless-Browser an eine laufende Browser-Instanz haengen.
    $profileDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'infohub-browser-' . bin2hex(random_bytes(4));
    $outputFile = tempnam(sys_get_temp_dir(), 'infohub-dom-');

    $command = escapeshellarg($browserBinary)
        . ' --headless --disable-gpu --no-first-run --no-default-browser-check'
        // Edge startet sich unter Windows sonst ueber eine Kompatibilitaetsschicht neu und verliert stdout.
        . ' --edge-skip-compat-layer-relaunch'
        . ' --user-data-dir=' . escapeshellarg($profileDir)
        . ' --virtual-time-budget=' . $virtualTimeMs . ' --dump-dom '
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

/**
 * Laedt eine Harness-Seite aus tests/browser/ und liefert die Ergebnisse, die sie als JSON
 * in <html data-results> ablegt: ['Name der Pruefung' => true|false|"Fehlertext"].
 */
function runBrowserHarness(string $harness, int $portStart, int $virtualTimeMs = 4000): array {
    $root = dirname(__DIR__);
    $port = findAvailablePort($portStart, $portStart + 9);
    $server = startPhpServer($root, $port);
    // Shutdown-Funktion statt finally, siehe test_v2_browser_boot_smoke.php
    register_shutdown_function('stopPhpServer', $server);

    $url = "http://127.0.0.1:{$port}/tests/browser/{$harness}";
    waitForServer($url);
    $html = dumpDomWithBrowser(findHeadlessBrowserBinary(), $url, 60, $virtualTimeMs);

    if (preg_match('/<html[^>]*\bdata-results="([^"]*)"/', $html, $matches) !== 1) {
        throw new RuntimeException('Harness lieferte keine Ergebnisse: ' . substr($html, 0, 300));
    }
    $results = json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true);
    if (!is_array($results) || $results === []) {
        throw new RuntimeException('Harness-Ergebnisse sind nicht lesbar');
    }

    return $results;
}

/**
 * Gibt die Ergebnisse aus und beendet den Test mit passendem Exit-Code.
 */
function finishBrowserTest(array $results): never {
    $allPass = true;
    foreach ($results as $name => $result) {
        $passed = $result === true;
        echo ($passed ? '  ✅ ' : '  ❌ ') . $name . ($passed ? '' : ' -> ' . json_encode($result, JSON_UNESCAPED_UNICODE)) . "\n";
        $allPass = $allPass && $passed;
    }
    echo "\n" . ($allPass ? 'ALL CHECKS PASSED' : 'SOME CHECKS FAILED') . "\n";
    exit($allPass ? 0 : 1);
}
