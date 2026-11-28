<?php
/**
 * Test: Narrow-Layout wird generiert und beim Abschalten wieder entfernt.
 *
 * Laeuft ueber tests/run.php in einer Sandbox (RuntimePaths), schreibt also nie die echte Seite.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/core/StorageService.php';
require_once __DIR__ . '/../../backend/core/TileService.php';
require_once __DIR__ . '/../../backend/core/LogService.php';
require_once __DIR__ . '/../../backend/core/GeneratorService.php';

$storage = new StorageService('settings.json');
$original = $storage->read();
$originalTheme = $original['theme'] ?? [];

$narrowSettings = $original;
$narrowSettings['theme']['narrowLayout'] = true;
$narrowSettings['theme']['narrowWidth'] = 960;
$storage->write($narrowSettings);

$publishNarrow = (new GeneratorService())->generate();
$html = (string) @file_get_contents(RuntimePaths::indexFile());

$tests = [
    'GENERATE_NARROW' => !empty($publishNarrow['success']),
    'NARROW_CSS' => strpos($html, 'Narrow Layout') !== false,
    'MAX_WIDTH' => strpos($html, 'max-width: 960px') !== false,
    'DARK_BG' => strpos($html, '#1a1a2e') !== false,
    'NARROW_BLUR_VAR' => strpos($html, '--narrow-background-blur:') !== false,
    'NARROW_SCALE_VAR' => strpos($html, '--narrow-background-scale:') !== false,
];

$wideSettings = $original;
$wideSettings['theme']['narrowLayout'] = false;
$storage->write($wideSettings);

$publishWide = (new GeneratorService())->generate();
$html2 = (string) @file_get_contents(RuntimePaths::indexFile());
$tests['GENERATE_WIDE'] = !empty($publishWide['success']);
$tests['NO_NARROW_WHEN_DISABLED'] = $html2 !== '' && strpos($html2, 'Narrow Layout') === false;

// Ursprungszustand exakt wiederherstellen
$restored = $storage->read();
$restored['theme'] = $originalTheme;
$storage->write($restored);

foreach ($tests as $name => $pass) {
    echo ($pass ? 'PASS' : 'FAIL') . ": $name\n";
}

$allPass = !in_array(false, $tests, true);
echo $allPass ? "\n🎉 ALL NARROW TESTS PASSED\n" : "\n❌ SOME TESTS FAILED\n";
exit($allPass ? 0 : 1);
