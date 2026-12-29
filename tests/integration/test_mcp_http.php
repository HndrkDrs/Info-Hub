<?php

declare(strict_types=1);

/**
 * backend/mcp.php ueber echte HTTP-Requests: Header, gleichzeitige Aenderungen und die Freigabe in .htaccess.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/mcp_test_helper.php';
require_once dirname(__DIR__) . '/browser_test_helper.php';

$token = (new ApiKeyService())->create('HTTP', 'admin@example.com')['token'];
$checks = [];

// Der Server von PHP bearbeitet nur eine Anfrage zugleich. Mehrere Server auf denselben Daten ergeben echte Gleichzeitigkeit.
$urls = [];
for ($i = 0; $i < 4; $i++) {
    $port = findAvailablePort(8111 + $i * 5, 8115 + $i * 5);
    register_shutdown_function('stopPhpServer', startPhpServer(dirname(__DIR__, 2), $port));
    $urls[] = "http://127.0.0.1:$port/backend/mcp.php";
}
foreach ($urls as $url) {
    waitForServer(str_replace('backend/mcp.php', 'assets/js/v2/toast.js', $url));
}

/** Schickt alle Nachrichten gleichzeitig ab. @return array<int, array{status: int, head: string, body: string}> */
function sendParallel(array $urls, array $messages, array $headers): array {
    $sockets = [];
    foreach (array_values($messages) as $index => $message) {
        $url = parse_url($urls[$index % count($urls)]);
        $socket = stream_socket_client("tcp://{$url['host']}:{$url['port']}", $errno, $error, 10);
        stream_set_timeout($socket, 30);
        $lines = array_merge(["POST {$url['path']} HTTP/1.1", "Host: {$url['host']}:{$url['port']}", 'Connection: close', 'Content-Type: application/json', 'Accept: application/json, text/event-stream', 'Content-Length: ' . strlen($message)], $headers);
        fwrite($socket, implode("\r\n", $lines) . "\r\n\r\n" . $message);
        $sockets[] = $socket;
    }

    return array_map(static function($socket): array {
        [$head, $body] = explode("\r\n\r\n", (string) stream_get_contents($socket), 2) + ['', ''];
        return ['status' => (int) (explode(' ', $head)[1] ?? 0), 'head' => $head, 'body' => $body];
    }, $sockets);
}

$auth = ["Authorization: Bearer $token"];
$call = static fn(int $id, string $tool, array $arguments): string => json_encode(['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]]);

$ping = '{"jsonrpc":"2.0","id":1,"method":"ping"}';
$response = sendParallel($urls, [$ping], $auth)[0];
$checks['Antwort über HTTP'] = $response['status'] === 200 && $response['body'] === '{"jsonrpc":"2.0","id":1,"result":{}}' ? true : $response;
$checks['Genau ein Content-Type, keine Session'] = preg_match_all('/^Content-Type: application\/json\r?$/mi', $response['head']) === 1 && !str_contains($response['head'], 'Set-Cookie') ? true : $response['head'];
$denied = sendParallel($urls, [$ping], [])[0];
$checks['Ohne Schlüssel: 401'] = $denied['status'] === 401 && stripos($denied['head'], 'WWW-Authenticate: Bearer') !== false;
$accepted = sendParallel($urls, ['{"jsonrpc":"2.0","method":"notifications/initialized"}'], $auth)[0];
$checks['Benachrichtigung: 202 ohne Inhalt'] = $accepted['status'] === 202 && $accepted['body'] === '';

$messages = array_map(static fn(int $i): string => $call($i, 'save_tile', ['type' => 'infobox', 'data' => ['title' => "Kachel $i"]]), range(1, 24));
$responses = sendParallel($urls, $messages, $auth);
$failed = array_values(array_filter($responses, static fn(array $item): bool => $item['status'] !== 200 || (json_decode($item['body'], true)['result']['isError'] ?? true)));
$tiles = (new StorageService('tiles.json'))->read();
$titles = array_map(static fn(array $tile): string => $tile['data']['title'], $tiles);
$checks['24 gleichzeitige Aufrufe gelingen'] = $failed === [] ? true : $failed[0];
$checks['Keine Änderung geht verloren'] = count(array_intersect(array_map(static fn(int $i): string => "Kachel $i", range(1, 24)), $titles)) === 24 ? true : count($titles);
$checks['Jede Kachel hat ihre eigene Position'] = count(array_unique(array_column($tiles, 'position'))) === count($tiles);
$checks['Ein gemeinsames Backup für die Serie'] = count(array_filter((new BackupService())->listBackups(), static fn(array $backup): bool => $backup['reason'] === 'mcp')) === 1;

// Apache fehlt in der Testumgebung, deshalb wenigstens die Regeln selbst pruefen
$setup = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/backend/setup.php'));
$htaccess = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/backend/.htaccess'));
preg_match("/<<<'HTACCESS'\n(.*?)\nHTACCESS;/s", $setup, $embedded);
$checks['setup.php enthält dieselbe .htaccess'] = trim($embedded[1] ?? '') === trim($htaccess);
preg_match('/RewriteRule "(\^\(\?:login.*?)" - \[L\]/', $htaccess, $rule);
$allowed = static fn(string $path): bool => preg_match('#' . $rule[1] . '#', $path) === 1;
$checks['.htaccess gibt mcp.php frei, die Klassen dahinter nicht'] = $allowed('mcp.php') && !$allowed('api/McpServer.php') && !$allowed('xmcp.php');
$checks['.htaccess reicht den Authorization-Header weiter'] = str_contains($htaccess, '[E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]');

finishChecks($checks);
