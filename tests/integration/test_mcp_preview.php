<?php

declare(strict_types=1);

/**
 * Vorschau ueber MCP: signierte Adresse ohne Login, Bilder aus dem Browser auf dem Server oder vom Screenshot-Dienst.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/mcp_test_helper.php';
require_once dirname(__DIR__) . '/browser_test_helper.php';

(new StorageService('settings.json'))->write(['site' => ['title' => 'Testseite'], 'theme' => ['backgroundColor' => '#ffffff', 'accentColor' => '#ff0000']]);
(new StorageService('pages.json'))->write([
    ['id' => 'page_rot', 'title' => 'Rote Seite', 'slug' => 'rote-seite', 'parentId' => null, 'position' => 10, 'inMenu' => true, 'visible' => true],
    ['id' => 'page_weg', 'title' => 'Versteckt', 'slug' => 'versteckt', 'parentId' => null, 'position' => 20, 'inMenu' => true, 'visible' => false],
    ['id' => 'page_kind', 'title' => 'Kind', 'slug' => 'kind', 'parentId' => 'page_weg', 'position' => 10, 'inMenu' => true, 'visible' => true],
    ['id' => 'page_bald', 'title' => 'Bald', 'slug' => 'bald', 'parentId' => null, 'position' => 30, 'inMenu' => true, 'visible' => true, 'visibilitySchedule' => ['showFrom' => '2099-01-01T00:00']],
]);
$tile = static fn(string $id, ?string $page, int $position, string $color): array => ['id' => $id, 'type' => 'infobox', 'pageId' => $page, 'position' => $position, 'size' => 'full', 'style' => 'card',
    'colorScheme' => $color, 'visible' => true, 'data' => ['title' => "Kachel $id", 'showTitle' => true, 'description' => str_repeat("Zeile\n", 60)]];
$tiles = [$tile('unveroeffentlicht', null, 10, 'default')];
foreach (range(1, 3) as $i) {
    $tiles[] = $tile("rot$i", 'page_rot', $i * 10, $i === 3 ? 'default' : 'accent1');
}
(new StorageService('tiles.json'))->write($tiles);

$port = findAvailablePort(8131, 8135);
register_shutdown_function('stopPhpServer', startPhpServer(dirname(__DIR__, 2), $port));
waitForServer("http://127.0.0.1:$port/assets/js/v2/toast.js");
// Die Adresse der Vorschau richtet sich nach dem Aufruf von mcp.php
$_SERVER['HTTP_HOST'] = "127.0.0.1:$port";
$_SERVER['SCRIPT_NAME'] = '/backend/mcp.php';

/** @return array{status: int, head: string, body: string} */
$get = static function(string $url): array {
    $headers = [];
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HEADERFUNCTION => static function($curl, string $line) use (&$headers): int {
        $headers[] = $line;
        return strlen($line);
    }]);
    $body = (string) curl_exec($curl);
    return ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'head' => implode('', $headers), 'body' => $body];
};
$preview = static function(McpTestClient $mcp, array $arguments = []): array {
    $result = $mcp->request('tools/call', ['name' => 'preview_page', 'arguments' => (object) $arguments])['json']['result'];
    $image = $result['content'][1] ?? null;
    return ['error' => $result['isError'], 'text' => $result['content'][0]['text'], 'data' => json_decode($result['content'][0]['text'], true), 'image' => $image,
        'size' => $image === null ? null : array_slice(getimagesizefromstring(base64_decode($image['data'])), 0, 2)];
};
/** Anteil der Bildpunkte in einer Farbe, die $matches(rot, gruen, blau) erkennt */
$share = static function(array $image, callable $matches): float {
    $picture = imagecreatefromstring(base64_decode($image['data']));
    $found = $total = 0;
    for ($x = 0; $x < imagesx($picture); $x += 3) {
        for ($y = 0; $y < imagesy($picture) * 0.97; $y += 3) {
            $color = imagecolorat($picture, $x, $y);
            $total++;
            $found += $matches(($color >> 16) & 255, ($color >> 8) & 255, $color & 255) ? 1 : 0;
        }
    }
    return $found / $total;
};
$redShare = static fn(array $image): float => $share($image, static fn(int $r, int $g, int $b): bool => $r > 200 && $g < 90 && $b < 90);
$darkShare = static fn(array $image): float => $share($image, static fn(int $r, int $g, int $b): bool => max($r, $g, $b) < 120);
$checks = [];

