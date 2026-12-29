<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/browser_test_helper.php';

$page = static fn(string $id, ?string $parentId, int $position, array $extra = []): array => $extra + [
    'id' => $id, 'title' => ucfirst($id), 'menuTitle' => '', 'slug' => $id, 'parentId' => $parentId,
    'position' => $position, 'inMenu' => true, 'visible' => true, 'visibilitySchedule' => [],
];
$tile = static fn(string $id, ?string $pageId, array $data = [], string $type = 'infobox'): array => [
    'id' => $id, 'type' => $type, 'position' => 10, 'size' => 'full', 'style' => 'card', 'pageId' => $pageId,
    'data' => $data + ['title' => $id, 'showTitle' => true, 'description' => str_repeat("Zeile\n", 80)],
];

(new StorageService('settings.json'))->write([
    'site' => ['title' => 'Testseite'],
    'theme' => ['narrowLayout' => true],
    'legal' => ['enabled' => true, 'imprint' => ['mode' => 'text', 'text' => '<p>Impressumstext</p>'], 'privacy' => ['mode' => 'off']],
]);
(new StorageService('pages.json'))->write([
    $page('freizeit', null, 10),
    $page('anmeldung', 'freizeit', 10),
    $page('vorbei', null, 20, ['visibilitySchedule' => ['showUntil' => '2020-01-01T00:00']]),
    $page('vorbeikind', 'vorbei', 10),
]);
(new StorageService('tiles.json'))->write([
    $tile('start', null), $tile('a', 'freizeit'), $tile('b', 'anmeldung'), $tile('c', 'vorbeikind'),
    // Zeitgesteuerte Kachel auf einer inaktiven Seite: scheduled-visibility.js darf die Seite nicht einblenden
    ['visibilitySchedule' => ['showFrom' => '2020-01-01T00:00']] + $tile('d', 'freizeit'),
    ['position' => 20] + $tile('linkda', null, ['page' => 'freizeit'], 'pagelink'),
    ['position' => 30] + $tile('linkweg', null, ['page' => 'vorbei'], 'pagelink'),
]);

finishBrowserTest(runBrowserHarness('multipage_site.php', 8031));
