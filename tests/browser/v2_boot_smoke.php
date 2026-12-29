<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$_SESSION['authenticated'] = true;
$_SESSION['auth_time'] = time();
$_SESSION['csrf_token'] = 'browser_smoke_csrf_token';
$_SESSION['auth_email'] = 'browser-smoke@example.com';

ob_start();
$oldLevel = error_reporting(E_ALL & ~E_WARNING);
include dirname(__DIR__, 2) . '/backend/v2/editor.php';
error_reporting($oldLevel);
$html = (string) ob_get_clean();

$baseTag = '<base href="/backend/v2/">';
if (strpos($html, $baseTag) === false) {
    $html = preg_replace('/<head>/', "<head>\n    {$baseTag}", $html, 1) ?? $html;
}

// Prueft die Regel "hat Inhalt" (Rueckfrage beim Loeschen) gegen die echten Typ-Definitionen im Browser
$contentCheck = <<<'JS'
<script type="module">
    import { getStartData, tileHasContent } from '../../assets/js/v2/tile-defaults.js';

    const types = window.V2_CONFIG.tileTypes;
    const problems = [];
    const expect = (label, actual, expected) => { if (actual !== expected) problems.push(label); };

    Object.entries(types).forEach(([type, typeDef]) => {
        const fresh = () => ({ type, data: getStartData(type, typeDef) });
        const formDefaults = Object.fromEntries(Object.entries(typeDef.fieldMeta).map(([name, meta]) => [name, meta.default ?? '']));
        expect(type + ': fresh', tileHasContent(fresh(), typeDef), false);
        expect(type + ': saved unchanged', tileHasContent({ type, data: { ...formDefaults, ...fresh().data } }, typeDef), false);
        expect(type + ': title changed', tileHasContent({ type, data: { ...fresh().data, title: 'Mein Titel' } }, typeDef), true);
        expect(type + ': hidden', tileHasContent({ ...fresh(), visible: false }, typeDef), true);
        expect(type + ': scheduled', tileHasContent({ ...fresh(), visibilitySchedule: { showFrom: '2099-01-01T00:00' } }, typeDef), true);
    });
    expect('unknown type', tileHasContent({ type: 'x', data: {} }, undefined), true);
    expect('option changed', tileHasContent({ type: 'separator', data: { title: 'Neue Trenner', height: 80, showLine: true } }, types.separator), true);

    document.documentElement.dataset.v2ContentCheck = problems.length ? problems.join(', ') : 'ok';

    // Kachel-JS darf im Editor nicht an fehlendem Seiten-Markup (Lightbox, Iframe-Modal) scheitern
    const scriptErrors = [];
    window.addEventListener('error', (event) => scriptErrors.push(event.message));
    const trigger = document.createElement('div');
    trigger.dataset.lightboxSrc = 'x.png';
    trigger.dataset.iframeUrl = 'about:blank';
    document.body.appendChild(trigger);
    trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    trigger.click();
    document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    trigger.remove();
    document.documentElement.dataset.v2TileScriptCheck = scriptErrors.length ? scriptErrors.join(', ') : 'ok';

    const hiddenPanel = document.createElement('div');
    hiddenPanel.className = 'v2-toggle-panel v2-field-hidden';
    document.body.appendChild(hiddenPanel);
    document.documentElement.dataset.v2HiddenPanelDisplay = getComputedStyle(hiddenPanel).display;
    hiddenPanel.remove();
</script>
JS;
$html = str_replace('</body>', $contentCheck . "\n</body>", $html);

header('Content-Type: text/html; charset=UTF-8');
echo $html;