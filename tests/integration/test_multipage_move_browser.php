<?php

declare(strict_types=1);

/**
 * Kacheln und Abschnitte auf andere Seiten verschieben, Seitenbaum sortieren. Ablauf: tests/browser/multipage_move.php
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/browser_test_helper.php';

$tile = static fn(string $id, ?string $pageId, int $position, string $type = 'infobox', array $data = []): array => [
    'id' => $id, 'type' => $type, 'position' => $position, 'size' => 'full', 'style' => 'card', 'pageId' => $pageId,
    'data' => $data + ['title' => $id, 'showTitle' => true, 'description' => 'Text'],
];
$page = static fn(string $id, ?string $parentId, int $position): array => [
    'id' => $id, 'title' => ucfirst($id), 'menuTitle' => '', 'slug' => $id, 'parentId' => $parentId,
    'position' => $position, 'inMenu' => true, 'visible' => true, 'visibilitySchedule' => [],
];

(new StorageService('settings.json'))->write(['site' => ['title' => 'Testseite']]);
(new StorageService('pages.json'))->write([$page('a', null, 10), $page('b', null, 20), $page('a1', 'a', 10)]);
(new StorageService('tiles.json'))->write([
    $tile('t0', null, 10), $tile('sec', null, 20, 'section'), $tile('s1', null, 30), $tile('s2', null, 40),
    $tile('sec2', null, 50, 'section'), $tile('z', null, 60), $tile('link', null, 70, 'pagelink', ['page' => 'b']),
    $tile('b0', 'b', 10),
]);

finishBrowserTest(runBrowserHarness('multipage_move.php', 8051, 30000));