// Ohne eingerichteten Browser oder Dienst: nur die Adresse
$mcp = new McpTestClient('Claude');
$plain = $preview($mcp, ['page' => 'page_rot']);
$checks['Ohne Browser: Adresse und Hinweis statt Bild'] = !$plain['error'] && $plain['image'] === null && str_contains($plain['data']['note'], 'SCREENSHOT_BROWSER') ? true : $plain;
$url = $plain['data']['url'];
$checks['Adresse zeigt auf die Unterseite'] = str_starts_with($url, "http://127.0.0.1:$port/backend/preview.php?token=") && str_ends_with($url, '#/rote-seite') ? true : $url;

// Zugang zur Vorschau
$page = $get(strtok($url, '#'));
$checks['Vorschau ohne Login zeigt den unveröffentlichten Stand'] = $page['status'] === 200 && str_contains($page['body'], 'Kachel unveroeffentlicht') && str_contains($page['head'], 'text/html');
$checks['Vorschau: nicht zwischenspeichern, nicht indexieren, keine Session'] = stripos($page['head'], 'no-store') !== false && stripos($page['head'], 'noindex') !== false && stripos($page['head'], 'Set-Cookie') === false ? true : $page['head'];
$checks['Vorschau lässt ausgeblendete Seiten weg'] = !str_contains($page['body'], 'Versteckt');
$token = substr(strstr(strtok($url, '#'), '='), 1);
[$keyId, $expires, $signature] = explode('.', $token);
$denied = [
    'ohne Token' => '',
    'abgelaufen verlängert' => "?token=$keyId." . ($expires + 60) . ".$signature",
    'fremder Schlüssel' => "?token=key_000000000000.$expires.$signature",
    'Unsinn' => '?token=a',
    'Liste' => '?token[]=a',
];
foreach ($denied as $label => $query) {
    $response = $get("http://127.0.0.1:$port/backend/preview.php$query");
    $checks["Vorschau $label: 403"] = $response['status'] === 403 && !str_contains($response['body'], 'Kachel') ? true : $response['status'];
}
$service = new PreviewService($mcp->container->apiKeyService());
$checks['Token gilt 15 Minuten'] = $service->isValid($service->createToken($keyId, time() + 1)) && !$service->isValid($service->createToken($keyId, time() - 1)) && abs($expires - time() - 900) < 30;

foreach (['page_weg' => 'ausgeblendet', 'page_kind' => 'ausgeblendet', 'page_bald' => 'Zeitsteuerung', 'gibtsnicht' => 'gibt es nicht'] as $id => $reason) {
    $response = $preview($mcp, ['page' => $id]);
    $checks["Seite $id: verständlicher Fehler"] = $response['error'] && str_contains($response['text'], $reason) ? true : $response['text'];
}
$checks['Unbekanntes Gerät abgelehnt'] = $preview($mcp, ['device' => 'uhr'])['error'];

// Browser auf dem Server
define('SCREENSHOT_BROWSER', findHeadlessBrowserBinary());
$local = new McpTestClient('Lokal');
$home = $preview($local);
$red = $preview($local, ['page' => 'page_rot']);
$end = $preview($local, ['page' => 'page_rot', 'part' => 9]);
$phone = $preview($local, ['page' => 'page_rot', 'device' => 'mobile']);
if ($target = getenv('PREVIEW_IMAGE_DIR')) {
    foreach (compact('home', 'red', 'end', 'phone') as $name => $shot) {
        file_put_contents("$target/$name.jpg", base64_decode($shot['image']['data'] ?? ''));
    }
}
$checks['Bild vom Computer'] = !$home['error'] && $home['image']['type'] === 'image' && $home['image']['mimeType'] === 'image/jpeg' && $home['size'] === [1280, 1428] ? true : [$home['text'], $home['size']];
$checks['Bild vom Handy'] = $phone['size'] === [585, 1542] ? true : [$phone['text'], $phone['size']];
$checks['Startseite nur mit rotem Kopf, Unterseite mit roten Kacheln'] = $redShare($home['image']) < 0.2 && $redShare($red['image']) > 0.4 ? true : [$redShare($home['image']), $redShare($red['image'])];
// Die Kachel blendet beim Oeffnen ein. Aufgenommen wird erst danach.
$checks['Text der Startseite ist lesbar, nicht halb eingeblendet'] = $darkShare($home['image']) > 0.002 ? true : $darkShare($home['image']);
$checks['Handybild zeigt dieselbe Unterseite'] = $redShare($phone['image']) > 0.4 ? true : $redShare($phone['image']);
$checks['Weiterer Ausschnitt zeigt das Seitenende'] = $redShare($end['image']) < $redShare($red['image']) - 0.2 ? true : [$redShare($end['image']), $redShare($red['image'])];
$checks['Vorschau legt kein Backup an'] = (new BackupService())->listBackups() === [];
$checks['Keine Reste im Temp-Verzeichnis'] = glob(sys_get_temp_dir() . '/infohub-shot-*') === [];
$broken = new ScreenshotService(['browser' => '/gibt/es/nicht']);
$checks['Falscher Pfad: Fehlermeldung statt Absturz'] = $broken->isConfigured() && $broken->capture($url, 100, 100)['success'] === false;

