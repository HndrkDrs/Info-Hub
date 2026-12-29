<?php

declare(strict_types=1);

/**
 * API-Vertrag der Seiten-Actions.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';
require_once dirname(__DIR__) . '/api_endpoint_test_helper.php';

seedAuthenticatedApiSession('admin@example.com');

function pagePost(string $action, array $data): array {
    $fields = array_map(static fn($value) => is_array($value) ? json_encode($value) : $value, $data);
    return runApiRequest([], ['action' => $action, 'csrf_token' => 'test_csrf_token_123'] + $fields, [], 'POST');
}

$checks = [];

$empty = runApiRequest(['action' => 'get_pages']);
$checks['get_pages: leere Liste'] = $empty['status'] === 200 && $empty['json']['pages'] === [];

foreach (['save_page', 'update_page_tree', 'delete_page', 'move_tiles'] as $action) {
    $checks["$action per GET: 405"] = runApiRequest(['action' => $action])['status'] === 405;
    $checks["$action ohne CSRF-Token: 403"] = runApiRequest([], ['action' => $action], [], 'POST')['status'] === 403;
}

$first = pagePost('save_page', ['page' => ['title' => 'Freizeit']]);
$parentId = $first['json']['page']['id'] ?? '';
$checks['save_page liefert Seite und Liste'] = $first['status'] === 200 && count($first['json']['pages']) === 1 && $first['json']['page']['slug'] === 'freizeit';
$child = pagePost('save_page', ['page' => ['title' => 'Anmeldung', 'parentId' => $parentId]]);
$childId = $child['json']['page']['id'] ?? '';
$invalid = pagePost('save_page', ['page' => ['title' => '']]);
$checks['save_page: Fehler als 400 mit Text'] = $invalid['status'] === 400 && $invalid['json']['error'] === 'Titel ist erforderlich';

$tree = pagePost('update_page_tree', ['pages' => [['id' => $childId, 'parentId' => null, 'position' => 1]]]);
$checks['update_page_tree liefert die neue Reihenfolge'] = $tree['status'] === 200 && array_column($tree['json']['pages'], 'id') === [$childId, $parentId];

$saved = pagePost('save_tile', ['tile' => ['type' => 'infobox', 'position' => 10, 'data' => ['title' => 'T', 'description' => 'x']]]);
$tileId = $saved['json']['tile']['id'] ?? '';
$move = pagePost('move_tiles', ['ids' => [$tileId], 'pageId' => $childId]);
$checks['move_tiles setzt die Seite'] = $move['status'] === 200 && ($move['json']['tiles'][0]['pageId'] ?? '') === $childId;
$checks['move_tiles ohne Kacheln: 400'] = pagePost('move_tiles', ['ids' => [], 'pageId' => $childId])['status'] === 400;

$refused = pagePost('delete_page', ['id' => $childId]);
$checks['delete_page mit Inhalt ohne mode: 400'] = $refused['status'] === 400 && count(runApiRequest(['action' => 'get_pages'])['json']['pages']) === 2;
$checks['delete_page mit unbekanntem mode: 400'] = pagePost('delete_page', ['id' => $childId, 'mode' => 'alles'])['status'] === 400;
$deleted = pagePost('delete_page', ['id' => $childId, 'mode' => 'move']);
$checks['delete_page move: Kachel landet auf der Startseite'] = $deleted['status'] === 200 && $deleted['json']['movedTiles'] === 1
    && !isset(runApiRequest(['action' => 'get_tile', 'id' => $tileId])['json']['tile']['pageId']);

$back = pagePost('move_tiles', ['ids' => [$tileId], 'pageId' => $parentId]);
$start = pagePost('move_tiles', ['ids' => [$tileId], 'pageId' => '']);
$checks['move_tiles mit leerer pageId: Startseite'] = $back['status'] === 200 && $start['status'] === 200 && !isset($start['json']['tiles'][0]['pageId']);

// Canvas einer Seite
pagePost('move_tiles', ['ids' => [$tileId], 'pageId' => $parentId]);
$canvasStart = runApiRequest(['action' => 'render_canvas_layout']);
$canvasPage = runApiRequest(['action' => 'render_canvas_layout', 'page' => $parentId]);
$canvasTiles = static fn(array $response): array => array_merge(...array_column($response['json']['sections'] ?? [], 'tileIds'));
$checks['render_canvas_layout ohne page: Startseite'] = $canvasStart['status'] === 200 && array_key_exists('pageId', $canvasStart['json']) && $canvasStart['json']['pageId'] === null
    && $canvasTiles($canvasStart) === [] && $canvasStart['json']['pageHeadHtml'] === '';
$checks['render_canvas_layout mit page: Kacheln, Menü und Titel der Seite'] = $canvasPage['status'] === 200 && $canvasPage['json']['pageId'] === $parentId
    && $canvasTiles($canvasPage) === [$tileId] && str_contains($canvasPage['json']['navHtml'], 'site-nav') && str_contains($canvasPage['json']['pageHeadHtml'], 'Freizeit');
$checks['render_canvas_layout mit unbekannter Seite: 404'] = runApiRequest(['action' => 'render_canvas_layout', 'page' => 'weg'])['status'] === 404;

$menu = pagePost('save_settings', ['settings' => ['site' => ['menuPosition' => 'above']]]);
$checks['Menüposition wird gespeichert'] = $menu['status'] === 200 && ((new StorageService('settings.json'))->read()['site']['menuPosition'] ?? '') === 'above';
pagePost('save_settings', ['settings' => ['site' => ['menuPosition' => 'links']]]);
$checks['Unbekannte Menüposition wird ignoriert'] = ((new StorageService('settings.json'))->read()['site']['menuPosition'] ?? '') === 'above';

$allPass = true;
foreach ($checks as $name => $passed) {
    echo ($passed ? '  ✅ ' : '  ❌ ') . $name . "\n";
    $allPass = $allPass && $passed;
}
echo "\n" . ($allPass ? 'ALL CHECKS PASSED' : 'SOME CHECKS FAILED') . "\n";
exit($allPass ? 0 : 1);
