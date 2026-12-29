<?php

declare(strict_types=1);

/**
 * Seiten im Editor: Wechseln, Einfuegen, Sortieren, Anlegen, Loeschen. Ablauf: tests/browser/multipage_editor.php
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/browser_test_helper.php';

$tile = static fn(string $id, ?string $pageId, int $position): array => [
    'id' => $id, 'type' => 'infobox', 'position' => $position, 'size' => 'full', 'style' => 'card', 'pageId' => $pageId,
    'data' => ['title' => $id, 'showTitle' => true, 'description' => 'Text'],
];
$page = static fn(string $id, ?string $parentId): array => [
    'id' => $id, 'title' => ucfirst($id), 'menuTitle' => '', 'slug' => $id, 'parentId' => $parentId,
    'position' => 10, 'inMenu' => true, 'visible' => true, 'visibilitySchedule' => [],
];

(new StorageService('settings.json'))->write(['site' => ['title' => 'Testseite']]);
(new StorageService('pages.json'))->write([$page('freizeit', null), $page('anmeldung', 'freizeit')]);
// Gleiche Positionen auf mehreren Seiten: Der Editor darf sie nicht gegeneinander verrechnen
(new StorageService('tiles.json'))->write([
    $tile('start1', null, 10), $tile('start2', null, 20), $tile('f1', 'freizeit', 10), $tile('f2', 'freizeit', 20), $tile('a1', 'anmeldung', 10),
]);

finishBrowserTest(runBrowserHarness('multipage_editor.php', 8041, 30000));
