<?php

declare(strict_types=1);

/**
 * Contract-Test fuer TileBase::getEditorDefinition(): alles, was Editor und Generator
 * ueber einen Tile-Typ wissen, kommt aus der Tile-Klasse.
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();

require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/core/LogService.php';
require_once __DIR__ . '/../../backend/core/StorageService.php';
require_once __DIR__ . '/../../backend/core/TileService.php';
require_once __DIR__ . '/../../backend/core/GeneratorService.php';

function definitionCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

/**
 * Gleiche Regel wie hasEmptyRequiredField() in assets/js/v2/insert.js.
 */
function opensFormBeforeSave(array $definition): bool {
    $data = ['title' => 'Neue ' . $definition['name']] + $definition['defaultData'];
    foreach ($definition['fieldMeta'] as $fieldName => $meta) {
        $value = $data[$fieldName] ?? null;
        if (!empty($meta['required']) && ($value === null || trim((string) $value) === '')) {
            return true;
        }
    }
    return false;
}

$tileService = new TileService();
$generator = new GeneratorService();
$definitions = $tileService->getAvailableTypesWithMeta();

$checks = [];
$requiredKeys = ['name', 'description', 'icon', 'fields', 'fieldMeta', 'defaultData', 'defaultLayout', 'fullWidth', 'colorOption', 'hasCSS', 'hasJS', 'initFunction'];

foreach ($definitions as $type => $definition) {
    $missing = array_diff($requiredKeys, array_keys($definition));
    $checks["$type: definition has all keys"] = $missing === [];
    $checks["$type: icon is set"] = is_string($definition['icon']) && $definition['icon'] !== '';

    $expectedLayout = $definition['fullWidth'] ? ['size' => 'full', 'style' => 'flat'] : ['size' => 'medium', 'style' => 'card'];
    $checks["$type: default layout follows fullWidth"] = $definition['defaultLayout'] === $expectedLayout;

    $unknownReferences = [];
    foreach ($definition['fieldMeta'] as $fieldName => $meta) {
        foreach (array_keys($meta['visibleWhen'] ?? []) as $dependency) {
            if (!isset($definition['fieldMeta'][$dependency])) {
                $unknownReferences[] = "$fieldName.visibleWhen -> $dependency";
            }
        }
        foreach ($meta['panel']['fields'] ?? [] as $panelField) {
            if (!isset($definition['fieldMeta'][$panelField])) {
                $unknownReferences[] = "$fieldName.panel -> $panelField";
            }
        }
        if (isset($meta['panel']) && ($meta['type'] ?? '') !== 'checkbox') {
            $unknownReferences[] = "$fieldName.panel on non-checkbox";
        }
    }
    $checks["$type: visibleWhen/panel reference existing fields"] = $unknownReferences === [];

    $rendered = $generator->renderSingleTile([
        'id' => 'definition_' . $type,
        'type' => $type,
        'size' => 'small',
        'style' => 'card',
        'data' => ['title' => 'Titel'] + $definition['defaultData'],
    ]) ?? '';
    $checks["$type: fullWidth forces size-full when rendering"] = $definition['fullWidth'] === (strpos($rendered, 'size-full') !== false);
}

// Vor dem Umbau hartcodiert in insert.js / canvas.js
$checks['Full-width types are separator and section'] = array_keys(array_filter($definitions, static fn(array $d) => $d['fullWidth'])) === ['section', 'separator'];
$checks['Only separator has no color option'] = array_keys(array_filter($definitions, static fn(array $d) => !$d['colorOption'])) === ['separator'];
$checks['New tiles open the form first for exactly the former needsInput types'] =
    array_keys(array_filter($definitions, 'opensFormBeforeSave')) === ['contact', 'download', 'iframe', 'image', 'link'];

$tileService->saveTile(['type' => 'separator', 'data' => []]);
$savedSeparator = array_values(array_filter($tileService->getTiles(), static fn(array $t) => $t['type'] === 'separator'))[0] ?? [];
$checks['TileService applies the default layout of the tile class'] = ($savedSeparator['size'] ?? null) === 'full' && ($savedSeparator['style'] ?? null) === 'flat';

$html = $generator->preview();
$checks['Page contains the lightbox markup of ImageTile exactly once'] = substr_count($html, 'id="lightbox"') === 1;
$checks['Page contains the iframe modal markup of IframeTile exactly once'] = substr_count($html, 'id="iframe-modal"') === 1;

echo "=== TILE DEFINITION CONTRACT TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!definitionCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
