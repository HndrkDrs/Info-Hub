<?php

declare(strict_types=1);

// Seiten oeffnen, anlegen, verlinken, loeschen. Daten: test_multipage_editor_browser.php
$scenario = <<<'JS'
await load();
check('Start zeigt nur Kacheln der Startseite', canvas(), ['start1', 'start2']);
check('Pfad der Startseite', path(), 'Start');
check('Menü steht im Canvas', $$('#canvasNav #siteNavList > li > a').map((link) => link.textContent), ['Start', 'Freizeit']);
const startPositions = positions(await serverTiles(), null);

const state = await module('state');
state.selectTile('start1');
$('#canvasNav a[href="#/freizeit"]').click();
await until(shows('f1', 'f2'), 'Freizeit offen');
check('Klick im Menü öffnet die Seite', [openPageId(), path()], ['freizeit', 'Start › Freizeit']);
check('Auswahl ist nach dem Wechsel aufgehoben', state.getSelectedTileId(), null);
state.selectTile('start1');
check('Kacheln anderer Seiten sind nicht auswählbar', state.getSelectedTileId(), null);
check('Unterseite zeigt Titel statt Titelbild', [$('#canvasPageHead h1').textContent, $('#canvasHeader').getClientRects().length], ['Freizeit', 0]);
check('State trennt geöffnete Seite und alle Kacheln', [state.getTiles().length, state.getAllTiles().length, state.getTileById('start1')?.id], [2, 5, 'start1']);

const insert = await module('insert');
await insert.insertTileAtPosition('separator', 1);
await until(() => canvas().length === 3, 'Kachel eingefuegt');
let tiles = await serverTiles();
check('Eingefügte Kachel liegt an der Stelle auf der Seite', [canvas()[0], canvas()[2], tiles.find((tile) => tile.id === canvas()[1]).pageId], ['f1', 'f2', 'freizeit']);

const f1 = $('[data-tile-id="f1"]');
const above = pointIn(f1, 0.5, 0);
await drag($('[data-tile-id="f2"]'), win().document, { ...above, clientY: above.clientY - 4 });
await until(() => canvas()[0] === 'f2' && canvas()[1] === 'f1', 'Reihenfolge geaendert');
check('Einfügen und Sortieren lassen die Startseite unberührt', positions(await serverTiles(), null), startPositions);

await load('?page=freizeit');
check('Neuladen bleibt auf der Seite', [canvas()[0], openPageId(), path()], ['f2', 'freizeit', 'Start › Freizeit']);

// Langsame Antwort der zuerst geoeffneten Seite
const originalFetch = win().fetch;
win().fetch = async (url, options) => {
    const response = await originalFetch(url, options);
    if (String(url).includes('page=anmeldung')) await sleep(400);
    return response;
};
const pages = await module('pages');
pages.open('anmeldung');
await sleep(10);
pages.open(null);
await sleep(900);
check('Schneller Wechsel: langsame Antwort wird verworfen', [canvas(), openPageId(), path()], [['start1', 'start2'], null, 'Start']);
win().fetch = originalFetch;

win().history.go(-1);
await until(shows('a1'), 'Zurueck im Editor');
check('Zurück-Taste wechselt die Seite', openPageId(), 'anmeldung');