// Dienst, nachgestellt
$log = RuntimePaths::data() . '/fake_service.json';
putenv("FAKE_SERVICE_LOG=$log");
$servicePort = findAvailablePort(8136, 8140);
$fake = proc_open([PHP_BINARY, '-S', "127.0.0.1:$servicePort", dirname(__DIR__) . '/fixtures/fake_screenshot_service.php'], [['pipe', 'r'], ['file', "$log.out", 'w'], ['file', "$log.err", 'w']], $pipes, null, null, ['bypass_shell' => true]);
register_shutdown_function('stopPhpServer', $fake);
waitForServer("http://127.0.0.1:$servicePort/ready");
$cloud = new ScreenshotService(['accountId' => 'konto', 'apiToken' => 'geheim', 'endpoint' => "http://127.0.0.1:$servicePort"]);
$shot = $cloud->capture('https://example.com/backend/preview.php?token=x', 1280, 1428, 1.0);
$requests = json_decode(file_get_contents($log), true);
$checks['Dienst: wartet bei Überlastung und versucht es noch einmal'] = $shot['success'] && count($requests) === 2 ? true : $shot;
$checks['Dienst: Adresse, Anmeldung, ohne Zwischenspeicher'] = $requests[1]['uri'] === '/client/v4/accounts/konto/browser-run/screenshot?cacheTTL=0' && $requests[1]['auth'] === 'Bearer geheim' ? true : $requests[1];
$checks['Dienst: Inhalt der Anfrage'] = $requests[1]['body']['url'] === 'https://example.com/backend/preview.php?token=x' && $requests[1]['body']['viewport'] === ['width' => 1280, 'height' => 1428, 'deviceScaleFactor' => 1] ? true : $requests[1]['body'];
$checks['Großes Bild wird unter die Grenze von claude.ai gebracht'] = strlen(base64_encode($shot['data'])) < 145000 && getimagesizefromstring($shot['data']) !== false ? true : strlen($shot['data']);
$refused = (new ScreenshotService(['accountId' => 'konto-ungueltig', 'apiToken' => 'geheim', 'endpoint' => "http://127.0.0.1:$servicePort"]))->capture('https://example.com/', 100, 100);
$checks['Dienst: Fehler kommt mit Grund an, ohne Zugangsdaten'] = !$refused['success'] && str_contains($refused['error'], 'Authentication error') && !str_contains($refused['error'], 'geheim') ? true : $refused;
$before = count(json_decode(file_get_contents($log), true));
$checks['Dienst: lokale Adresse wird nicht erst angefragt'] = !$cloud->capture("http://127.0.0.1:$port/", 100, 100)['success'] && count(json_decode(file_get_contents($log), true)) === $before;

// Widerruf sperrt auch schon ausgegebene Adressen
$mcp->container->apiKeyService()->revoke($keyId);
$checks['Widerrufener Schlüssel: Adresse gesperrt'] = $get(strtok($url, '#'))['status'] === 403;

$setup = file_get_contents(dirname(__DIR__, 2) . '/backend/setup.php');
$checks['.htaccess gibt preview.php frei'] = str_contains(file_get_contents(dirname(__DIR__, 2) . '/backend/.htaccess'), '|preview\.php)$"') && str_contains($setup, '|preview\.php)$"');

finishChecks($checks);
