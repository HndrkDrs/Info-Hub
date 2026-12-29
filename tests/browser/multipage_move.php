<?php

declare(strict_types=1);

// Kacheln zwischen Seiten verschieben, Seitenbaum sortieren. Daten: test_multipage_move_browser.php
$scenario = <<<'JS'
const tilesOf = async (pageId) => (await serverTiles()).filter((tile) => (tile.pageId || null) === pageId).map((tile) => tile.id);
const tree = () => $$('.v2-page-tree__item').slice(1).map((item) => item.style.getPropertyValue('--depth') + item.dataset.treePage).join(' ');
const row = (id) => $(`[data-tree-page="${id}"]`);
const button = (id, action) => row(id).querySelector(`[data-page-action="${action}"]`);

await load();
const menu = await module('context-menu');
menu.showTileMenu('t0', 300, 300);
$('.v2-context-menu [data-action="move-to-page"]').click();
check('Auswahl zeigt alle Seiten außer der geöffneten', $$('.v2-context-menu [data-target-page]').map((entry) => entry.dataset.targetPage), ['a', 'a1', 'b']);
$('.v2-context-menu [data-target-page="b"]').click();
await until(shows('sec', 's1', 's2', 'sec2', 'z', 'link'), 'Kachel verschoben');
check('Kachel landet am Ende der Zielseite', await tilesOf('b'), ['b0', 't0']);

menu.showTileMenu('sec', 300, 300);
check('Menü nennt den Abschnitt', /Abschnitt mit 2 Kacheln verschieben/.test($('.v2-context-menu [data-action="move-to-page"]').textContent), true);
$('.v2-context-menu [data-action="move-to-page"]').click();
$('.v2-context-menu [data-target-page="a"]').click();
await until(shows('sec2', 'z', 'link'), 'Abschnitt verschoben');
check('Abschnitt nimmt seine Kacheln bis zum nächsten Abschnitt mit', await tilesOf('a'), ['sec', 's1', 's2']);

const link = () => $('[data-tile-id="link"]');
const marked = await drag($('[data-tile-id="z"]'), link(), pointIn(link(), 0.5, 0.5));
await until(shows('sec2', 'link'), 'Kachel auf Seitenlink abgelegt');
check('Ablegen auf der Mitte eines Seitenlinks verschiebt auf die Zielseite', [marked, await tilesOf('b')], [1, ['b0', 't0', 'z']]);
const edge = await drag($('[data-tile-id="sec2"]'), link(), pointIn(link(), 0.5, 0.98));
await until(shows('link', 'sec2'), 'Am Rand einsortiert');
check('Am Rand eines Seitenlinks wird einsortiert', [edge, await tilesOf(null)], [0, ['link', 'sec2']]);

menu.showTileMenu('link', 300, 300);
$('.v2-context-menu [data-action="open-target"]').click();
await until(shows('b0', 't0', 'z'), 'Zielseite offen');
check('Kontextmenü öffnet die Zielseite', openPageId(), 'b');

// Seitenbaum
$('.v2-page-switch').open = true;
check('Ausgangslage', tree(), '0a 1a1 0b');
await drag(row('b'), row('a'), pointIn(row('a'), 0.5, 0.5));
await until(() => tree() === '0a 1a1 1b', 'b unter a');
check('Auf die Mitte ziehen macht zur Unterseite, Leiste bleibt offen', [path(), $('.v2-page-switch').open], ['Start › A › B', true]);
await drag(row('a'), row('a1'), pointIn(row('a1'), 0.5, 0.5));
await sleep(200);
check('Seite lässt sich nicht in sich selbst ziehen', tree(), '0a 1a1 1b');
button('b', 'up').focus();
button('b', 'up').click();
await until(() => tree() === '0a 1b 1a1', 'b nach oben');
check('Nach oben: am Anfang gesperrt, Fokus bleibt in der Zeile', [button('b', 'up').disabled, row('b').contains(win().document.activeElement)], [true, true]);
button('b', 'down').click();
await until(() => tree() === '0a 1a1 1b', 'b nach unten');
await drag(row('b'), row('a'), pointIn(row('a'), 0.5, 0.05));
await until(() => tree() === '0b 0a 1a1', 'b vor a');
check('An den oberen Rand ziehen sortiert davor', tree(), '0b 0a 1a1');
const saved = (await (await win().fetch('../api/endpoints.php?action=get_pages')).json()).pages.map((page) => page.id);
check('Reihenfolge ist gespeichert und im Menü', [saved, $$('#canvasNav [data-nav-page]').map((item) => item.dataset.navPage)], [['b', 'a', 'a1'], ['', 'b', 'a', 'a1']]);
JS;

require __DIR__ . '/editor_harness.php';