let previewUrl = '';
win().open = (url) => { previewUrl = url; return null; };
$('[data-v2-action="openPreview"]').click();
check('Vorschau öffnet dieselbe Seite', /action=preview.*#\/anmeldung$/.test(previewUrl), true);

await load('?page=gibtsnicht');
await until(shows('start1', 'start2'), 'Start nach unbekannter Seite');
check('Unbekannte Seite öffnet den Start', openPageId(), null);

// Dialog: Anlegen
$('[data-page-action="create"]').click();
await until(() => $('dialog.v2-page-dialog[open]'), 'Seitendialog');
check('Neue Seite: Standardwerte', [$('[name="inMenu"]').checked, $('[name="visible"]').checked, $('[name="parentId"]').value], [true, true, '']);
$('[name="title"]').value = 'Kontakt';
$('[name="inMenu"]').checked = false;
$('[name="linkHere"]').checked = true;
$('[name="slug"]').value = 'freizeit';
submit('dialog button[value="save"]');
await until(() => $('.v2-dialog-error').textContent !== '', 'Fehlermeldung');
check('Fehler bleibt im Dialog', [$('.v2-dialog-error').textContent, $('dialog.v2-page-dialog').open], ['Diese Adresse ist bereits vergeben', true]);
$('[name="slug"]').value = '';
submit('dialog button[value="save"]');
await until(() => path() === 'Start › Kontakt' && $('.v2-empty-grid'), 'Neue Seite offen');
check('Neue Seite ohne Haken steht nicht im Menü', $$('#canvasNav #siteNavList > li > a').map((link) => link.textContent), ['Start', 'Freizeit']);
const contactId = openPageId();
const inserted = (await serverTiles()).find((tile) => tile.type === 'pagelink');
check('Seitenlink liegt am Ende der vorher offenen Seite', [inserted?.data.page, inserted?.pageId ?? null, inserted?.position], [contactId, null, 30]);
const notes = (id) => $$(`[data-tree-page="${id}"] .v2-page-tree__note`).map((note) => note.textContent);
check('Verlinkte Seite ohne Menüpunkt ist erreichbar', notes(contactId), ['Nicht im Menü']);

// Formular des Seitenlinks
await (await module('pages')).open(null);
const editModal = await module('edit-modal');
editModal.open((await module('state')).getTileById(inserted.id));
check('Seitenlink: Auswahl zeigt den Seitenbaum', [...$('#field-page').options].map((option) => option.textContent.replace(/\u00a0/g, '-')), ['Bitte wählen', 'Start', 'Freizeit', '--Anmeldung', 'Kontakt']);
check('Seitenlink: Ziel ist vorausgewählt', $('#field-page').value, contactId);
editModal.close();

// Dialog: Bearbeiten, eigene Unterseiten sind keine moeglichen Eltern
(await module('pages')).open('freizeit');
await until(() => path() === 'Start › Freizeit', 'Freizeit');
check('Knopf zum Bearbeiten ist sichtbar', $('.v2-page-bar__actions [data-page-action="edit"]').getClientRects().length, 1);
$('.v2-page-bar__actions [data-page-action="edit"]').click();
await until(() => $('dialog.v2-page-dialog[open]'), 'Seitendialog');
check('Seitenlink wird nur beim Anlegen angeboten', $('[name="linkHere"]'), null);
check('Übergeordnete Seite bietet keine eigenen Unterseiten an', [...$('[name="parentId"]').options].map((option) => option.textContent.trim()), ['Start (oberste Ebene)', 'Kontakt']);

// Loeschen: "Verschieben" ist vorausgewaehlt
$('dialog button[value="delete"]').click();
await until(() => $('dialog.v2-delete-dialog[open]'), 'Loeschdialog');
check('Löschen nennt Umfang, Verschieben ist vorausgewählt', [/4 Kacheln/.test($('dialog.v2-delete-dialog').textContent), /1 Unterseite/.test($('dialog.v2-delete-dialog').textContent), win().document.activeElement.value], [true, true, 'move']);
win().document.activeElement.click();
await until(() => path() === 'Start' && canvas().length === 6, 'Kacheln auf dem Start');
tiles = await serverTiles();
check('Verschieben erhält alle Inhalte', [positions(tiles, null).length, positions(tiles, 'anmeldung').length], [6, 1]);
check('Startkacheln stehen weiter vorn', canvas().slice(0, 2), ['start1', 'start2']);

// Verlinkte Seite loeschen: Der Dialog nennt die betroffenen Links
$(`[data-tree-page="${contactId}"] [data-page-action="edit"]`).click();
await until(() => $('dialog.v2-page-dialog[open]'), 'Seitendialog');
$('dialog button[value="delete"]').click();
await until(() => $('dialog.v2-delete-dialog[open]'), 'Loeschdialog');
check('Löschen nennt Links, die ihr Ziel verlieren', /1 Link auf diese Seite verliert sein Ziel/.test($('dialog.v2-delete-dialog').textContent), true);
$('dialog.v2-delete-dialog button[value="delete"]').click();
await until(() => /Zielseite fehlt/.test($('#tileGrid').textContent), 'Hinweis am Seitenlink');
check('Seitenlink ohne Ziel zeigt es im Editor', $(`[data-tile-id="${inserted.id}"] .pagelink-missing`) !== null, true);
JS;

require __DIR__ . '/editor_harness.php';
