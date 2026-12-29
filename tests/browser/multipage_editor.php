<?php

declare(strict_types=1);

// Meldet eine Test-Session an und bedient den echten Editor im iframe. Daten: test_multipage_editor_browser.php
$bootstrapMode = 'page';
require dirname(__DIR__, 2) . '/backend/bootstrap.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['authenticated'] = true;
$_SESSION['auth_time'] = time();
$_SESSION['csrf_token'] = 'multipage_editor_token';
$_SESSION['auth_email'] = 'multipage@example.com';
session_write_close();
?>
<!DOCTYPE html>
<html lang="de">
<head><meta charset="UTF-8"><title>Multipage-Editor</title></head>
<body style="margin:0">
<iframe id="editor" style="width:1200px;height:800px;border:0"></iframe>
<script>
const results = {};
const frame = document.getElementById('editor');
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const win = () => frame.contentWindow;
const $ = (selector) => win().document.querySelector(selector);
const $$ = (selector) => [...win().document.querySelectorAll(selector)];
const check = (name, actual, expected) => {
    results[name] = JSON.stringify(actual) === JSON.stringify(expected) ? true : `${JSON.stringify(actual)} statt ${JSON.stringify(expected)}`;
};
const until = async (condition, what) => {
    for (let i = 0; i < 200; i++) {
        try { if (condition()) return; } catch (error) { /* Seite laedt noch */ }
        await sleep(25);
        // Virtuelle Zeit laeuft dem Browser davon, nur waehrend einer Anfrage vergeht echte Zeit
        await fetch('/assets/js/v2/toast.js', { cache: 'no-store' });
    }
    throw new Error('Nicht eingetreten: ' + what);
};
const canvas = () => $$('#tileGrid .v2-tile-wrapper').map((wrapper) => wrapper.dataset.tileId);
const shows = (...ids) => () => !$('#tileGrid').classList.contains('v2-canvas-loading') && canvas().join() === ids.join();
const openPageId = () => new URL(win().location.href).searchParams.get('page');
const path = () => $('.v2-page-path').textContent.replace(/\s+/g, ' ').trim();
const module = async (name) => (await win().eval(`import(new URL('../../assets/js/v2/${name}.js', document.baseURI).href)`)).default;
const serverTiles = async () => (await (await win().fetch('../api/endpoints.php?action=get_tiles')).json()).tiles;
const positions = (tiles, pageId) => tiles.filter((tile) => (tile.pageId || null) === pageId).map((tile) => tile.id + ':' + tile.position);
const load = async (query = '') => {
    await new Promise((resolve) => { frame.onload = resolve; frame.src = '/backend/v2/editor.php' + query; });
    await until(() => win().document.documentElement.dataset.v2BootStatus === 'ready' && $('.v2-page-path').textContent !== '', 'Editor bereit');
};
const submit = (selector) => $(selector).closest('form').requestSubmit($(selector));

(async () => {
    try {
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

        const transfer = new (win().DataTransfer)();
        const fire = (target, type, extra = {}) => target.dispatchEvent(new (win().DragEvent)(type, { bubbles: true, cancelable: true, dataTransfer: transfer, ...extra }));
        const dragged = $('[data-tile-id="f2"]');
        const target = $('[data-tile-id="f1"]').getBoundingClientRect();
        fire(dragged, 'dragstart');
        await sleep(50);
        const point = { clientX: target.left + target.width / 2, clientY: target.top - 4 };
        fire(win().document, 'dragover', point);
        fire(win().document, 'drop', point);
        fire(dragged, 'dragend');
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
    } catch (error) {
        results.Abbruch = error.stack;
    }
    document.documentElement.dataset.results = JSON.stringify(results);
})();
</script>
</body>
</html>
