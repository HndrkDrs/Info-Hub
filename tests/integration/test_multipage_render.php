<?php

declare(strict_types=1);

/**
 * Veroeffentlichte Seite mit und ohne Unterseiten.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';

$checks = [];
$settingsStorage = new StorageService('settings.json');
$tileStorage = new StorageService('tiles.json');
$pageStorage = new StorageService('pages.json');

function renderedSite(): string {
    return str_replace("\r\n", "\n", (new GeneratorService())->preview());
}

function xpath(string $html): DOMXPath {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($dom);
}

function texts(DOMXPath $xpath, string $query): array {
    return array_map(static fn(DOMNode $node): string => trim($node->textContent), iterator_to_array($xpath->query($query)));
}

function page(string $id, string $title, ?string $parentId, int $position, array $extra = []): array {
    return $extra + ['id' => $id, 'title' => $title, 'menuTitle' => '', 'slug' => strtolower($title), 'parentId' => $parentId, 'position' => $position, 'inMenu' => true, 'visible' => true, 'visibilitySchedule' => []];
}

function tile(string $id, ?string $pageId = null, array $extra = []): array {
    return $extra + ['id' => $id, 'type' => 'infobox', 'position' => 10, 'size' => 'medium', 'style' => 'card', 'pageId' => $pageId, 'data' => ['title' => $id, 'showTitle' => true, 'description' => 'x']];
}

/** Welche Teile der Unterseiten stecken in der Ausgabe? page.js nennt die Klassen immer, das zaehlt nicht. */
function embeddedPageParts(string $html): array {
    $markers = ['nav' => 'class="site-nav', 'page' => 'class="site-page', 'css' => '.site-nav__inner {', 'js' => 'history.scrollRestoration'];
    return array_keys(array_filter($markers, fn (string $marker) => str_contains($html, $marker)));
}

// --- Ohne Unterseiten bleibt alles wie vorher ---
$fixture = require dirname(__DIR__) . '/fixtures/site_without_pages.php';
$settingsStorage->write($fixture['settings']);
$tileStorage->write($fixture['tiles']);
$plain = renderedSite();
preg_match('/<body.*?(?=\n    <script>)/s', $plain, $body);
$reference = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__) . '/fixtures/site_without_pages.html'));
$checks['Ohne Seiten: Body-Markup unverändert'] = ($body[0] ?? '') . "\n" === $reference;
$checks['Ohne Seiten: kein Menü, kein Seiten-Script, keine Seiten-Styles'] = embeddedPageParts($plain) === [];
$checks['Ohne Seiten: Head-Script unverändert'] = str_contains($plain, "<script>document.documentElement.classList.add('js','page-enter');</script>");

// --- Seitenbloecke ---
$pageStorage->write([
    page('p_freizeit', 'Freizeit', null, 10),
    page('p_anmeldung', 'Anmeldung', 'p_freizeit', 10, ['title' => 'Anmeldung <Sommer>', 'menuTitle' => 'Anmelden', 'slug' => 'anmeldung']),
    page('p_intern', 'Intern', null, 20, ['inMenu' => false]),
    page('p_protokolle', 'Protokolle', 'p_intern', 10),
    page('p_entwurf', 'Entwurf', null, 30, ['visible' => false]),
    page('p_entwurfkind', 'Entwurfkind', 'p_entwurf', 10),
]);
$tileStorage->write([
    tile('aufstart'), tile('auffreizeit', 'p_freizeit'), tile('aufanmeldung', 'p_anmeldung'),
    tile('imentwurf', 'p_entwurf'), tile('imentwurfkind', 'p_entwurfkind'), tile('verwaist', 'p_weg'),
    tile('versteckt', 'p_freizeit', ['visible' => false]),
]);
$html = renderedSite();
$x = xpath($html);
$checks['Mit Seiten: Menü, Seiten, Styles und Script eingebettet'] = embeddedPageParts($html) === ['nav', 'page', 'css', 'js'];

$checks['Je Seite ein Block, Startseite zuerst und aktiv'] = array_map(static fn(DOMElement $e): string => $e->getAttribute('data-page-id'), iterator_to_array($x->query('//main/div[contains(@class,"site-page")]'))) === ['', 'p_freizeit', 'p_anmeldung', 'p_intern', 'p_protokolle']
    && $x->query('//main/div[contains(@class,"is-active")]')->length === 1 && $x->query('//main/div[contains(@class,"is-active")][@data-page-id=""]')->length === 1;
