<?php

declare(strict_types=1);

/**
 * PageService: Slugs, Baum, Loeschen und die Seitenangabe an Kacheln.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';

$checks = [];
$pages = new PageService(new StorageService('pages.json'));
$tileStorage = new StorageService('tiles.json');
$tiles = new TileService(null, $tileStorage, $pages);

function pageTile(string $id, int $position, ?string $pageId = null): array {
    $tile = ['id' => $id, 'type' => 'infobox', 'position' => $position, 'size' => 'medium', 'style' => 'card', 'data' => ['title' => $id, 'description' => 'x']];
    return $pageId === null ? $tile : $tile + ['pageId' => $pageId];
}

function pageOutline(PageService $pages): array {
    return array_map(static fn(array $page): string => $page['title'] . '<' . ($page['parentId'] === null ? '-' : $pages->getPage($page['parentId'])['title']), $pages->getPages());
}

// --- Anlegen und Slugs ---
$checks['Ohne pages.json gibt es keine Seiten'] = $pages->getPages() === [];

$a = $pages->savePage(['title' => 'Über uns & Anfahrt'])['page'];
$checks['Slug aus Titel mit Umlauten'] = $a['slug'] === 'ueber-uns-anfahrt';
$checks['Neue Seite: oberste Ebene, sichtbar, nicht im Menü'] = $a['parentId'] === null && $a['visible'] === true && $a['inMenu'] === false;
$checks['Gleicher Titel bekommt -2'] = $pages->savePage(['title' => 'Über uns, Anfahrt'])['page']['slug'] === 'ueber-uns-anfahrt-2';
$checks['Titel ohne Buchstaben wird "seite"'] = $pages->savePage(['title' => '🎉'])['page']['slug'] === 'seite';

$renamed = $pages->savePage(['id' => $a['id'], 'title' => 'Kontakt', 'inMenu' => true])['page'];
$checks['Umbenennen ändert die Adresse nicht'] = $renamed['title'] === 'Kontakt' && $renamed['slug'] === 'ueber-uns-anfahrt';
$checks['Nicht übergebene Felder bleiben erhalten'] = $pages->savePage(['id' => $a['id'], 'menuTitle' => 'Wir'])['page']['inMenu'] === true;

$duplicate = $pages->savePage(['title' => 'Andere', 'slug' => 'ueber-uns-anfahrt']);
$checks['Vergebene Adresse wird abgelehnt'] = $duplicate['success'] === false && str_contains($duplicate['errors'][0], 'bereits');
$checks['Ungültige Adresse wird abgelehnt'] = $pages->savePage(['title' => 'X', 'slug' => 'Foo Bar/<b>'])['success'] === false;
$checks['Titel ist Pflicht'] = $pages->savePage(['title' => '  '])['success'] === false;
$checks['Unbekannte Seite lässt sich nicht speichern'] = $pages->savePage(['id' => 'page_nix', 'title' => 'X'])['success'] === false;
$checks['Unbekannte übergeordnete Seite wird abgelehnt'] = $pages->savePage(['title' => 'X', 'parentId' => 'page_nix'])['success'] === false;
$checks['Zeitraum: Ende vor Beginn wird abgelehnt'] = $pages->savePage(['title' => 'X', 'visibilitySchedule' => ['showFrom' => '2026-02-01T00:00', 'showUntil' => '2026-01-01T00:00']])['success'] === false;
$checks['Zeitraum: Unsinn wird abgelehnt'] = $pages->savePage(['title' => 'X', 'visibilitySchedule' => ['showFrom' => '"><script>']])['success'] === false;

// --- Baum ---
(new StorageService('pages.json'))->write([]);
$freizeit = $pages->savePage(['title' => 'Freizeit'])['page'];
$kontakt = $pages->savePage(['title' => 'Kontakt'])['page'];
$anmeldung = $pages->savePage(['title' => 'Anmeldung', 'parentId' => $freizeit['id']])['page'];
$formular = $pages->savePage(['title' => 'Formular', 'parentId' => $anmeldung['id']])['page'];
$checks['Seiten kommen in Baumreihenfolge'] = pageOutline($pages) === ['Freizeit<-', 'Anmeldung<Freizeit', 'Formular<Anmeldung', 'Kontakt<-'];

$checks['Seite unter sich selbst wird abgelehnt'] = $pages->savePage(['id' => $freizeit['id'], 'parentId' => $freizeit['id']])['success'] === false;
$checks['Seite unter eigener Unterseite wird abgelehnt'] = $pages->savePage(['id' => $freizeit['id'], 'parentId' => $formular['id']])['success'] === false;

$before = $pages->getPages();
$cycle = $pages->updateTree([
    ['id' => $kontakt['id'], 'parentId' => null, 'position' => 1],
    ['id' => $freizeit['id'], 'parentId' => $formular['id'], 'position' => 10],
]);
$checks['updateTree: Kreis wird abgelehnt und nichts gespeichert'] = $cycle['success'] === false && $pages->getPages() === $before;

$pages->updateTree([
    ['id' => $kontakt['id'], 'parentId' => null, 'position' => 10],
    ['id' => $freizeit['id'], 'parentId' => null, 'position' => 20],
    ['id' => $formular['id'], 'parentId' => $kontakt['id'], 'position' => 10],
]);
$checks['updateTree: Reihenfolge und Ebene'] = pageOutline($pages) === ['Kontakt<-', 'Formular<Kontakt', 'Freizeit<-', 'Anmeldung<Freizeit'];

// Beschaedigte Daten duerfen keine Seite verschlucken oder endlos laufen
(new StorageService('pages.json'))->write([
    ['id' => 'page_x', 'title' => 'X', 'slug' => 'x', 'parentId' => 'page_y', 'position' => 10],
    ['id' => 'page_y', 'title' => 'Y', 'slug' => 'y', 'parentId' => 'page_x', 'position' => 10],
    ['id' => 'page_z', 'title' => 'Z', 'slug' => 'z', 'parentId' => 'page_weg', 'position' => 10],
]);
$ids = array_column($pages->getPages(), 'id');
sort($ids);
$checks['Kreis oder fehlende Eltern in der Datei: alle Seiten bleiben erreichbar'] = $ids === ['page_x', 'page_y', 'page_z'];

// --- Kacheln ---
(new StorageService('pages.json'))->write([]);
$eins = $pages->savePage(['title' => 'Eins'])['page'];
$zwei = $pages->savePage(['title' => 'Zwei', 'parentId' => $eins['id']])['page'];
$drei = $pages->savePage(['title' => 'Drei', 'parentId' => $zwei['id']])['page'];
$ende = $pages->savePage(['title' => 'Ende', 'parentId' => $eins['id']])['page'];
$fixture = [pageTile('start', 10), pageTile('e1', 10, $eins['id']), pageTile('z1', 10, $zwei['id']), pageTile('z2', 20, $zwei['id']), pageTile('d1', 5, $drei['id'])];
$tileStorage->write($fixture);

$tileIds = static fn(?string $pageId): array => array_column($tiles->getTilesForPage($pageId), 'id');
$checks['Kachel ohne Seitenangabe gehört zur Startseite'] = $tileIds(null) === ['start'];

$old = $tiles->getTile('z1');
unset($old['pageId']);
$tiles->saveTile($old);
$checks['Update ohne pageId behält die Seite'] = $tiles->getTile('z1')['pageId'] === $zwei['id'];
$tiles->saveTile(['pageId' => null] + $old);
$checks['pageId null legt die Kachel auf die Startseite'] = !isset($tiles->getTile('z1')['pageId']);
$checks['Unbekannte Seite an Kachel wird abgelehnt'] = $tiles->saveTile(['pageId' => 'page_nix'] + $old)['success'] === false;

$tileStorage->write($fixture);
$tiles->moveTiles(['z2', 'z1'], $eins['id']);
$checks['moveTiles hängt ans Ende und behält die Reihenfolge'] = $tileIds($eins['id']) === ['e1', 'z1', 'z2'];
$checks['moveTiles auf unbekannte Seite wird abgelehnt'] = $tiles->moveTiles(['z1'], 'page_nix')['success'] === false && $tileIds($eins['id']) === ['e1', 'z1', 'z2'];

// --- Loeschen ---
$tileStorage->write($fixture);
$refused = $pages->deletePage($zwei['id'], null, $tiles);
$checks['Löschen mit Inhalt ohne Wahl wird abgelehnt'] = $refused['success'] === false && $pages->getPage($zwei['id']) !== null && $tileIds($zwei['id']) === ['z1', 'z2'];

$moved = $pages->deletePage($zwei['id'], 'move', $tiles);
$checks['Löschen mit move: Kacheln zur übergeordneten Seite'] = $moved['success'] === true && $moved['movedTiles'] === 2 && $tileIds($eins['id']) === ['e1', 'z1', 'z2'];
$checks['Löschen mit move: Unterseiten rücken an die Stelle der Seite'] = pageOutline($pages) === ['Eins<-', 'Drei<Eins', 'Ende<Eins'] && $tileIds($drei['id']) === ['d1'];

$deleted = $pages->deletePage($eins['id'], 'delete', $tiles);
$checks['Löschen mit delete: ganzer Teilbaum samt Kacheln'] = $deleted['deletedPages'] === 3 && $deleted['deletedTiles'] === 4
    && $pages->getPages() === [] && array_column($tiles->getTiles(), 'id') === ['start'];

$leer = $pages->savePage(['title' => 'Leer'])['page'];
$checks['Leere Seite braucht keine Wahl'] = $pages->deletePage($leer['id'], null, $tiles)['success'] === true;
$checks['Unbekannte Seite löschen schlägt fehl'] = $pages->deletePage('page_nix', 'delete', $tiles)['success'] === false;

$allPass = true;
foreach ($checks as $name => $passed) {
    echo ($passed ? '  ✅ ' : '  ❌ ') . $name . "\n";
    $allPass = $allPass && $passed;
}
echo "\n" . ($allPass ? 'ALL CHECKS PASSED' : 'SOME CHECKS FAILED') . "\n";
exit($allPass ? 0 : 1);
