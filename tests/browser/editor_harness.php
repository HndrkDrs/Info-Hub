<?php

declare(strict_types=1);

/**
 * Geruest fuer Editor-Tests: meldet eine Test-Session an und bedient den echten Editor im iframe.
 *
 * Die einbindende Datei setzt $scenario (JavaScript mit check(), load(), until(), ...).
 */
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
const drag = async (source, target, point) => {
    const dataTransfer = new (win().DataTransfer)();
    const fire = (element, type) => element.dispatchEvent(new (win().DragEvent)(type, { bubbles: true, cancelable: true, dataTransfer, ...point }));
    fire(source, 'dragstart');
    await sleep(50);
    fire(target, 'dragover');
    const marked = $$('.v2-drop-into').length;
    fire(target, 'drop');
    fire(source, 'dragend');
    return marked;
};
/** Punkt in einem Element, x und y als Anteil 0..1 */
const pointIn = (element, x, y) => {
    element.scrollIntoView({ block: 'center', behavior: 'instant' });
    const rect = element.getBoundingClientRect();
    return { clientX: rect.left + rect.width * x, clientY: rect.top + rect.height * y };
};
const submit = (selector) => $(selector).closest('form').requestSubmit($(selector));

(async () => {
    try {
        <?= $scenario ?>
    } catch (error) {
        results.Abbruch = error.stack;
    }
    document.documentElement.dataset.results = JSON.stringify(results);
})();
</script>
</body>
</html>
