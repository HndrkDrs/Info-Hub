<?php

declare(strict_types=1);

// ?view=site liefert die generierte Website, sonst die Pruefseite, die sie im iframe bedient.
require_once dirname(__DIR__, 2) . '/backend/core/autoload.php';

if (($_GET['view'] ?? '') === 'site') {
    $html = (new GeneratorService())->preview();
    // Wie die Backup-Vorschau: <base> darf "#/..."-Links nicht umlenken
    if (isset($_GET['base'])) {
        $html = str_replace('<head>', '<head><base href="/irgendwo/">', $html);
    }
    echo $html;
    return;
}
?>
<!DOCTYPE html>
<html lang="de">
<head><meta charset="UTF-8"><title>Multipage</title></head>
<body style="margin:0">
<iframe id="site" style="width:1200px;height:700px;border:0"></iframe>
<script>
const results = {};
const frame = document.getElementById('site');
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const win = () => frame.contentWindow;
const $ = (selector) => win().document.querySelector(selector);
const active = () => [...win().document.querySelectorAll('.site-page')].filter((page) => win().getComputedStyle(page).display !== 'none').map((page) => page.dataset.pageSlug || 'start').join(',');
const check = (name, actual, expected) => { results[name] = actual === expected ? true : `${JSON.stringify(actual)} statt ${JSON.stringify(expected)}`; };
const open = async (hash = '', query = '') => {
    frame.src = 'about:blank';
    await sleep(20);
    await new Promise((resolve) => { frame.onload = resolve; frame.src = `multipage_site.php?view=site${query}${hash}`; });
    await sleep(50);
};
const link = async (selector) => { $(selector).click(); await sleep(60); };
const back = async (delta) => { win().history.go(delta); await sleep(150); };

(async () => {
    try {
        await open();
        check('Startseite ist als einzige sichtbar', active(), 'start');
        check('Fenstertitel der Startseite', win().document.title, 'Testseite');
        check('Abgelaufene Seite fehlt im Menü', win().getComputedStyle($('[data-nav-page="vorbei"]')).display, 'none');
        check('Unterseite einer abgelaufenen Seite fehlt im Menü', $('[data-nav-page="vorbeikind"]').getClientRects().length, 0);

        check('Seitenlink auf eine abgelaufene Seite ist ausgeblendet', [$('[data-tile-id="linkda"]').getClientRects().length, $('[data-tile-id="linkweg"]').getClientRects().length].join(), '1,0');
        await link('[data-tile-id="linkda"] a');
        check('Seitenlink öffnet die Seite', active(), 'freizeit');
        await back(-1);

        win().scrollTo({ top: 300, behavior: 'instant' });
        await sleep(400);
        await link('#siteNavList a[href="#/freizeit"]');
        check('Menü öffnet die Seite', active(), 'freizeit');
        check('Adresse folgt', win().location.hash, '#/freizeit');
        check('Fenstertitel folgt', win().document.title, 'Freizeit – Testseite');
        check('Neue Seite beginnt oben', win().scrollY, 0);
        check('Fokus liegt auf dem Seitentitel', win().document.activeElement.textContent, 'Freizeit');
        check('Aktiver Menüpunkt ist markiert', $('#siteNavList [aria-current="page"]')?.textContent, 'Freizeit');
        check('Titelbereich der Startseite ist weg', win().getComputedStyle($('.site-header')).display, 'none');
        check('Leiste zeigt den Website-Titel', $('.site-nav__brand').getClientRects().length > 0, true);
        check('Menü bleibt beim Scrollen oben', (win().scrollTo({ top: 500, behavior: 'instant' }), Math.round($('.site-nav').getBoundingClientRect().top)), 0);

        await link('#siteNavList .site-nav__expand');
        check('Untermenü klappt per Knopf auf', $('.site-nav__expand').getAttribute('aria-expanded'), 'true');
        check('Untermenü ist sichtbar', $('#siteNavList a[href="#/anmeldung"]').getClientRects().length > 0, true);
        $('.site-nav__expand').dispatchEvent(new (win().KeyboardEvent)('keydown', { key: 'Escape', bubbles: true }));
        check('Escape schließt das Untermenü', $('.site-nav__expand').getAttribute('aria-expanded'), 'false');
        await link('#siteNavList a[href="#/anmeldung"]');
        check('Unterseite der zweiten Ebene', active(), 'anmeldung');
        await link('[data-page-id="anmeldung"] .site-page__path a[href="#/freizeit"]');
        check('Pfad führt zur übergeordneten Seite', active(), 'freizeit');

        await back(-1);
        check('Zurück', active(), 'anmeldung');
        await back(-2);
        check('Zurück bis zum Start', active(), 'start');
        check('Zurück stellt die Scrollposition her', win().scrollY, 300);
        check('Titelbereich ist wieder da', win().getComputedStyle($('.site-header')).display !== 'none', true);
        await back(1);
        check('Vorwärts', active(), 'freizeit');

        await link('.site-footer__legal-button');
        check('Impressum öffnet auf einer Unterseite', $('#legal-modal').classList.contains('active'), true);
        await link('[data-legal-modal-close]');
        check('Impressum schließen bleibt auf der Unterseite', active() + win().location.hash, 'freizeit#/freizeit');

        await open('#/anmeldung');
        check('Direktaufruf', active(), 'anmeldung');
        await open('#/gibtsnicht');
        check('Unbekannte Adresse führt zum Start', active(), 'start');
        await open('#/vorbeikind');
        check('Abgelaufene Seite ist nicht aufrufbar', active(), 'start');
        await open('', '&base=1');
        await link('#siteNavList a[href="#/freizeit"]');
        check('Wechsel klappt trotz <base>', active() + win().location.pathname.split('/').pop(), 'freizeitmultipage_site.php');
        await open('#/anmeldung', '&embedded=true');
        check('Eingebettet: kein Menü, Pfad bleibt', [$('.site-nav').getClientRects().length > 0, $('[data-page-id="anmeldung"] .site-page__path').getClientRects().length > 0].join(), 'false,true');

        frame.style.width = '400px';
        await open();
        check('Handy: Menü ist eingeklappt', $('#siteNavList').getClientRects().length, 0);
        await link('.site-nav__toggle');
        check('Handy: Knopf öffnet das Menü', $('#siteNavList').getClientRects().length > 0 && $('.site-nav__toggle').getAttribute('aria-expanded') === 'true', true);
        await link('#siteNavList a[href="#/freizeit"]');
        check('Handy: Auswahl schließt das Menü', active() + $('#siteNavList').getClientRects().length, 'freizeit0');
        check('Handy: nichts ragt seitlich heraus', win().document.documentElement.scrollWidth <= 400, true);
    } catch (error) {
        results.Abbruch = error.stack;
    }
    document.documentElement.dataset.results = JSON.stringify(results);
})();
</script>
</body>
</html>
