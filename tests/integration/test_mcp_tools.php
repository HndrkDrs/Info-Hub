<?php

declare(strict_types=1);

/**
 * Werkzeuge der MCP-Schnittstelle: Wirkung, Pruefung der Eingaben, Backup vor Aenderungen, getrenntes Veroeffentlichen.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/mcp_test_helper.php';

(new StorageService('tiles.json'))->write([
    ['id' => 'alt', 'type' => 'infobox', 'position' => 10, 'size' => 'large', 'style' => 'flat', 'colorScheme' => 'accent1', 'visible' => false,
        'data' => ['title' => 'Alt', 'showTitle' => false, 'description' => 'Bestand', 'frueher' => 'x']],
]);
(new StorageService('settings.json'))->write(['site' => ['title' => 'Testseite', 'headerImagePlaceholder' => 'data:image/webp;base64,AAAA'], 'theme' => ['accentColor' => '#112233']]);

$mcp = new McpTestClient('Claude');
$tileFile = static fn(): array => array_column((new StorageService('tiles.json'))->read(), null, 'id');
$backups = static fn(): array => array_values(array_filter((new BackupService())->listBackups(), static fn(array $backup): bool => $backup['reason'] === 'mcp'));
$index = RuntimePaths::root() . '/index.html';
$checks = [];

// Lesen
$settings = $mcp->call('get_settings');
$checks['get_settings: Titel, Farben, Adressen'] = $settings['data']['site']['title'] === 'Testseite' && $settings['data']['theme']['accentColor'] === '#112233' && str_ends_with($settings['data']['links']['editor'], '/backend/v2/editor.php');
$checks['get_settings verschweigt Mail-Adresse und Bilddaten'] = !str_contains($settings['text'], 'mailFromAddress') && !str_contains($settings['text'], 'base64');
$checks['list_pages: Startseite zuerst'] = $mcp->call('list_pages')['data']['pages'][0] === ['id' => 'start', 'title' => 'Start'];
$checks['list_tiles'] = array_column($mcp->call('list_tiles')['data']['tiles'], 'page', 'id') === ['alt' => 'start'];
$checks['Lesen legt kein Backup an'] = $backups() === [];
$typeInfo = $mcp->call('get_tile_types', ['type' => 'countdown'])['data']['types']['countdown'] ?? [];
$checks['get_tile_types: Schema aus den Metadaten'] = $typeInfo['data']['properties']['countMode']['enum'] === ['dynamic', 'days', 'hours', 'timer']
    && $typeInfo['data']['required'] === ['title', 'targetDate'] && $typeInfo['data']['properties']['hideOnExpiry']['type'] === 'boolean';
$checks['get_tile_types ohne Typ: alle'] = count($mcp->call('get_tile_types')['data']['types']) === count((new TileRegistry())->all());

// Anlegen
$new = $mcp->call('save_tile', ['type' => 'infobox', 'data' => ['title' => 'Neu', 'description' => 'Text']]);
$newId = $new['data']['tile']['id'] ?? '';
$stored = $tileFile()[$newId] ?? [];
$checks['save_tile legt am Ende der Startseite an'] = !$new['error'] && $stored['position'] === 20 && !isset($stored['pageId']);
$checks['Vorgaben der Felder werden ergänzt'] = $stored['data'] === ['title' => 'Neu', 'description' => 'Text', 'showTitle' => true, 'textAlign' => 'left'] && $stored['size'] === 'medium' && $stored['style'] === 'card';
$checks['Vor der ersten Änderung entsteht ein Backup'] = count($backups()) === 1 && $backups()[0]['counts']['tiles'] === 1 && $backups()[0]['reasonLabel'] === 'Vor KI-Änderung (Claude)';
$checks['Nichts ist veröffentlicht'] = !file_exists($index);

// Aendern
$update = $mcp->call('save_tile', ['id' => 'alt', 'data' => ['description' => 'Geändert']]);
$stored = $tileFile()['alt'];
$checks['save_tile ändert nur Genanntes'] = !$update['error'] && $stored['data'] === ['title' => 'Alt', 'showTitle' => false, 'description' => 'Geändert', 'frueher' => 'x']
    && $stored['size'] === 'large' && $stored['colorScheme'] === 'accent1' && $stored['visible'] === false && $stored['position'] === 10;
$mcp->call('save_tile', ['id' => 'alt', 'visible' => true, 'size' => 'full', 'visibilitySchedule' => ['showFrom' => '2027-01-01T08:00']]);
$stored = $tileFile()['alt'];
$checks['Layout, Sichtbarkeit und Zeitsteuerung'] = $stored['visible'] === true && $stored['size'] === 'full' && $stored['visibilitySchedule'] === ['showFrom' => '2027-01-01T08:00'];
$checks['Weitere Änderungen derselben Serie: kein neues Backup'] = count($backups()) === 1;

// Ungueltige Eingaben: verstaendlicher Fehler, keine Aenderung
$before = $tileFile();
$invalid = [
    'unbekannter Typ' => ['type' => 'video', 'data' => ['title' => 'x']],
    'ohne Typ' => ['data' => ['title' => 'x']],
    'unbekannte ID' => ['id' => 'weg', 'data' => ['title' => 'x']],
    'Typ wechseln' => ['id' => 'alt', 'type' => 'quote'],
    'unbekanntes Feld' => ['type' => 'infobox', 'data' => ['title' => 'x', 'text' => 'y']],
    'Liste statt Text' => ['type' => 'infobox', 'data' => ['title' => ['x'], 'description' => 'y']],
    'Text statt Ja/Nein' => ['type' => 'infobox', 'data' => ['title' => 'x', 'showTitle' => 'nein']],
    'unbekannte Auswahl' => ['type' => 'infobox', 'data' => ['title' => 'x', 'textAlign' => 'oben']],
    'Pflichtfeld fehlt' => ['type' => 'infobox', 'data' => ['description' => 'x']],
    'Zahl außerhalb' => ['type' => 'section', 'data' => ['backgroundMode' => 'default', 'overlayOpacity' => 101]],
    'gefährliche Adresse' => ['type' => 'link', 'data' => ['title' => 'x', 'url' => 'javascript:alert(1)']],
    'Bild fehlt auf dem Server' => ['type' => 'image', 'data' => ['title' => 'x', 'image' => '/backend/media/images/weg.jpg']],
    'Bildpfad führt aus dem Ordner' => ['type' => 'image', 'data' => ['title' => 'x', 'image' => '/backend/media/images/../../data/x.jpg']],
    'unbekannte Zielseite' => ['type' => 'pagelink', 'data' => ['page' => 'weg']],
    'unbekannte Seite' => ['type' => 'infobox', 'page' => 'weg', 'data' => ['title' => 'x']],
    'unbekannte Größe' => ['type' => 'infobox', 'size' => 'riesig', 'data' => ['title' => 'x']],
    'kaputte Zeitsteuerung' => ['type' => 'infobox', 'visibilitySchedule' => ['showFrom' => 'morgen'], 'data' => ['title' => 'x']],
    'unbekannter Parameter' => ['type' => 'infobox', 'position' => 5, 'data' => ['title' => 'x']],
];
foreach ($invalid as $label => $arguments) {
    $response = $mcp->call('save_tile', $arguments);
    $checks["save_tile lehnt ab: $label"] = $response['error'] && strlen($response['text']) > 10 && !str_contains($response['text'], 'Interner') ? true : $response['text'];
}
$checks['Fehlermeldung nennt Feld und erlaubte Werte'] = str_contains($mcp->call('save_tile', $invalid['unbekannte Auswahl'])['text'], 'data.textAlign') && str_contains($mcp->call('save_tile', $invalid['unbekannte Auswahl'])['text'], 'center');
$checks['Abgelehnte Eingaben ändern nichts'] = $tileFile() === $before;

// Seiten
$page = $mcp->call('save_page', ['title' => 'Freizeit']);
$pageId = $page['data']['page']['id'] ?? '';
$checks['save_page: neue Seite steht im Menü und oben im Baum'] = $page['data']['page']['inMenu'] === true && $page['data']['page']['parent'] === 'start' && $page['data']['page']['url'] !== '';
$childId = $mcp->call('save_page', ['title' => 'Anmeldung', 'parent' => $pageId])['data']['page']['id'];
$checks['save_page unter einer Seite'] = array_column($mcp->call('list_pages')['data']['pages'], 'parent', 'id') === [$pageId => 'start', $childId => $pageId];
$renamed = $mcp->call('save_page', ['id' => $childId, 'title' => 'Anmelden'])['data']['page'];
$checks['save_page ändert nur Genanntes'] = $renamed['title'] === 'Anmelden' && $renamed['slug'] === 'anmeldung' && $renamed['parent'] === $pageId;
$checks['save_page lehnt Kreis ab'] = $mcp->call('save_page', ['id' => $pageId, 'parent' => $childId])['error'];
$onPage = $mcp->call('save_tile', ['type' => 'infobox', 'page' => $childId, 'data' => ['title' => 'Auf Seite']])['data']['tile'];
$checks['save_tile auf einer Unterseite'] = $onPage['page'] === $childId && array_column($mcp->call('list_tiles', ['page' => $childId])['data']['tiles'], 'id') === [$onPage['id']];
$checks['Seitenlink auf vorhandene Seite'] = !$mcp->call('save_tile', ['type' => 'pagelink', 'data' => ['page' => $childId]])['error'];

$checks['move_tiles'] = !$mcp->call('move_tiles', ['tileIds' => ['alt'], 'page' => $pageId])['error'] && $tileFile()['alt']['pageId'] === $pageId;
$checks['move_tiles mit unbekannter Kachel ändert nichts'] = $mcp->call('move_tiles', ['tileIds' => ['alt', 'weg'], 'page' => 'start'])['error'] && $tileFile()['alt']['pageId'] === $pageId;
$mcp->call('move_tiles', ['tileIds' => ['alt'], 'page' => 'start']);
$startIds = array_column($mcp->call('list_tiles', ['page' => 'start'])['data']['tiles'], 'id');
$checks['update_positions: Genannte zuerst, Rest dahinter'] = !$mcp->call('update_positions', ['page' => 'start', 'tileIds' => ['alt']])['error']
    && array_column($mcp->call('list_tiles', ['page' => 'start'])['data']['tiles'], 'id') === array_merge(['alt'], array_values(array_diff($startIds, ['alt'])));
$checks['update_positions lehnt fremde Kacheln ab'] = $mcp->call('update_positions', ['page' => 'start', 'tileIds' => [$onPage['id']]])['error'];

// Loeschen sichert immer
$count = count($backups());
$checks['delete_tile'] = !$mcp->call('delete_tile', ['id' => 'alt'])['error'] && !isset($tileFile()['alt']);
$checks['Vor dem Löschen entsteht immer ein Backup'] = count($backups()) === $count + 1;
$checks['delete_tile unbekannt: Fehler ohne Backup'] = $mcp->call('delete_tile', ['id' => 'weg'])['error'] && count($backups()) === $count + 1;
$checks['delete_page mit Inhalt verlangt eine Entscheidung'] = $mcp->call('delete_page', ['id' => $childId])['error'] && count($mcp->call('list_pages')['data']['pages']) === 3;
$checks['delete_page move'] = $mcp->call('delete_page', ['id' => $childId, 'mode' => 'move'])['data']['movedTiles'] === 1 && $tileFile()[$onPage['id']]['pageId'] === $pageId;

// Aenderungen von Menschen dazwischen werden mitgesichert
$mcp->call('save_tile', ['id' => $newId, 'data' => ['title' => 'KI']]);
$known = array_column($backups(), 'id');
$mcp->container->tileService()->saveTile(['id' => $newId, 'type' => 'infobox', 'position' => 20, 'data' => ['title' => 'Mensch', 'description' => 'x']]);
$mcp->call('save_tile', ['id' => $newId, 'data' => ['title' => 'Wieder KI']]);
$added = array_values(array_filter($backups(), static fn(array $backup): bool => !in_array($backup['id'], $known, true)));
$latest = $added[0] ?? null;
$checks['Nach einer Änderung im Editor sichert die KI neu'] = count($added) === 1
    && array_column(json_decode(file_get_contents($latest['paths']['tiles']), true), null, 'id')[$newId]['data']['title'] === 'Mensch';
$mcp->container->backupService()->deleteBackup($latest['id']);
$count = count($backups());
$mcp->call('save_tile', ['id' => $newId, 'data' => ['title' => 'Noch einmal']]);
$checks['Fehlt das letzte Backup, entsteht ein neues'] = count($backups()) === $count + 1;

// Bilder
$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
$upload = $mcp->call('upload_image', ['filename' => 'Logo.png', 'data' => $png]);
$path = $upload['data']['path'] ?? '';
$checks['upload_image speichert die Datei'] = str_starts_with($path, '/backend/media/images/Logo_') && file_get_contents(RuntimePaths::root() . $path) === base64_decode($png);
$checks['upload_image akzeptiert auch eine data-URL'] = !$mcp->call('upload_image', ['filename' => 'b.png', 'data' => 'data:image/png;base64,' . $png])['error'];
$checks['list_media'] = in_array($path, array_column($mcp->call('list_media', ['type' => 'images'])['data']['files'], 'path'), true);
$checks['Hochgeladenes Bild ist verwendbar'] = !$mcp->call('save_tile', ['type' => 'image', 'data' => ['title' => 'Logo', 'image' => $path]])['error'];
foreach (['PHP-Endung' => ['x.php', $png], 'Kein Bild' => ['x.png', base64_encode('<?php echo 1;')], 'Kein Base64' => ['x.png', '***'], 'Leer' => ['x.png', '']] as $label => [$filename, $data]) {
    $checks["upload_image lehnt ab: $label"] = $mcp->call('upload_image', ['filename' => $filename, 'data' => $data])['error'];
}
$checks['Keine Reste im Temp-Ordner'] = glob(sys_get_temp_dir() . '/infohub-upload-*') === [];

// Veroeffentlichen
$checks['Vor publish ist nichts live'] = !file_exists($index);
$published = $mcp->call('publish');
$checks['publish schaltet live und sichert vorher'] = !$published['error'] && str_contains((string) file_get_contents($index), 'Noch einmal') && $published['data']['backupId'] !== '';
$checks['publish mit Argumenten wird abgelehnt'] = $mcp->call('publish', ['force' => true])['error'];

// Protokoll
$log = (string) file_get_contents(RuntimePaths::logs() . '/app.log');
$entries = array_values(array_filter(array_map(static fn(string $line) => json_decode($line, true), explode("\n", $log)), static fn($entry): bool => ($entry['module'] ?? '') === 'MCP'));
$tools = array_column(array_column($entries, 'context'), 'tool');
$checks['Log nennt Schlüssel und Werkzeug'] = count(array_intersect(['save_tile', 'delete_tile', 'save_page', 'delete_page', 'upload_image', 'publish'], $tools)) === 6 && $entries[0]['context']['key'] === 'Claude';
$checks['Log enthält weder Schlüssel noch Bilddaten'] = !str_contains($log, $mcp->token) && !str_contains($log, $png);

finishChecks($checks);