$checks['Kacheln liegen im Block ihrer Seite'] = texts($x, '//div[@data-page-id=""]//h3') === ['aufstart'] && texts($x, '//div[@data-page-id="p_freizeit"]//h3') === ['auffreizeit'] && texts($x, '//div[@data-page-id="p_anmeldung"]//h3') === ['aufanmeldung'];
$checks['Ausgeblendete Seiten samt Unterseiten und verwaiste Kacheln fehlen ganz'] = !str_contains($html, 'imentwurf') && !str_contains($html, 'verwaist') && !str_contains($html, 'versteckt') && !str_contains($html, 'Entwurf');
$checks['Seitentitel ist escaped'] = texts($x, '//div[@data-page-id="p_anmeldung"]//h1') === ['Anmeldung <Sommer>'] && str_contains($html, 'Anmeldung &lt;Sommer&gt;');
$checks['Pfad verlinkt Start und übergeordnete Seite'] = texts($x, '//div[@data-page-id="p_anmeldung"]//nav//a') === ['Start', 'Freizeit'] && $x->query('//div[@data-page-id="p_anmeldung"]//nav//a[@href="#/freizeit"]')->length === 1;

// --- Menue ---
$checks['Menü: nur Seiten mit Haken, Kurzname, fehlende Eltern rücken hoch'] = texts($x, '//ul[@id="siteNavList"]/li/a') === ['Start', 'Freizeit', 'Protokolle'] && texts($x, '//ul[@id="siteNavList"]/li/ul/li/a') === ['Anmelden'];
$checks['Menü steht unter dem Titelbild'] = strpos($html, '<nav class="site-nav') > strpos($html, '</header>') && strpos($html, '<nav class="site-nav') < strpos($html, '<main');
$checks['Aufklappknopf nennt die Seite'] = $x->query('//li/button[@aria-label="Unterseiten von Freizeit"][@aria-expanded="false"]')->length === 1;

$settings = $fixture['settings'];
$settings['site']['menuPosition'] = 'above';
$settingsStorage->write($settings);
$above = renderedSite();
$checks['menuPosition above: Menü vor dem Titelbild'] = strpos($above, '<nav class="site-nav') < strpos($above, '<header class="site-header') && strpos($above, '<nav class="site-nav') > strpos($above, 'page-shell__surface');

$pageStorage->write([page('p_still', 'Still', null, 10, ['inMenu' => false])]);
$quiet = xpath(renderedSite());
$checks['Ohne Menü-Haken nur die Leiste für Unterseiten'] = $quiet->query('//nav[contains(@class,"site-nav--brand-only")]')->length === 1 && $quiet->query('//ul[@id="siteNavList"]')->length === 0;

// --- Zeitsteuerung ---
$pageStorage->write([
    page('p_vorbei', 'Vorbei', null, 10, ['visibilitySchedule' => ['showUntil' => '2020-01-01T00:00']]),
    page('p_kind', 'Kind', 'p_vorbei', 10),
    page('p_jetzt', 'Jetzt', null, 20, ['visibilitySchedule' => ['showFrom' => '2020-01-01T00:00']]),
]);
$scheduled = xpath(renderedSite());
$checks['Abgelaufene Seite und Unterseite starten ausgeblendet'] = $scheduled->query('//main/div[@hidden]')->length === 2 && $scheduled->query('//main/div[@data-page-id="p_jetzt"][@hidden]')->length === 0;
$checks['Zeitraum steht in eigenen Attributen'] = $scheduled->query('//div[@data-page-id="p_vorbei"][@data-page-show-until="2020-01-01T00:00"][not(@data-show-until)]')->length === 1;

// --- Einstellungen und Editor ---
$service = new SettingsService($settingsStorage, new ConfigService());
$service->saveSettings(['site' => ['menuPosition' => 'below']], 'localhost', null);
$checks['menuPosition wird gespeichert'] = $settingsStorage->read()['site']['menuPosition'] === 'below';
$service->saveSettings(['site' => ['menuPosition' => 'links']], 'localhost', null);
$checks['Ungültige menuPosition wird ignoriert'] = $settingsStorage->read()['site']['menuPosition'] === 'below';

$tileStorage->write([tile('aufstart'), tile('aufjetzt', 'p_jetzt')]);
$generator = new GeneratorService();
$canvas = static fn(?string $pageId): string => implode('', array_column($generator->renderCanvasSections($pageId), 'html'));
$checks['Canvas zeigt nur die gewählte Seite'] = str_contains($canvas(null), 'aufstart') && !str_contains($canvas(null), 'aufjetzt') && str_contains($canvas('p_jetzt'), 'aufjetzt') && !str_contains($canvas('p_jetzt'), 'aufstart');

$allPass = true;
foreach ($checks as $name => $passed) {
    echo ($passed ? '  ✅ ' : '  ❌ ') . $name . "\n";
    $allPass = $allPass && $passed;
}
echo "\n" . ($allPass ? 'ALL CHECKS PASSED' : 'SOME CHECKS FAILED') . "\n";
exit($allPass ? 0 : 1);
